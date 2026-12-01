<?php
/**
 * Kanuhub Fahrtenbuch - SQL-Prüfung für den MCP-Server
 *
 * Lässt nur einzelne, lesende Anweisungen durch (SELECT/WITH/SHOW/DESCRIBE/EXPLAIN).
 * Die eigentliche Absicherung gegen Schreibzugriffe ist die READ-ONLY-Transaktion
 * in <MCP_DIR>/index.php — diese Klasse ist die erste Verteidigungslinie und liefert
 * Claude verständliche Fehlermeldungen.
 *
 * Sensible Spalten (Passwort-Hashes, E-Mail-Adressen, Tracker-Tokens, Nonces) dürfen nicht
 * explizit abgefragt werden; bei SELECT * werden sie in der Ausgabe maskiert.
 * Das schützt vor versehentlicher Preisgabe, ist aber keine Grenze gegen einen
 * Token-Inhaber, der es darauf anlegt.
 */

class McpSqlGuard
{
    /** Erlaubte Anfangs-Schlüsselwörter */
    private const ALLOWED_START = ['SELECT', 'WITH', 'SHOW', 'DESCRIBE', 'DESC', 'EXPLAIN'];

    /**
     * Schlüsselwörter/Funktionen, die nirgends vorkommen dürfen.
     * INSERT/REPLACE fehlen bewusst: das sind auch String-Funktionen, und als
     * Anweisung scheitern sie schon an ALLOWED_START bzw. der READ-ONLY-Transaktion.
     */
    private const FORBIDDEN_WORDS = [
        'UPDATE', 'DELETE', 'DROP', 'ALTER', 'CREATE', 'TRUNCATE',
        'RENAME', 'GRANT', 'REVOKE', 'LOCK', 'UNLOCK', 'CALL', 'HANDLER', 'LOAD',
        'OUTFILE', 'DUMPFILE', 'LOAD_FILE', 'SLEEP', 'BENCHMARK', 'GET_LOCK',
        'RELEASE_LOCK', 'RELEASE_ALL_LOCKS', 'SETVAL', 'NEXTVAL', 'LASTVAL',
    ];

    /** Spalten, deren Inhalt nie ausgegeben wird (Kleinschreibung) */
    public const SENSITIVE_COLUMNS = ['password', 'email', 'api_token', 'nonce', 'authentication_string'];

    /** Tabellen, die komplett gesperrt sind (enthalten Secrets) */
    public const BLOCKED_TABLES = ['app_config'];

    /**
     * Prüft eine SQL-Anweisung.
     *
     * @return array{ok: bool, error?: string, sql?: string, kind?: string}
     *         sql = bereinigte Anweisung ohne abschließendes Semikolon
     */
    public static function check(string $sql): array
    {
        $tokens = self::tokenize($sql, $error);
        if ($error !== null) {
            return ['ok' => false, 'error' => $error];
        }

        // Abschließende Semikolons entfernen, weitere sind verboten
        while ($tokens && end($tokens)['t'] === ';') {
            array_pop($tokens);
        }
        if (!$tokens) {
            return ['ok' => false, 'error' => 'Leere Anweisung.'];
        }
        foreach ($tokens as $tok) {
            if ($tok['t'] === ';') {
                return ['ok' => false, 'error' => 'Nur eine einzelne Anweisung pro Aufruf erlaubt.'];
            }
        }

        // Erstes Wort (öffnende Klammern überspringen: "(SELECT ...) UNION ...")
        $first = null;
        foreach ($tokens as $tok) {
            if ($tok['t'] === '(') {
                continue;
            }
            $first = $tok;
            break;
        }
        if ($first === null || $first['t'] !== 'word' || !in_array(strtoupper($first['v']), self::ALLOWED_START, true)) {
            return ['ok' => false, 'error' => 'Nur lesende Anweisungen erlaubt: ' . implode(', ', self::ALLOWED_START) . '.'];
        }

        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            $tok = $tokens[$i];
            if ($tok['t'] !== 'word' && $tok['t'] !== 'ident') {
                continue;
            }
            $upper = strtoupper($tok['v']);
            $lower = strtolower($tok['v']);

            if ($tok['t'] === 'word' && in_array($upper, self::FORBIDDEN_WORDS, true)) {
                return ['ok' => false, 'error' => "Schlüsselwort/Funktion '{$tok['v']}' ist nicht erlaubt (nur lesender Zugriff)."];
            }
            // SELECT ... FOR UPDATE / LOCK IN SHARE MODE sind durch UPDATE/LOCK abgedeckt.

            if (in_array($lower, self::BLOCKED_TABLES, true)) {
                return ['ok' => false, 'error' => "Tabelle '{$tok['v']}' ist gesperrt (enthält Geheimnisse)."];
            }

            if (in_array($lower, self::SENSITIVE_COLUMNS, true)) {
                // Erlaubt: <spalte> IS [NOT] NULL — verrät nur, ob ein Wert gesetzt ist
                $n1 = $tokens[$i + 1] ?? null;
                $n2 = $tokens[$i + 2] ?? null;
                $n3 = $tokens[$i + 3] ?? null;
                $isNullCheck = $n1 && strtoupper($n1['v']) === 'IS' && $n2 && (
                    strtoupper($n2['v']) === 'NULL'
                    || (strtoupper($n2['v']) === 'NOT' && $n3 && strtoupper($n3['v']) === 'NULL')
                );
                if (!$isNullCheck) {
                    return ['ok' => false, 'error' => "Spalte '{$tok['v']}' ist gesperrt. Erlaubt ist nur '{$tok['v']} IS [NOT] NULL'."];
                }
            }
        }

        $clean = rtrim(trim($sql));
        while (substr($clean, -1) === ';') {
            $clean = rtrim(substr($clean, 0, -1));
        }

        return ['ok' => true, 'sql' => $clean, 'kind' => strtoupper($first['v'])];
    }

    /**
     * Prüft, ob ein Ergebnis-Spaltenname maskiert werden muss.
     */
    public static function isSensitiveColumn(string $name): bool
    {
        return in_array(strtolower($name), self::SENSITIVE_COLUMNS, true);
    }

    /**
     * Zerlegt SQL in grobe Tokens. Strings und Kommentare werden übersprungen,
     * `Bezeichner` als 'ident' geliefert. Ausführbare Kommentare (/*! ... *\/)
     * werden abgelehnt, da MariaDB deren Inhalt ausführt.
     *
     * @return array<int, array{t: string, v: string}>
     */
    private static function tokenize(string $sql, ?string &$error): array
    {
        $error  = null;
        $tokens = [];
        $len    = strlen($sql);
        $i      = 0;

        while ($i < $len) {
            $c    = $sql[$i];
            $next = $i + 1 < $len ? $sql[$i + 1] : '';

            // Whitespace
            if (ctype_space($c)) {
                $i++;
                continue;
            }

            // Kommentare: -- (mit Leerzeichen/Ende), #, /* */
            if (($c === '-' && $next === '-' && ($i + 2 >= $len || ctype_space($sql[$i + 2]) || ctype_cntrl($sql[$i + 2]))) || $c === '#') {
                $end = strpos($sql, "\n", $i);
                $i   = $end === false ? $len : $end + 1;
                continue;
            }
            if ($c === '/' && $next === '*') {
                $after = substr($sql, $i + 2, 2);
                if (($after[0] ?? '') === '!' || strtoupper($after) === 'M!') {
                    $error = 'Ausführbare Kommentare (/*! ... */) sind nicht erlaubt.';
                    return [];
                }
                $end = strpos($sql, '*/', $i + 2);
                if ($end === false) {
                    $error = 'Nicht geschlossener Kommentar.';
                    return [];
                }
                $i = $end + 2;
                continue;
            }

            // Strings und `Bezeichner`
            if ($c === "'" || $c === '"' || $c === '`') {
                $quote = $c;
                $j     = $i + 1;
                $buf   = '';
                $closed = false;
                while ($j < $len) {
                    $ch = $sql[$j];
                    if ($ch === '\\' && $quote !== '`' && $j + 1 < $len) {
                        $buf .= $sql[$j + 1];
                        $j   += 2;
                        continue;
                    }
                    if ($ch === $quote) {
                        if ($j + 1 < $len && $sql[$j + 1] === $quote) { // verdoppeltes Quote
                            $buf .= $quote;
                            $j   += 2;
                            continue;
                        }
                        $closed = true;
                        $j++;
                        break;
                    }
                    $buf .= $ch;
                    $j++;
                }
                if (!$closed) {
                    $error = 'Nicht geschlossener String oder Bezeichner.';
                    return [];
                }
                // Doppelte Anführungszeichen sind in MariaDB (ohne ANSI_QUOTES) Strings
                $tokens[] = ['t' => $quote === '`' ? 'ident' : 'string', 'v' => $buf];
                $i = $j;
                continue;
            }

            // Wörter/Bezeichner (inkl. @var, Zahlen)
            if (ctype_alnum($c) || $c === '_' || $c === '@' || $c === '$' || ord($c) >= 0x80) {
                $j = $i + 1;
                while ($j < $len && (ctype_alnum($sql[$j]) || $sql[$j] === '_' || $sql[$j] === '$' || $sql[$j] === '@' || ord($sql[$j]) >= 0x80)) {
                    $j++;
                }
                $tokens[] = ['t' => 'word', 'v' => substr($sql, $i, $j - $i)];
                $i = $j;
                continue;
            }

            // Einzelzeichen (Operatoren, Klammern, Punkt, Semikolon, ...)
            $tokens[] = ['t' => $c, 'v' => $c];
            $i++;
        }

        return $tokens;
    }
}
