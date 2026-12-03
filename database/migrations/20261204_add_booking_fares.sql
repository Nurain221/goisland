CREATE TABLE IF NOT EXISTS booking_fares (
    nationality_group VARCHAR(20) NOT NULL,
    passenger_type VARCHAR(10) NOT NULL,
    fare DECIMAL(10, 2) NOT NULL,
    PRIMARY KEY (nationality_group, passenger_type)
) ENGINE=InnoDB;

INSERT IGNORE INTO booking_fares (nationality_group, passenger_type, fare) VALUES
    ('Malaysian', 'Adult', 100.00),
    ('Malaysian', 'Child', 80.00),
    ('Foreigner', 'Adult', 150.00),
    ('Foreigner', 'Child', 130.00);

ALTER TABLE bookings
    ADD COLUMN b_booking_total DECIMAL(10, 2) NOT NULL DEFAULT 0.00 AFTER b_passengercount;

ALTER TABLE passenger_manifest
    ADD COLUMN p_age SMALLINT UNSIGNED NULL AFTER p_nationality,
    ADD COLUMN p_fare DECIMAL(10, 2) NOT NULL DEFAULT 0.00 AFTER p_category;

UPDATE passenger_manifest pm
JOIN booking_fares bf
  ON bf.nationality_group = CASE
       WHEN LOWER(TRIM(pm.p_nationality)) = 'malaysian' THEN 'Malaysian'
       ELSE 'Foreigner'
     END
 AND bf.passenger_type = CASE
       WHEN LOWER(TRIM(pm.p_category)) = 'child' THEN 'Child'
       ELSE 'Adult'
     END
SET pm.p_fare = bf.fare;

UPDATE bookings b
LEFT JOIN (
    SELECT booking_id, SUM(p_fare) AS booking_total
    FROM passenger_manifest
    GROUP BY booking_id
) fares ON fares.booking_id = b.booking_id
LEFT JOIN (
    SELECT booking_id, SUM(AO_subtotal) AS addon_total
    FROM ActivityAddOn
    GROUP BY booking_id
) addons ON addons.booking_id = b.booking_id
SET b.b_booking_total = COALESCE(fares.booking_total, 0.00),
    b.b_totaloutstandingbalance = COALESCE(fares.booking_total, 0.00) + COALESCE(addons.addon_total, 0.00);
