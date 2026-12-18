-- PostgreSQL
-- CRM projects: the url is optional, customers are not forced to attach a URL to a project.
-- NOT YET APPLIED: run manually (staging first). Safe/instant; existing rows keep their values.

ALTER TABLE crm_projects ALTER COLUMN url DROP NOT NULL;
