-- PostgreSQL
-- Send a quote from the sales person's own mailbox (leo4#1587).
--
-- crm_quotes.sent_at: the last time the quote was emailed to the customer. Written by leo4 after the
-- mailbox accepted the email (never by a user); NULL = never sent. Who sent it and to whom is kept in the
-- email record (communication_messages) and in the opportunity / customer history.
--
-- Hand-run, idempotent. Apply once per environment, before deploying leo4 with the send flow.

BEGIN;

ALTER TABLE crm_quotes ADD COLUMN IF NOT EXISTS sent_at timestamp with time zone;

COMMENT ON COLUMN crm_quotes.sent_at IS '[ro] Last time the quote was emailed to the customer (leo4#1587)';

COMMIT;
