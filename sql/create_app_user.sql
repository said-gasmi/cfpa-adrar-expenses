-- Dedicated database account for the app (use instead of root).
-- Replace the password, then put the same values in config.local.php.
CREATE USER IF NOT EXISTS 'cfpa_app'@'localhost' IDENTIFIED BY 'change-me';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX ON cfpa_adrar_expenses.* TO 'cfpa_app'@'localhost';
FLUSH PRIVILEGES;
