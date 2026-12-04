-- Run after 20261204_add_bulk_booking_approval_setting.sql.
INSERT INTO app_settings (setting_key, setting_value)
VALUES ('auto_booking_approval_enabled', '0')
ON DUPLICATE KEY UPDATE setting_key = VALUES(setting_key);

DELETE FROM app_settings
WHERE setting_key = 'bulk_booking_approval_enabled';
