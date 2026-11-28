-- MySQL schema for the file storage microservice.
-- Metadata only: file binaries live on disk under the configured root_dir.

CREATE DATABASE IF NOT EXISTS dockeeper
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE dockeeper;

CREATE TABLE IF NOT EXISTS stored_files (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    stored_filename  VARCHAR(255)    NOT NULL COMMENT 'Server-generated name on disk',
    original_filename VARCHAR(255)   NOT NULL COMMENT 'Name supplied by the client',
    target_dir       VARCHAR(255)    NOT NULL COMMENT 'Normalized directory, e.g. /recipt',
    full_path        VARCHAR(1024)   NOT NULL COMMENT 'Absolute path inside the storage root',
    mime_type        VARCHAR(127)    NOT NULL COMMENT 'MIME type detected from file content',
    extension        VARCHAR(16)     NOT NULL COMMENT 'Lowercase extension',
    file_size        INT UNSIGNED    NOT NULL COMMENT 'Size in bytes',
    created_at       TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    -- Prefix lengths keep this index valid on older MySQL row formats too.
    UNIQUE KEY uq_stored_files_dir_name (target_dir(191), stored_filename(191)),
    KEY idx_stored_files_created_at (created_at)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;
