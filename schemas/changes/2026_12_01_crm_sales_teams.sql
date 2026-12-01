-- PostgreSQL
-- CRM sales teams (for the sales-team-lead role).
--
-- These are CRM-only sales teams. They have nothing to do with the team accounts of IAM: no FK to those tables,
-- the only references to the shared platform are iam_accounts and iam_users.
--
--   crm_sales_teams         a team of sales people inside one iam account. name + alias + description, one lead.
--   crm_sales_team_members  who is in the team. A user is in at most one live team per account.
--
-- A sales-team-lead sees and works on the records of the members of the teams they lead (SalesTeamLeadRole).
--
-- NOT applied by Claude: run this by hand (no Laravel migrations in this project).

BEGIN;

CREATE SEQUENCE IF NOT EXISTS crm_sales_teams_id_seq;

CREATE TABLE IF NOT EXISTS crm_sales_teams (
    id                  bigint NOT NULL DEFAULT nextval('crm_sales_teams_id_seq'::regclass),
    uuid                uuid NOT NULL DEFAULT gen_random_uuid(),
    name                text NOT NULL,
    alias               text,                 -- short label, unique per account among live teams
    description         text,
    lead_iam_user_id    bigint,               -- the sales-team-lead of this team
    iam_account_id      bigint NOT NULL,
    iam_user_id         bigint NOT NULL,      -- who created the team
    created_at          timestamp with time zone NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          timestamp with time zone NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at          timestamp with time zone,
    CONSTRAINT crm_sales_teams_pkey PRIMARY KEY (id),
    CONSTRAINT crm_sales_teams_account_fk FOREIGN KEY (iam_account_id) REFERENCES iam_accounts (id),
    CONSTRAINT crm_sales_teams_user_fk FOREIGN KEY (iam_user_id) REFERENCES iam_users (id),
    CONSTRAINT crm_sales_teams_lead_fk FOREIGN KEY (lead_iam_user_id) REFERENCES iam_users (id)
);

CREATE UNIQUE INDEX IF NOT EXISTS crm_sales_teams_uuid_uq ON crm_sales_teams (uuid);
CREATE UNIQUE INDEX IF NOT EXISTS crm_sales_teams_alias_uq
    ON crm_sales_teams (iam_account_id, lower(alias)) WHERE deleted_at IS NULL AND alias IS NOT NULL;
CREATE INDEX IF NOT EXISTS crm_sales_teams_lead_idx ON crm_sales_teams (lead_iam_user_id) WHERE deleted_at IS NULL;

CREATE SEQUENCE IF NOT EXISTS crm_sales_team_members_id_seq;

CREATE TABLE IF NOT EXISTS crm_sales_team_members (
    id                  bigint NOT NULL DEFAULT nextval('crm_sales_team_members_id_seq'::regclass),
    uuid                uuid NOT NULL DEFAULT gen_random_uuid(),
    crm_sales_team_id   bigint NOT NULL,
    member_iam_user_id  bigint NOT NULL,      -- the sales person who is in the team
    iam_account_id      bigint NOT NULL,
    iam_user_id         bigint NOT NULL,      -- who added the member
    created_at          timestamp with time zone NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          timestamp with time zone NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at          timestamp with time zone,
    CONSTRAINT crm_sales_team_members_pkey PRIMARY KEY (id),
    CONSTRAINT crm_sales_team_members_team_fk FOREIGN KEY (crm_sales_team_id) REFERENCES crm_sales_teams (id),
    CONSTRAINT crm_sales_team_members_member_fk FOREIGN KEY (member_iam_user_id) REFERENCES iam_users (id),
    CONSTRAINT crm_sales_team_members_account_fk FOREIGN KEY (iam_account_id) REFERENCES iam_accounts (id),
    CONSTRAINT crm_sales_team_members_user_fk FOREIGN KEY (iam_user_id) REFERENCES iam_users (id)
);

CREATE UNIQUE INDEX IF NOT EXISTS crm_sales_team_members_uuid_uq ON crm_sales_team_members (uuid);
-- one live team per user per account
CREATE UNIQUE INDEX IF NOT EXISTS crm_sales_team_members_member_uq
    ON crm_sales_team_members (iam_account_id, member_iam_user_id) WHERE deleted_at IS NULL;
CREATE INDEX IF NOT EXISTS crm_sales_team_members_team_idx ON crm_sales_team_members (crm_sales_team_id) WHERE deleted_at IS NULL;

COMMIT;
