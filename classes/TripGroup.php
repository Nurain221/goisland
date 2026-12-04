<?php
require_once __DIR__ . '/Notification.php';

class TripGroup
{
    public const MAX_PASSENGERS = 12;

    private $db;

    public function __construct($dbConnection)
    {
        $this->db = $dbConnection;
    }

    public function getGroupingSuggestions($startDate)
    {
        $stmt = $this->db->prepare("
            SELECT b.booking_id, b.b_date, b.b_booking_total, b.b_totaloutstandingbalance,
                   b.created_at, u.u_name,
                   (SELECT COUNT(*) FROM passenger_manifest pm WHERE pm.booking_id = b.booking_id) AS passenger_count,
                   (SELECT COALESCE(SUM(pm.p_fare), 0) FROM passenger_manifest pm WHERE pm.booking_id = b.booking_id) AS passenger_fare_total
            FROM bookings b
            JOIN users u ON u.user_id = b.user_id
            WHERE b.b_admin_approval = 'Approved'
              AND b.b_status = 'Pending'
              AND b.b_date >= :start_date
              AND (b.boat_id IS NULL OR b.boat_id = 0)
              AND b.trip_group_id IS NULL
            ORDER BY b.b_date ASC, b.created_at ASC, b.booking_id ASC
        ");
        $stmt->execute([':start_date' => $startDate]);
        $bookingRows = $stmt->fetchAll();
        $passengersByBooking = [];
        if ($bookingRows) {
            $bookingIds = array_map('intval', array_column($bookingRows, 'booking_id'));
            $placeholders = [];
            $params = [];
            foreach ($bookingIds as $index => $bookingId) {
                $key = ':booking_' . $index;
                $placeholders[] = $key;
                $params[$key] = $bookingId;
            }
            $passengerStmt = $this->db->prepare("
                SELECT booking_id, p_fullname, p_age, p_nationality
                FROM passenger_manifest
                WHERE booking_id IN (" . implode(', ', $placeholders) . ")
                ORDER BY booking_id, passenger_id
            ");
            $passengerStmt->execute($params);
            foreach ($passengerStmt->fetchAll() as $passenger) {
                $passengersByBooking[(int)$passenger['booking_id']][] = $passenger;
            }
        }

        $bookingsByDate = [];
        $invalidBookings = [];

        foreach ($bookingRows as $booking) {
            $booking['passenger_count'] = (int)$booking['passenger_count'];
            $booking['passengers'] = $passengersByBooking[(int)$booking['booking_id']] ?? [];
            if ($booking['passenger_count'] < 1 || $booking['passenger_count'] > self::MAX_PASSENGERS) {
                $invalidBookings[] = $booking;
                continue;
            }
            $bookingsByDate[$booking['b_date']][] = $booking;
        }

        $suggestions = [];
        foreach ($bookingsByDate as $tripDate => $bookings) {
            usort($bookings, function ($left, $right) {
                $byPassengerCount = $right['passenger_count'] <=> $left['passenger_count'];
                return $byPassengerCount !== 0
                    ? $byPassengerCount
                    : ((int)$left['booking_id'] <=> (int)$right['booking_id']);
            });

            $dateGroups = [];
            foreach ($bookings as $booking) {
                $bestGroupIndex = null;
                $smallestRemainingCapacity = self::MAX_PASSENGERS + 1;
                foreach ($dateGroups as $groupIndex => $group) {
                    $remainingCapacity = self::MAX_PASSENGERS
                        - $group['passenger_count']
                        - $booking['passenger_count'];
                    if ($remainingCapacity >= 0 && $remainingCapacity < $smallestRemainingCapacity) {
                        $bestGroupIndex = $groupIndex;
                        $smallestRemainingCapacity = $remainingCapacity;
                    }
                }

                if ($bestGroupIndex === null) {
                    $dateGroups[] = [
                        'trip_date' => $tripDate,
                        'passenger_count' => 0,
                        'passenger_fare_total' => 0.0,
                        'bookings' => [],
                    ];
                    $bestGroupIndex = count($dateGroups) - 1;
                }

                $dateGroups[$bestGroupIndex]['passenger_count'] += $booking['passenger_count'];
                $dateGroups[$bestGroupIndex]['passenger_fare_total'] += (float)$booking['passenger_fare_total'];
                $dateGroups[$bestGroupIndex]['bookings'][] = $booking;
            }

            foreach ($dateGroups as $group) {
                $suggestions[] = $group;
            }
        }

        return [
            'groups' => $suggestions,
            'invalid_bookings' => $invalidBookings,
        ];
    }

    public function confirmSuggestion($adminUserId, array $rawBookingIds)
    {
        $bookingIds = [];
        foreach ($rawBookingIds as $rawBookingId) {
            $bookingId = is_scalar($rawBookingId)
                ? filter_var($rawBookingId, FILTER_VALIDATE_INT)
                : false;
            if ($bookingId === false || $bookingId < 1) {
                return ['success' => false, 'message' => 'The suggested booking list is invalid. Refresh and try again.'];
            }
            $bookingIds[] = (int)$bookingId;
        }
        $bookingIds = array_values(array_unique($bookingIds));
        if (!$bookingIds || count($bookingIds) > self::MAX_PASSENGERS) {
            return ['success' => false, 'message' => 'A group must contain at least one booking and no more than 12 bookings.'];
        }

        $placeholders = [];
        $bookingParams = [];
        foreach ($bookingIds as $index => $bookingId) {
            $key = ':booking_' . $index;
            $placeholders[] = $key;
            $bookingParams[$key] = $bookingId;
        }
        $bookingList = implode(', ', $placeholders);

        try {
            $this->db->beginTransaction();
            $stmt = $this->db->prepare("
                SELECT b.booking_id, b.b_date, b.trip_group_id, b.b_admin_approval,
                       b.b_status, b.boat_id,
                       (SELECT COUNT(*) FROM passenger_manifest pm WHERE pm.booking_id = b.booking_id) AS passenger_count
                FROM bookings b
                WHERE b.booking_id IN ($bookingList)
                ORDER BY b.booking_id
                FOR UPDATE
            ");
            $stmt->execute($bookingParams);
            $bookings = $stmt->fetchAll();

            if (count($bookings) !== count($bookingIds)) {
                throw new DomainException('One or more bookings no longer exist. Refresh the suggestions.');
            }

            $tripDate = null;
            $passengerCount = 0;
            $timezone = new DateTimeZone('Asia/Kuala_Lumpur');
            $now = new DateTimeImmutable('now', $timezone);
            foreach ($bookings as $booking) {
                if ($booking['b_admin_approval'] !== 'Approved'
                    || $booking['b_status'] !== 'Pending'
                    || $booking['trip_group_id'] !== null
                    || !empty($booking['boat_id'])) {
                    throw new DomainException('A booking is no longer available for grouping. Refresh the suggestions.');
                }
                if ($tripDate !== null && $booking['b_date'] !== $tripDate) {
                    throw new DomainException('All bookings in a trip group must have the same trip date.');
                }
                $tripDate = $booking['b_date'];
                $bookingPassengers = (int)$booking['passenger_count'];
                if ($bookingPassengers < 1 || $bookingPassengers > self::MAX_PASSENGERS) {
                    throw new DomainException('A booking has an invalid passenger manifest and cannot be grouped.');
                }
                $tripStart = DateTimeImmutable::createFromFormat('!Y-m-d', $tripDate, $timezone);
                if ($tripStart === false || $now >= $tripStart) {
                    throw new DomainException('Only trips that are still open for boatman acceptance can be grouped.');
                }
                $passengerCount += $bookingPassengers;
                if ($passengerCount > self::MAX_PASSENGERS) {
                    throw new DomainException('The suggested group exceeds the 12-passenger limit.');
                }
            }

            $insert = $this->db->prepare("
                INSERT INTO trip_groups (b_date, status, created_by)
                VALUES (:trip_date, 'Open', :created_by)
            ");
            $insert->execute([
                ':trip_date' => $tripDate,
                ':created_by' => $adminUserId,
            ]);
            $tripGroupId = (int)$this->db->lastInsertId();

            $update = $this->db->prepare("
                UPDATE bookings
                SET trip_group_id = :trip_group_id
                WHERE booking_id IN ($bookingList)
                  AND b_admin_approval = 'Approved'
                  AND b_status = 'Pending'
                  AND trip_group_id IS NULL
                  AND (boat_id IS NULL OR boat_id = 0)
            ");
            $updateParams = [':trip_group_id' => $tripGroupId] + $bookingParams;
            $update->execute($updateParams);
            if ($update->rowCount() !== count($bookingIds)) {
                throw new DomainException('The bookings changed while the group was being confirmed. Refresh and try again.');
            }

            $notifications = new Notification($this->db);
            $notifications->notifyTripGroupParties(
                $tripGroupId,
                'Trip group confirmed',
                "The admin confirmed trip group #TG-{$tripGroupId}. Your booking is grouped with other passengers.",
                'admin/trip_groups.php',
                [(int)$adminUserId]
            );

            $this->db->commit();
            return [
                'success' => true,
                'trip_group_id' => $tripGroupId,
                'message' => 'Trip group confirmed and made available to eligible boatmen.',
            ];
        } catch (DomainException $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            return ['success' => false, 'message' => $error->getMessage()];
        } catch (Exception $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('Trip group confirmation failed: ' . $error->getMessage());
            return ['success' => false, 'message' => 'The trip group could not be confirmed. Please refresh and try again.'];
        }
    }

    public function releaseGroup($tripGroupId, $adminUserId)
    {
        try {
            $this->db->beginTransaction();
            $lock = $this->db->prepare("
                SELECT status
                FROM trip_groups
                WHERE trip_group_id = :trip_group_id
                FOR UPDATE
            ");
            $lock->execute([':trip_group_id' => $tripGroupId]);
            if ($lock->fetchColumn() !== 'Open') {
                throw new DomainException('Only a group awaiting boatman acceptance can be released.');
            }

            $notifications = new Notification($this->db);
            $notifications->notifyTripGroupParties(
                (int)$tripGroupId,
                'Trip group released',
                "Trip group #TG-{$tripGroupId} was released by an admin. Your booking is no longer grouped.",
                'admin/trip_groups.php',
                [(int)$adminUserId]
            );

            $detach = $this->db->prepare("
                UPDATE bookings
                SET trip_group_id = NULL
                WHERE trip_group_id = :trip_group_id
            ");
            $detach->execute([':trip_group_id' => $tripGroupId]);

            $cancel = $this->db->prepare("
                UPDATE trip_groups
                SET status = 'Cancelled'
                WHERE trip_group_id = :trip_group_id AND status = 'Open'
            ");
            $cancel->execute([':trip_group_id' => $tripGroupId]);
            if ($cancel->rowCount() !== 1) {
                throw new DomainException('The group changed while it was being released. Refresh and try again.');
            }

            $this->db->commit();
            return ['success' => true, 'message' => 'Group released. Its bookings are available for new suggestions.'];
        } catch (DomainException $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            return ['success' => false, 'message' => $error->getMessage()];
        } catch (Exception $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('Trip group release failed: ' . $error->getMessage());
            return ['success' => false, 'message' => 'The trip group could not be released. Please refresh and try again.'];
        }
    }

    public function getAdminGroups()
    {
        $stmt = $this->db->query("
            SELECT tg.trip_group_id, tg.b_date, tg.boat_id, tg.status, tg.created_at,
                   bi.bi_name,
                   (SELECT COUNT(*)
                    FROM bookings b
                    WHERE b.trip_group_id = tg.trip_group_id AND b.b_status <> 'Cancelled') AS booking_count,
                   (SELECT COUNT(*)
                    FROM bookings b
                    JOIN passenger_manifest pm ON pm.booking_id = b.booking_id
                    WHERE b.trip_group_id = tg.trip_group_id AND b.b_status <> 'Cancelled') AS passenger_count,
                   (SELECT COALESCE(SUM(pm.p_fare), 0)
                    FROM bookings b
                    JOIN passenger_manifest pm ON pm.booking_id = b.booking_id
                    WHERE b.trip_group_id = tg.trip_group_id AND b.b_status <> 'Cancelled') AS passenger_fare_total,
                   (SELECT COUNT(*)
                    FROM bookings b
                    WHERE b.trip_group_id = tg.trip_group_id AND b.b_status = 'Completed') AS completed_booking_count
            FROM trip_groups tg
            LEFT JOIN boat_info bi ON bi.boat_id = tg.boat_id
            ORDER BY tg.b_date DESC, tg.trip_group_id DESC
        ");
        $groups = $stmt->fetchAll();
        if (!$groups) {
            return [];
        }

        $groupIds = array_map('intval', array_column($groups, 'trip_group_id'));
        $placeholders = [];
        $params = [];
        foreach ($groupIds as $index => $groupId) {
            $key = ':group_' . $index;
            $placeholders[] = $key;
            $params[$key] = $groupId;
        }
        $members = $this->db->prepare("
            SELECT b.trip_group_id, b.booking_id, b.b_status, b.b_totaloutstandingbalance,
                   u.u_name,
                   (SELECT COUNT(*) FROM passenger_manifest pm WHERE pm.booking_id = b.booking_id) AS passenger_count
            FROM bookings b
            JOIN users u ON u.user_id = b.user_id
            WHERE b.trip_group_id IN (" . implode(', ', $placeholders) . ")
            ORDER BY b.trip_group_id, b.booking_id
        ");
        $members->execute($params);
        $membersByGroup = [];
        foreach ($members->fetchAll() as $member) {
            $membersByGroup[(int)$member['trip_group_id']][] = $member;
        }
        foreach ($groups as &$group) {
            $group['bookings'] = $membersByGroup[(int)$group['trip_group_id']] ?? [];
        }
        unset($group);

        return $groups;
    }

    public function getOpenGroupsForBoatman($boatId, $boatCapacity, $startDate)
    {
        $stmt = $this->db->prepare("
            SELECT tg.trip_group_id, tg.b_date,
                   COUNT(DISTINCT b.booking_id) AS booking_count,
                   COUNT(pm.passenger_id) AS passenger_count
            FROM trip_groups tg
            JOIN bookings b ON b.trip_group_id = tg.trip_group_id
            JOIN passenger_manifest pm ON pm.booking_id = b.booking_id
            WHERE tg.status = 'Open'
              AND tg.boat_id IS NULL
              AND tg.b_date >= :start_date
              AND b.b_admin_approval = 'Approved'
              AND b.b_status = 'Pending'
              AND (b.boat_id IS NULL OR b.boat_id = 0)
              AND tg.b_date NOT IN (
                  SELECT occupied.b_date
                  FROM bookings occupied
                  WHERE occupied.boat_id = :boat_id
                    AND occupied.b_status = 'Confirmed'
              )
            GROUP BY tg.trip_group_id, tg.b_date
            HAVING COUNT(pm.passenger_id) <= :boat_capacity
            ORDER BY tg.b_date ASC, tg.trip_group_id ASC
        ");
        $stmt->execute([
            ':start_date' => $startDate,
            ':boat_id' => $boatId,
            ':boat_capacity' => $boatCapacity,
        ]);
        return $stmt->fetchAll();
    }

    public function getBoatmanSchedule($boatId)
    {
        $groupStmt = $this->db->prepare("
            SELECT 'group' AS trip_type, tg.trip_group_id AS trip_id, tg.b_date AS trip_date,
                   COUNT(DISTINCT b.booking_id) AS booking_count,
                   COUNT(pm.passenger_id) AS passenger_count
            FROM trip_groups tg
            JOIN bookings b ON b.trip_group_id = tg.trip_group_id
            JOIN passenger_manifest pm ON pm.booking_id = b.booking_id
            WHERE tg.boat_id = :group_boat_id
              AND tg.status = 'Assigned'
              AND b.b_status = 'Confirmed'
            GROUP BY tg.trip_group_id, tg.b_date
        ");
        $groupStmt->execute([':group_boat_id' => $boatId]);
        $groups = $groupStmt->fetchAll();

        $bookingStmt = $this->db->prepare("
            SELECT 'booking' AS trip_type, b.booking_id AS trip_id, b.b_date AS trip_date,
                   1 AS booking_count,
                   (SELECT COUNT(*) FROM passenger_manifest pm WHERE pm.booking_id = b.booking_id) AS passenger_count
            FROM bookings b
            WHERE b.boat_id = :legacy_boat_id
              AND b.b_status = 'Confirmed'
              AND b.trip_group_id IS NULL
        ");
        $bookingStmt->execute([':legacy_boat_id' => $boatId]);
        $trips = array_merge($groups, $bookingStmt->fetchAll());
        usort($trips, function ($left, $right) {
            $byDate = strcmp($left['trip_date'], $right['trip_date']);
            if ($byDate !== 0) {
                return $byDate;
            }
            return strcmp($left['trip_type'], $right['trip_type'])
                ?: ((int)$left['trip_id'] <=> (int)$right['trip_id']);
        });

        return $trips;
    }

    public function acceptGroup($tripGroupId, $boatId)
    {
        $timezone = new DateTimeZone('Asia/Kuala_Lumpur');

        try {
            $this->db->beginTransaction();
            $boatStmt = $this->db->prepare("
                SELECT user_id, bi_capacity, bi_status
                FROM boat_info
                WHERE boat_id = :boat_id
                FOR UPDATE
            ");
            $boatStmt->execute([':boat_id' => $boatId]);
            $boat = $boatStmt->fetch();
            if (!$boat || $boat['bi_status'] !== 'Available') {
                throw new DomainException('Your vessel must be available to accept a trip group.');
            }
            $boatCapacity = (int)$boat['bi_capacity'];

            $groupStmt = $this->db->prepare("
                SELECT trip_group_id, b_date
                FROM trip_groups
                WHERE trip_group_id = :trip_group_id
                  AND status = 'Open'
                  AND boat_id IS NULL
                FOR UPDATE
            ");
            $groupStmt->execute([':trip_group_id' => $tripGroupId]);
            $group = $groupStmt->fetch();
            if (!$group) {
                throw new DomainException('This trip group is no longer available.');
            }

            $now = new DateTimeImmutable('now', $timezone);
            $tripStart = DateTimeImmutable::createFromFormat('!Y-m-d', $group['b_date'], $timezone);
            if ($tripStart === false || $now >= $tripStart) {
                throw new DomainException('This trip group can only be accepted before 12:00 AM Malaysia time on the trip date.');
            }

            $memberStmt = $this->db->prepare("
                SELECT b.booking_id, b.b_date, b.b_admin_approval, b.b_status, b.boat_id,
                       (SELECT COUNT(*) FROM passenger_manifest pm WHERE pm.booking_id = b.booking_id) AS passenger_count
                FROM bookings b
                WHERE b.trip_group_id = :trip_group_id
                ORDER BY b.booking_id
                FOR UPDATE
            ");
            $memberStmt->execute([':trip_group_id' => $tripGroupId]);
            $members = $memberStmt->fetchAll();
            if (!$members) {
                throw new DomainException('This group has no bookings and cannot be accepted.');
            }

            $passengerCount = 0;
            foreach ($members as $member) {
                if ($member['b_date'] !== $group['b_date']
                    || $member['b_admin_approval'] !== 'Approved'
                    || $member['b_status'] !== 'Pending'
                    || !empty($member['boat_id'])) {
                    throw new DomainException('A booking in this group is no longer available. Contact admin to review the group.');
                }
                $memberPassengerCount = (int)$member['passenger_count'];
                if ($memberPassengerCount < 1 || $memberPassengerCount > self::MAX_PASSENGERS) {
                    throw new DomainException('A booking in this group has an invalid passenger manifest.');
                }
                $passengerCount += $memberPassengerCount;
                if ($passengerCount > self::MAX_PASSENGERS) {
                    throw new DomainException('This group exceeds the 12-passenger limit or has an invalid manifest.');
                }
            }
            if ($passengerCount < 1 || $passengerCount > self::MAX_PASSENGERS) {
                throw new DomainException('This group exceeds the 12-passenger limit or has an invalid manifest.');
            }
            if ($passengerCount > $boatCapacity) {
                throw new DomainException('Your vessel does not have enough capacity for this group.');
            }

            $occupiedStmt = $this->db->prepare("
                SELECT COUNT(*)
                FROM bookings
                WHERE boat_id = :boat_id
                  AND b_date = :trip_date
                  AND b_status = 'Confirmed'
            ");
            $occupiedStmt->execute([
                ':boat_id' => $boatId,
                ':trip_date' => $group['b_date'],
            ]);
            if ((int)$occupiedStmt->fetchColumn() > 0) {
                throw new DomainException('Your boat already has a confirmed trip on this date.');
            }

            $assignGroup = $this->db->prepare("
                UPDATE trip_groups
                SET boat_id = :boat_id, status = 'Assigned'
                WHERE trip_group_id = :trip_group_id
                  AND status = 'Open'
                  AND boat_id IS NULL
            ");
            $assignGroup->execute([
                ':boat_id' => $boatId,
                ':trip_group_id' => $tripGroupId,
            ]);
            if ($assignGroup->rowCount() !== 1) {
                throw new DomainException('This trip group was accepted by someone else. Refresh the page.');
            }

            $assignBookings = $this->db->prepare("
                UPDATE bookings
                SET boat_id = :boat_id, b_status = 'Confirmed'
                WHERE trip_group_id = :trip_group_id
                  AND b_admin_approval = 'Approved'
                  AND b_status = 'Pending'
                  AND (boat_id IS NULL OR boat_id = 0)
            ");
            $assignBookings->execute([
                ':boat_id' => $boatId,
                ':trip_group_id' => $tripGroupId,
            ]);
            if ($assignBookings->rowCount() !== count($members)) {
                throw new DomainException('The bookings changed while the group was being assigned. Refresh and try again.');
            }

            $notifications = new Notification($this->db);
            $notifications->notifyTripGroupParties(
                (int)$tripGroupId,
                'Boatman accepted trip',
                "A boatman accepted trip group #TG-{$tripGroupId}. Your booking is now confirmed.",
                'admin/trip_groups.php',
                [(int)$boat['user_id']]
            );

            $this->db->commit();
            return [
                'success' => true,
                'message' => 'Trip group #' . $tripGroupId . ' confirmed for ' . $group['b_date'] . '.',
            ];
        } catch (DomainException $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            return ['success' => false, 'message' => $error->getMessage()];
        } catch (Exception $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('Trip group assignment failed: ' . $error->getMessage());
            return ['success' => false, 'message' => 'This trip group could not be assigned. Please refresh and try again.'];
        }
    }
}
