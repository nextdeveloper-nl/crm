-- PostgreSQL
-- leo4#1470: store the AI / LeadOcean company profile on the CRM account.
--
--   crm_accounts.company_profile  json, NULL = never enriched. Written by PATCH /crm/accounts/{id} (the panel's
--                                 "Enrich" card and the bulk "Enrich companies with AI" action). Shape, normalised by
--                                 CompanyProfileHelper before it is saved:
--                                   { "industry": [text], "sector_focus": [text], "is_startup": bool|null,
--                                     "target_markets": [text], "services": [text], "enriched_at": "ISO-8601",
--                                     "enriched_by": { "source"?: text, "helper"?: text, "model"?: text } }
--
-- Before this column existed the API dropped the field silently and the panel kept results in the browser session only,
-- so every paid enrichment was lost on reload.
--
-- json (not jsonb) on purpose: the NextDeveloper generator only maps json to an array cast and a filter.
-- crm_accounts_perspective gets the column appended last (CREATE OR REPLACE VIEW only allows new columns at the end;
-- no other view depends on crm_accounts_perspective). Filters industry= / sector_focus= / enriched= read it.
--
-- Apply BEFORE deploying the crm release: its PATCH and the perspective filters need the column.
-- Idempotent: safe to run twice.
--
-- Rollback (loses stored profiles):
--   BEGIN;
--   <the view from 2026_11_14_crm_accounts_created_by_owner.sql>
--   ALTER TABLE crm_accounts DROP COLUMN IF EXISTS company_profile;
--   COMMIT;

BEGIN;

ALTER TABLE crm_accounts ADD COLUMN IF NOT EXISTS company_profile json;

COMMENT ON COLUMN crm_accounts.company_profile IS 'Enriched company profile (AI analyze-customer / LeadOcean), NULL = never enriched. leo4#1470';

CREATE OR REPLACE VIEW crm_accounts_perspective AS
SELECT crm_accounts.id,
    crm_accounts.uuid,
    iam_accounts.name,
    iu.fullname AS account_owners_fullname,
    iu.email AS account_owners_email,
    iu.phone_number AS account_owners_phone_number,
    iam_accounts.common_domain_id,
    u_cd.name AS domain_name,
    iam_accounts.common_country_id,
    u_cc.name AS country_name,
    iam_accounts.phone_number,
    iam_accounts.description,
    iam_accounts.iam_account_type_id,
    n_iat.name AS account_type,
    crm_accounts.is_paying_customer,
    crm_accounts.common_city_id,
    crm_accounts."position",
    crm_accounts.risk_level,
    iam_accounts.iam_user_id,
    iam_accounts.id AS iam_account_id,
    '-1'::integer AS total_user_count,
    '-1'::integer AS registered_user_count,
    crm_accounts.is_sdr_qualified,
    crm_accounts.is_sdr_qualification_required,
    crm_accounts.disqualification_reason,
    crm_accounts.office_phone_number,
    crm_accounts.office_phone_extension,
    crm_accounts.office_email,
    crm_accounts.is_disabled,
    crm_accounts.disabling_reason,
    crm_accounts.is_suspended,
    crm_accounts.suspension_reason,
    ARRAY( SELECT DISTINCT unnest(COALESCE(iam_accounts.tags, ARRAY[]::text[]) || COALESCE(crm_accounts.tags, ARRAY[]::text[])) AS unnest) AS tags,
    iam_accounts.created_at,
    iam_accounts.updated_at,
    iam_accounts.deleted_at,
    crm_accounts.owner_iam_account_id,
    crm_accounts.is_created_by_owner,
    crm_accounts.company_profile
   FROM iam_accounts
     JOIN crm_accounts ON iam_accounts.id = crm_accounts.iam_account_id
     LEFT JOIN iam_users iu ON iam_accounts.iam_user_id = iu.id
     LEFT JOIN accounting_accounts aa ON iam_accounts.id = aa.iam_account_id
     LEFT JOIN common_domains u_cd ON iam_accounts.common_domain_id = u_cd.id
     LEFT JOIN common_countries u_cc ON iam_accounts.common_country_id = u_cc.id
     LEFT JOIN iam_account_types n_iat ON iam_accounts.iam_account_type_id = n_iat.id
  WHERE iam_accounts.deleted_at IS NULL;

COMMIT;
