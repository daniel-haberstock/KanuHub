-- 032: Termine/Trainings absagen mit Grund + Reaktivierung durch Super-Admin
-- Wir nutzen termine_meta für die Markierung — ein Termin kann jederzeit abgesagt werden,
-- Super-Admin kann sie wieder reaktivieren (abgesagt_am = NULL).

ALTER TABLE termine_meta
    ADD COLUMN IF NOT EXISTS abgesagt_am    DATETIME NULL AFTER reminder_modi,
    ADD COLUMN IF NOT EXISTS abgesagt_von   INT NULL AFTER abgesagt_am,
    ADD COLUMN IF NOT EXISTS abgesagt_grund VARCHAR(500) NULL AFTER abgesagt_von;
