DELETE FROM app_settings
WHERE setting_key IN ('auto_booking_approval_enabled', 'bulk_booking_approval_enabled');
