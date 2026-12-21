-- PostgreSQL
-- VIEW (read-only). Monthly count of new CRM accounts per account manager for the last 12 months, 0 if no data.
-- An account belongs to its FIRST account manager (same rule as crm_account_managers_performance).
-- One row per month per manager; filter by iam_user_id for "mine", sum by month for the total.
-- Changing columns needs DROP + CREATE (see schemas/changes/2026_12_21_crm_new_accounts_performance_per_manager.sql).

CREATE OR REPLACE VIEW crm_monthly_new_accounts_performance AS
WITH month_series AS (
         SELECT date_trunc('month', generate_series(date_trunc('month', CURRENT_DATE - interval '11 months'), date_trunc('month', CURRENT_DATE), interval '1 month'))::date AS month_start
        ), first_managers AS (
         SELECT DISTINCT ON (cam.crm_account_id) cam.crm_account_id, cam.iam_user_id
           FROM crm_account_managers cam
          WHERE cam.deleted_at IS NULL
          ORDER BY cam.crm_account_id, cam.created_at, cam.id
        ), managers AS (
         SELECT DISTINCT iam_user_id FROM first_managers
        )
 SELECT ms.month_start,
    (ms.month_start + interval '1 month' - interval '1 day')::date AS month_end,
    to_char(ms.month_start::timestamp with time zone, 'Month YYYY') AS month_name,
    to_char(ms.month_start::timestamp with time zone, 'YYYY-MM') AS month_code,
    m.iam_user_id,
    COALESCE(count(ca.id), 0::bigint) AS count
   FROM month_series ms
     CROSS JOIN managers m
     LEFT JOIN first_managers fm ON fm.iam_user_id = m.iam_user_id
     LEFT JOIN crm_accounts ca ON ca.id = fm.crm_account_id AND ca.deleted_at IS NULL
          AND date_trunc('month', ca.created_at) = ms.month_start
  GROUP BY ms.month_start, m.iam_user_id
  ORDER BY ms.month_start DESC, m.iam_user_id;
