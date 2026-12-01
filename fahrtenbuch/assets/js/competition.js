/**
 * Competition-Result-Modal Controller
 *
 * Exponiert `window.KH_Competition.open(tripId)` zur Verwendung aus
 * statistik/index.php (Fahrten-Tab) und admin/trips.php.
 *
 * Voraussetzungen:
 *   - includes/modals/competition-result-modal.php inkludiert
 *   - window.APP_BASE_PATH gesetzt
 */
(function() {
    'use strict';

    var base = window.APP_BASE_PATH || '';
    var _currentTripId = null;

    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function fmtDate(iso) {
        if (!iso) return '';
        var p = iso.substring(0, 10).split('-');
        return p.length === 3 ? p[2] + '.' + p[1] + '.' + p[0] : iso;
    }

    // HH:MM:SS-Helper (mirrored aus CompetitionTracker)
    function secondsToHms(sec) {
        if (sec == null || sec < 0) return [null, null, null];
        var h = Math.floor(sec / 3600);
        var m = Math.floor((sec % 3600) / 60);
        var s = sec % 60;
        return [h, m, s];
    }

    function hmsToSeconds() {
        var h = parseInt(document.getElementById('cr_time_h').value, 10) || 0;
        var m = parseInt(document.getElementById('cr_time_m').value, 10) || 0;
        var s = parseInt(document.getElementById('cr_time_s').value, 10) || 0;
        if (h === 0 && m === 0 && s === 0) return null;
        return h * 3600 + m * 60 + s;
    }

    // ── Modal oeffnen ────────────────────────────────────────────────

    function open(tripId, existingResult) {
        _currentTripId = tripId;
        document.getElementById('cr_trip_id').value = tripId;
        document.getElementById('cr_result').innerHTML = '';

        // Reset
        ['cr_discipline', 'cr_boat_class', 'cr_placement', 'cr_participants', 'cr_age_class', 'cr_notes', 'cr_distance', 'cr_time_h', 'cr_time_m', 'cr_time_s', 'cr_race_time_seconds']
            .forEach(function(id) {
                var el = document.getElementById(id);
                if (el) el.value = '';
            });

        // Trip-Info laden
        loadTripInfo(tripId);

        // Bestehendes Result vorbefuellen (falls explicit uebergeben, sonst per fetch)
        if (existingResult) {
            populate(existingResult);
        } else {
            // Per API laden — Beta hat keinen dedizierten Endpoint, also Trip-Get nutzen
            // und Result inline mitliefern. Falls Endpoint nicht existiert: stille Annahme leer.
            fetchExistingResult(tripId);
        }

        var modal = new bootstrap.Modal(document.getElementById('competitionResultModal'));
        modal.show();
    }

    function loadTripInfo(tripId) {
        var info = document.getElementById('cr_tripInfo');
        info.innerHTML = '<div class="text-muted small">Lade Trip…</div>';
        fetch(base + '/api/trips/get.php?id=' + tripId)
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (!d.trip) {
                    info.innerHTML = '<div class="text-danger small">Trip ' + tripId + ' nicht gefunden.</div>';
                    return;
                }
                var t = d.trip;
                info.innerHTML =
                    '<div><strong>Trip #' + tripId + '</strong> &middot; ' + esc(t.boat_name || '—') + '</div>'
                    + '<div class="small text-muted">'
                    + fmtDate(t.start_date) + (t.crew_names ? ' &middot; Crew: ' + esc(t.crew_names) : '')
                    + '</div>';
                // km aus dem Trip vorbefuellen (z.B. beim Live-Ende bereits gesetzt),
                // nur wenn der Nutzer noch nichts eingetragen hat.
                var distEl = document.getElementById('cr_distance');
                if (distEl && !distEl.value && t.distance != null && t.distance !== '' && parseFloat(t.distance) > 0) {
                    distEl.value = String(t.distance).replace('.', ',');
                }
            })
            .catch(function() {
                info.innerHTML = '<div class="text-warning small">Trip-Info konnte nicht geladen werden.</div>';
            });
    }

    function fetchExistingResult(tripId) {
        // Nutze die Get-Endpoint Erweiterung — falls noch nicht vorhanden, kein Problem
        fetch(base + '/api/trips/get.php?id=' + tripId + '&include_competition=1')
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.competition_result) populate(d.competition_result);
            })
            .catch(function() { /* ignore */ });
    }

    function populate(r) {
        if (!r) return;
        document.getElementById('cr_discipline').value      = r.discipline      || '';
        document.getElementById('cr_boat_class').value      = r.boat_class      || '';
        document.getElementById('cr_age_class').value       = r.age_class       || '';
        document.getElementById('cr_placement').value       = r.placement       || '';
        document.getElementById('cr_participants').value    = r.participants_total || '';
        document.getElementById('cr_notes').value           = r.notes           || '';
        var hms = secondsToHms(parseInt(r.race_time_seconds, 10));
        document.getElementById('cr_time_h').value = hms[0] != null ? hms[0] : '';
        document.getElementById('cr_time_m').value = hms[1] != null ? hms[1] : '';
        document.getElementById('cr_time_s').value = hms[2] != null ? hms[2] : '';
    }

    // ── Submit ──────────────────────────────────────────────────────

    function submit() {
        var form = document.getElementById('crForm');
        var resultEl = document.getElementById('cr_result');

        // Platzierung/Teilnehmer sind optional — nur pruefen, wenn ausgefuellt.
        var placeRaw = (document.getElementById('cr_placement').value || '').trim();
        var partRaw  = (document.getElementById('cr_participants').value || '').trim();
        var place = placeRaw === '' ? null : parseInt(placeRaw, 10);
        var part  = partRaw  === '' ? null : parseInt(partRaw, 10);

        function fail(msg) {
            resultEl.innerHTML = '<div class="alert alert-warning mt-3 mb-0">' + esc(msg) + '</div>';
        }
        if (place !== null && (isNaN(place) || place < 1)) {
            return fail('Bitte eine Platzierung ab 1 eintragen – oder das Feld leer lassen.');
        }
        if (part !== null && (isNaN(part) || part < 1)) {
            return fail('Das Teilnehmerfeld muss mindestens 1 sein – oder leer lassen.');
        }
        if (place !== null && part !== null && place > part) {
            return fail('Die Platzierung kann nicht größer sein als das Teilnehmerfeld.');
        }
        resultEl.innerHTML = '';

        if (!form.checkValidity()) { form.reportValidity(); return; }

        // Race-Time aus 3 Inputs zusammensetzen
        var sec = hmsToSeconds();
        document.getElementById('cr_race_time_seconds').value = sec != null ? sec : '';

        var btn = document.getElementById('cr_submitBtn');
        btn.disabled = true;

        var fd = new FormData(form);
        fetch(base + '/api/trips/competition-result.php', { method: 'POST', body: fd })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                btn.disabled = false;
                var resultEl = document.getElementById('cr_result');
                if (!d.success) {
                    resultEl.innerHTML = '<div class="alert alert-danger mt-3">' + esc(d.message || 'Fehler') + '</div>';
                    return;
                }
                var msg = '<div class="alert alert-success mt-3">Ergebnis gespeichert.';
                if (d.new_badges_count) {
                    msg += '<div class="mt-2"><strong>Neue Errungenschaft:</strong> ' + (d.new_badges_html || '') + '</div>';
                }
                msg += '</div>';
                resultEl.innerHTML = msg;
                setTimeout(function() {
                    var inst = bootstrap.Modal.getInstance(document.getElementById('competitionResultModal'));
                    if (inst) inst.hide();
                    if (typeof window.KH_Competition.onSaved === 'function') {
                        window.KH_Competition.onSaved(d);
                    } else {
                        // Kiosk-Default: nach dem Renn-Ergebnis (das den Trip beendet)
                        // Bootslisten UND Status-Panel aktualisieren — das Boot ist zurueck.
                        document.dispatchEvent(new CustomEvent('kh:refresh-boats'));
                        document.dispatchEvent(new CustomEvent('kh:trip-ended', { detail: { tripId: _currentTripId } }));
                        if (typeof window.loadBoatLists === 'function') window.loadBoatLists();
                    }
                }, 1200);
            })
            .catch(function(e) {
                btn.disabled = false;
                document.getElementById('cr_result').innerHTML =
                    '<div class="alert alert-danger mt-3">Verbindungsfehler: ' + esc(e.message) + '</div>';
            });
    }

    // Submit-Button binden (einmalig beim DOMReady)
    document.addEventListener('DOMContentLoaded', function() {
        var btn = document.getElementById('cr_submitBtn');
        if (btn) btn.addEventListener('click', submit);
    });

    // Export
    window.KH_Competition = {
        open: open,
        onSaved: null   // optional callback fuer Pages, z.B. Page-Reload
    };
})();
