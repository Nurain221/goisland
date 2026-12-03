ALTER TABLE bookings
    ADD COLUMN b_rejection_reason TEXT NULL AFTER b_admin_approval;
