-- PostgreSQL
-- A project no longer needs a repository: crm_projects.url becomes optional.
-- Dropping NOT NULL only changes the catalog (no table rewrite) and is safe to run twice.

BEGIN;

ALTER TABLE crm_projects ALTER COLUMN url DROP NOT NULL;

COMMIT;

-- Rollback (fails while any project has no url):
-- ALTER TABLE crm_projects ALTER COLUMN url SET NOT NULL;
