CREATE TABLE IF NOT EXISTS activityaddon (
    booking_id INT NOT NULL,
    ActivityID INT NOT NULL,
    AO_quantityBooked INT UNSIGNED NOT NULL,
    AO_subtotal DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    PRIMARY KEY (booking_id, ActivityID),
    INDEX activity_addon_activity_booking_idx (ActivityID, booking_id)
) ENGINE=InnoDB;
