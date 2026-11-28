-- ALPHA GARAGE: Phase 2 SMS delivery status reconciliation
-- SmsService records a successful external gateway dispatch as 'delivered'.
-- The original enum allowed only sent/queued/failed, so strict SQL mode rejected
-- the update. Add the intended status without changing historical rows.

ALTER TABLE sms_logs
    MODIFY status ENUM('sent', 'queued', 'delivered', 'failed') NOT NULL DEFAULT 'sent';