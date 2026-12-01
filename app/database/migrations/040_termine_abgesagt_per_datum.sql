-- 040: Absage pro Termin-Datum (statt pro Serie)
--
-- Problem: termine_meta.termin_id_extern ist PRIMARY KEY, also pro Serie nur EINE Zeile.
-- Bei wiederkehrenden Terminen wirkte abgesagt_* deshalb auf ALLE Vorkommen.
--
-- Lösung: Eigene Tabelle mit Composite-PK (termin_id, termin_datum) — analog
-- termin_anmeldungen / training_abmeldungen / termin_cache.

CREATE TABLE IF NOT EXISTS termine_abgesagt (
    termin_id      VARCHAR(64) NOT NULL,
    termin_datum   DATE        NOT NULL,
    abgesagt_am    DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    abgesagt_von   INT         NOT NULL,
    abgesagt_grund VARCHAR(500) NULL,
    PRIMARY KEY (termin_id, termin_datum),
    INDEX idx_abgesagt_am (abgesagt_am)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Hinweis: Die Datenreparatur (alte Serien-Absagen aufheben) erfolgt in
-- Migration 041 — separat dokumentiert, damit nachvollziehbar bleibt.
