-- Extra database for the devbox: tests on MariaDB (docs/handoff.md).
CREATE DATABASE IF NOT EXISTS scout_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL ON scout_test.* TO 'scout'@'%';
