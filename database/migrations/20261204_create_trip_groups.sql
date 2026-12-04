CREATE TABLE IF NOT EXISTS trip_groups (
    trip_group_id INT NOT NULL AUTO_INCREMENT,
    b_date DATE NOT NULL,
    boat_id INT NULL,
    status ENUM('Open', 'Assigned', 'Cancelled') NOT NULL DEFAULT 'Open',
    created_by INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (trip_group_id),
    INDEX trip_group_date_status_idx (b_date, status),
    INDEX trip_group_boat_status_idx (boat_id, status)
) ENGINE=InnoDB;

ALTER TABLE bookings
    ADD COLUMN trip_group_id INT NULL DEFAULT NULL AFTER boat_id,
    ADD INDEX bookings_trip_group_idx (trip_group_id);
