-- Migration 002: Standard-Chat-Kanäle
INSERT IGNORE INTO chat_kanaele (id, name, erstellt_von, typ, zugang) VALUES
(1, 'Allgemein',       1, 'gruppe', 'alle'),
(2, 'Vorstand',        1, 'gruppe', 'vorstand'),
(3, 'Rennsport-Team',  1, 'gruppe', 'trainingsgruppe');

-- Seed Standard-Brett-Kategorien
INSERT IGNORE INTO brett_kategorien (id, name, typ, erstellt_von) VALUES
(1, 'Allgemein',    'text',    1),
(2, 'Verkauf',      'verkauf', 1),
(3, 'Gesuche',      'verkauf', 1);
