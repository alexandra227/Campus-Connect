-- ─────────────────────────────────────────────────────────────
-- fix_org_deletion_columns.sql
-- Run this in phpMyAdmin or your MySQL client to fix the
-- org_deletion_requests table that was created without all columns.
-- ─────────────────────────────────────────────────────────────

ALTER TABLE org_deletion_requests
  ADD COLUMN IF NOT EXISTS reject_reason TEXT NULL         AFTER status,
  ADD COLUMN IF NOT EXISTS resolved_by   INT  NULL         AFTER reject_reason,
  ADD COLUMN IF NOT EXISTS resolved_at   TIMESTAMP NULL    AFTER resolved_by;

-- Add foreign key for resolved_by if not already present
-- (run separately if the above already added the column)
ALTER TABLE org_deletion_requests
  ADD CONSTRAINT IF NOT EXISTS fk_org_del_resolved_by
  FOREIGN KEY (resolved_by) REFERENCES users(id) ON DELETE SET NULL;
