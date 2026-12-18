-- PostgreSQL

CREATE TABLE crm_projects (
    id                  bigint NOT NULL DEFAULT nextval('crm_projects_id_seq'::regclass),
    uuid                uuid DEFAULT gen_random_uuid(),
    name                text NOT NULL,
    url                 text,
    project_id          text,
    token               text,
    crm_account_id      bigint NOT NULL,
    iam_user_id         bigint NOT NULL,
    iam_account_id      bigint NOT NULL,
    created_at          timestamp with time zone DEFAULT now(),
    updated_at          timestamp with time zone DEFAULT now(),
    deleted_at          timestamp with time zone,
    crm_opportunity_id  bigint,
    description         text,
    status              text NOT NULL DEFAULT 'not_started',
    start_date          timestamp with time zone,
    due_date            timestamp with time zone,
    progress            integer NOT NULL DEFAULT 0,
    sort_order          integer NOT NULL DEFAULT 0,
    flow_pipeline_id    bigint,
    CONSTRAINT crm_projects_status_check CHECK (status IN ('not_started', 'in_progress', 'at_risk', 'done')),
    CONSTRAINT crm_projects_progress_check CHECK (progress BETWEEN 0 AND 100),
    CONSTRAINT crm_projects_schedule_order_check CHECK (start_date IS NULL OR due_date IS NULL OR due_date >= start_date),
    CONSTRAINT crm_projects_flow_pipeline_id_fkey FOREIGN KEY (flow_pipeline_id) REFERENCES flow_pipelines(id) ON DELETE SET NULL,
    CONSTRAINT crm_projects_pkey PRIMARY KEY (id)
);
