ALTER TABLE bekannte_nutzer
    ADD COLUMN IF NOT EXISTS membership_no VARCHAR(40) NULL AFTER email,
    ADD INDEX IF NOT EXISTS idx_membership_no (membership_no);
