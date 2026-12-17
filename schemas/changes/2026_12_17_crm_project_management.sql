-- PostgreSQL
-- Project management (panel-v6.2 Projects page): projects become a board of their own.
--
-- crm_projects gains:
--   description  free text shown in the project drawer
--   status       the board column: not_started | in_progress | at_risk | done. Users move cards by hand;
--                crm:projects-refresh-status moves in_progress projects with late tasks to at_risk.
--   start_date   rolled up from the project's tasks (earliest start); editable while the project has no tasks
--   due_date     rolled up from the project's tasks (latest due); editable while the project has no tasks
--   progress     0-100, the duration-weighted average of the project's top-level tasks
--   sort_order   manual order inside a board column
--
-- Tasks belong to a project through crm_tasks.object_type = 'NextDeveloper\CRM\Database\Models\Projects' and
-- crm_tasks.object_id = crm_projects.id; the index below serves those lookups.

BEGIN;

ALTER TABLE crm_projects ADD COLUMN IF NOT EXISTS description text;
ALTER TABLE crm_projects ADD COLUMN IF NOT EXISTS status text NOT NULL DEFAULT 'not_started';
ALTER TABLE crm_projects ADD COLUMN IF NOT EXISTS start_date timestamp with time zone;
ALTER TABLE crm_projects ADD COLUMN IF NOT EXISTS due_date timestamp with time zone;
ALTER TABLE crm_projects ADD COLUMN IF NOT EXISTS progress integer NOT NULL DEFAULT 0;
ALTER TABLE crm_projects ADD COLUMN IF NOT EXISTS sort_order integer NOT NULL DEFAULT 0;

ALTER TABLE crm_projects DROP CONSTRAINT IF EXISTS crm_projects_status_check;
ALTER TABLE crm_projects ADD CONSTRAINT crm_projects_status_check
    CHECK (status IN ('not_started', 'in_progress', 'at_risk', 'done'));

ALTER TABLE crm_projects DROP CONSTRAINT IF EXISTS crm_projects_progress_check;
ALTER TABLE crm_projects ADD CONSTRAINT crm_projects_progress_check CHECK (progress BETWEEN 0 AND 100);

ALTER TABLE crm_projects DROP CONSTRAINT IF EXISTS crm_projects_schedule_order_check;
ALTER TABLE crm_projects ADD CONSTRAINT crm_projects_schedule_order_check
    CHECK (start_date IS NULL OR due_date IS NULL OR due_date >= start_date);

CREATE INDEX IF NOT EXISTS crm_projects_board_idx ON crm_projects (iam_account_id, status, sort_order) WHERE deleted_at IS NULL;
CREATE INDEX IF NOT EXISTS crm_tasks_object_idx ON crm_tasks (object_type, object_id) WHERE deleted_at IS NULL;

COMMENT ON COLUMN crm_projects.status IS 'Board column: not_started, in_progress, at_risk or done.';
COMMENT ON COLUMN crm_projects.progress IS 'Percent done, 0-100, rolled up from the project''s tasks.';

COMMIT;

-- Rollback:
-- BEGIN;
-- DROP INDEX IF EXISTS crm_tasks_object_idx;
-- DROP INDEX IF EXISTS crm_projects_board_idx;
-- ALTER TABLE crm_projects DROP CONSTRAINT IF EXISTS crm_projects_schedule_order_check;
-- ALTER TABLE crm_projects DROP CONSTRAINT IF EXISTS crm_projects_progress_check;
-- ALTER TABLE crm_projects DROP CONSTRAINT IF EXISTS crm_projects_status_check;
-- ALTER TABLE crm_projects DROP COLUMN IF EXISTS sort_order, DROP COLUMN IF EXISTS progress,
--     DROP COLUMN IF EXISTS due_date, DROP COLUMN IF EXISTS start_date, DROP COLUMN IF EXISTS status,
--     DROP COLUMN IF EXISTS description;
-- COMMIT;
