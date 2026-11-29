-- Migration: persist the public HTTP URL for every stored file.
--
--   psql -h 127.0.0.1 -p 5432 -U postgres -d dockeeper \
--     -f database/migrations/001_add_file_url.sql
--
-- The literal below is an example base from a /dockeeper-git/DocKeeper/public
-- deployment. Edit it if your files were served from a different base.

ALTER TABLE stored_files
    ADD COLUMN IF NOT EXISTS file_url VARCHAR(2048);

UPDATE stored_files
   SET file_url = 'http://localhost/dockeeper-git/DocKeeper/files' || target_dir || '/' || stored_filename
 WHERE file_url IS NULL OR file_url = '';

ALTER TABLE stored_files
    ALTER COLUMN file_url SET NOT NULL;

COMMENT ON COLUMN stored_files.file_url IS
    'Direct browser URL derived from the request: <base-before-/public>/files/<target_dir>/<stored_filename>.';
