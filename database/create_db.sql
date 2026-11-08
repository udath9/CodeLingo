-- Run once as the MariaDB root user (see the commands below).
-- Creates the database and a limited app user. DEV password only:
-- production gets a different, strong password stored in AWS Parameter Store.

CREATE DATABASE IF NOT EXISTS codelingo
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- The app never needs to create or drop tables, so it only gets data rights.
-- Two host entries so it works whether MariaDB sees us as localhost or 127.0.0.1.
CREATE USER IF NOT EXISTS 'codelingo_app'@'localhost' IDENTIFIED BY 'codelingo_dev';
CREATE USER IF NOT EXISTS 'codelingo_app'@'127.0.0.1' IDENTIFIED BY 'codelingo_dev';

GRANT SELECT, INSERT, UPDATE, DELETE ON codelingo.* TO 'codelingo_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON codelingo.* TO 'codelingo_app'@'127.0.0.1';

FLUSH PRIVILEGES;