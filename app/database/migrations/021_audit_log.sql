-- 021: Audit-Log für sicherheits- und datenschutzrelevante Aktionen
-- Speichert WER WAS WANN WO gemacht hat — Retention 18 Monate (manueller Cleanup)

CREATE TABLE IF NOT EXISTS audit_log (
    id            BIGINT AUTO_INCREMENT PRIMARY KEY,
    erstellt_am   DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actor_user_id INT         NULL,
    actor_name    VARCHAR(120) NULL,
    actor_ip      VARCHAR(45)  NULL,           -- IPv4 oder IPv6
    aktion        VARCHAR(80)  NOT NULL,       -- z.B. login_ok, login_fail, eintrag_loeschen, push_versenden
    zielobjekt    VARCHAR(80)  NULL,           -- z.B. brett_eintraege, chat_kanaele, news
    ziel_id       VARCHAR(64)  NULL,           -- ID des betroffenen Objekts (string für Mixed-Keys)
    details       TEXT         NULL,           -- JSON-Snippet mit Kontext (Vorher/Nachher, Grund, etc.)
    user_agent    VARCHAR(255) NULL,
    INDEX idx_audit_actor (actor_user_id, erstellt_am),
    INDEX idx_audit_aktion (aktion, erstellt_am),
    INDEX idx_audit_ziel (zielobjekt, ziel_id),
    INDEX idx_audit_zeit (erstellt_am)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
