-- Production migration for the pre-existing live `ngos` table.
-- Run only after confirming these columns are missing in production.

ALTER TABLE ngos ADD COLUMN user_id INT NULL;
ALTER TABLE ngos ADD COLUMN kyc_status ENUM('PENDING','UNDER_REVIEW','APPROVED','REJECTED') DEFAULT 'PENDING';
ALTER TABLE ngos ADD COLUMN kyc_reviewed_by INT NULL;
ALTER TABLE ngos ADD COLUMN kyc_reviewed_at TIMESTAMP NULL;
CREATE INDEX idx_ngos_user_id ON ngos (user_id);
CREATE INDEX idx_ngos_kyc_status ON ngos (kyc_status);
