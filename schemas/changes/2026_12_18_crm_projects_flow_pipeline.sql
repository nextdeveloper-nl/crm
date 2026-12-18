-- PostgreSQL
-- leo4: a project IS a flow pipeline (like an AI marketing campaign): its stages are the board columns and its tasks
-- are the pipeline's cards (flow_items of object_type NextDeveloper\CRM\Tasks).
--
-- crm_projects gains flow_pipeline_id, the project's own pipeline (kind 'project'). The pipeline points back with
-- flow_pipelines.object_type = 'NextDeveloper\CRM\Projects' and object_id = crm_projects.id.
-- crm_projects.status stays as a column but is derived from the stages for projects with a pipeline.
--
-- Existing projects get a pipeline from the crm:projects-backfill-pipelines command (not from SQL).

BEGIN;

ALTER TABLE crm_projects ADD COLUMN IF NOT EXISTS flow_pipeline_id bigint;

ALTER TABLE crm_projects DROP CONSTRAINT IF EXISTS crm_projects_flow_pipeline_id_fkey;
ALTER TABLE crm_projects ADD CONSTRAINT crm_projects_flow_pipeline_id_fkey
    FOREIGN KEY (flow_pipeline_id) REFERENCES flow_pipelines(id) ON DELETE SET NULL;

CREATE INDEX IF NOT EXISTS crm_projects_flow_pipeline_id_idx ON crm_projects (flow_pipeline_id) WHERE deleted_at IS NULL;

COMMIT;

-- Rollback:
-- BEGIN;
-- DROP INDEX IF EXISTS crm_projects_flow_pipeline_id_idx;
-- ALTER TABLE crm_projects DROP CONSTRAINT IF EXISTS crm_projects_flow_pipeline_id_fkey;
-- ALTER TABLE crm_projects DROP COLUMN IF EXISTS flow_pipeline_id;
-- COMMIT;
