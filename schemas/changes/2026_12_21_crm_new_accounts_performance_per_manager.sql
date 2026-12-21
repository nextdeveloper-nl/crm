-- PostgreSQL
-- New-accounts performance views were counting every iam_account (not just the viewer's). They now count crm_accounts per
-- first account manager and expose iam_user_id. Column list changes, so the views are dropped and recreated.
BEGIN;
DROP VIEW IF EXISTS crm_monthly_new_accounts_performance;
DROP VIEW IF EXISTS crm_weekly_new_accounts_performance;


CREATE VIEW crm_monthly_new_accounts_performance AS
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


CREATE VIEW crm_weekly_new_accounts_performance AS
WITH week_series AS (
         SELECT date_trunc('week', generate_series(CURRENT_DATE - interval '1 year', CURRENT_DATE::timestamp, interval '7 days'))::date AS week_start
        ), first_managers AS (
         SELECT DISTINCT ON (cam.crm_account_id) cam.crm_account_id, cam.iam_user_id
           FROM crm_account_managers cam
          WHERE cam.deleted_at IS NULL
          ORDER BY cam.crm_account_id, cam.created_at, cam.id
        ), managers AS (
         SELECT DISTINCT iam_user_id FROM first_managers
        )
 SELECT ws.week_start,
    ws.week_start + interval '6 days' AS week_end,
    to_char(ws.week_start::timestamp with time zone, 'IYYY-IW') AS week_number,
    m.iam_user_id,
    COALESCE(count(ca.id), 0::bigint) AS count
   FROM week_series ws
     CROSS JOIN managers m
     LEFT JOIN first_managers fm ON fm.iam_user_id = m.iam_user_id
     LEFT JOIN crm_accounts ca ON ca.id = fm.crm_account_id AND ca.deleted_at IS NULL
          AND date_trunc('week', ca.created_at) = ws.week_start
  GROUP BY ws.week_start, m.iam_user_id
  ORDER BY ws.week_start DESC, m.iam_user_id;

COMMIT;
