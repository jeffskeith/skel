-- Run once as a MySQL administrator, after checking that both names and accounts are unused.
CREATE DATABASE `skel_dev` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
CREATE DATABASE `skel_test` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;

CREATE USER 'skel_dev'@'127.0.0.1' IDENTIFIED BY RANDOM PASSWORD,
            'skel_test'@'127.0.0.1' IDENTIFIED BY RANDOM PASSWORD;

-- Escape the underscores for MySQL's default partial_revokes=OFF setting.
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES
    ON `skel\_dev`.* TO 'skel_dev'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES
    ON `skel\_test`.* TO 'skel_test'@'127.0.0.1';
