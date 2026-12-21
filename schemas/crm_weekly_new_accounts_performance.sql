-- PostgreSQL
-- VIEW (read-only). Weekly count of new CRM accounts per account manager for the last 52 weeks, 0 if no data.
-- An account belongs to its FIRST account manager (same rule as crm_account_managers_performance).
-- One row per week per manager; filter by iam_user_id for "mine", sum by week for the total.

CREATE OR REPLACE VIEW crm_weekly_new_accounts_performance AS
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
