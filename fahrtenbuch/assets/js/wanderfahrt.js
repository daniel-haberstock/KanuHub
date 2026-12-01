/**
 * Wanderfahrt-UI fuer das Mitglied-Profil (statistik/index.php)
 *
 * - Laedt aktive Tour des eingeloggten Mitglieds beim Page-Load
 * - Zeigt eine Dashboard-Card mit Tour-Info + Quick-Actions
 * - Oeffnet das Wanderfahrt-Status-Modal mit Etappen-Liste
 * - Verarbeitet "Etappe abschliessen" und "Tour beenden"
 *
 * Voraussetzungen:
 *   window.WF_MEMBER_ID    — int, Mitglieds-ID des eingeloggten Users
 *   window.APP_BASE_PATH   — string, Basis-Pfad fuer API-Calls
 *
 * Verbundene Elemente:
 *   #activeWanderfahrtCard  — Dashboard-Card-Container (initial hidden)
 *   #wanderfahrtModal       — Status-Modal mit Etappen
 *   #wanderfahrtLegModal    — Etappe/Tour abschliessen Sub-Modal
 */
(function() {
    'use strict';

    var base   = window.APP_BASE_PATH || '';
    var member = window.WF_MEMBER_ID || 0;
    var _activeTour = null;

    if (!member) return;

    // ── Helpers ──────────────────────────────────────────────────────

    function fmtDate(iso) {
        if (!iso) return '';
        var p = iso.substring(0, 10).split('-');
        return p.length === 3 ? p[2] + '.' + p[1] + '.' + p[0] : iso;
    }

    function fmtTime(t) {
        if (!t) return '';
        return t.substring(0, 5);
    }

    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    // ── Aktive Tour laden ───────────────────────────────────────────

    function loadActiveTour() {
        fetch(base + '/api/session-groups/active-for-member.php?member_id=' + member)
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.success && d.tour) {
                    _activeTour = d.tour;
                    renderCard(d.tour);
                } else {
                    var card = document.getElementById('activeWanderfahrtCard');
                    if (card) card.style.display = 'none';
                }
            })
            .catch(function(e) {
                console.warn('[wanderfahrt] load active tour failed:', e);
            });
    }

    function renderCard(tour) {
        var card = document.getElementById('activeWanderfahrtCard');
        if (!card) return;

        var typeIcons = {
            'Wanderfahrt': 'bi-map',
            'Regatta': 'bi-flag',
            'Trainingslager': 'bi-cone-striped',
            'Anderes': 'bi-geo-alt'
        };
        var icon = typeIcons[tour.event_type] || 'bi-geo-alt';
        var legCount = tour.leg_count || 0;
        var openLeg = (tour.legs || []).filter(function(l) { return !parseInt(l.is_completed, 10); }).length;
        var totalKm = tour.total_km || 0;

        card.innerHTML =
            '<div class="alert alert-primary border-start border-4 border-primary d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">'
            + '<div>'
            + '<i class="bi ' + icon + ' fs-4 me-2"></i>'
            + '<strong>Aktive ' + esc(tour.event_type) + ': ' + esc(tour.name) + '</strong>'
            + '<div class="small text-muted mt-1">'
            + 'Tag ' + (legCount) + (openLeg ? ' (offen)' : '')
            + ' &middot; bisher ' + totalKm + ' km'
            + (tour.location ? ' &middot; ' + esc(tour.location) : '')
            + '</div>'
            + '</div>'
            + '<div>'
            + '<button class="btn btn-primary btn-sm" id="wfOpenStatusBtn">'
            + '<i class="bi bi-pencil-square"></i> Verwalten'
            + '</button>'
            + '</div>'
            + '</div>';
        card.style.display = '';

        var btn = document.getElementById('wfOpenStatusBtn');
        if (btn) btn.addEventListener('click', openStatusModal);
    }

    // ── Status-Modal: Etappen-Liste ─────────────────────────────────

    function openStatusModal() {
        if (!_activeTour) return;

        var modal = new bootstrap.Modal(document.getElementById('wanderfahrtModal'));
        modal.show();
        renderModalBody(_activeTour);
    }

    function renderModalBody(tour) {
        var body = document.getElementById('wanderfahrtModalBody');
        if (!body) return;

        var rows = '';
        (tour.legs || []).forEach(function(leg, idx) {
            var done = parseInt(leg.is_completed, 10) === 1;
            var dist = leg.distance ? (leg.distance + ' km') : (done ? '0 km' : '<em class="text-muted">offen</em>');
            var dateRange = fmtDate(leg.start_date) + ' ' + fmtTime(leg.start_time);
            if (leg.end_date) dateRange += ' – ' + fmtDate(leg.end_date) + ' ' + fmtTime(leg.end_time);
            rows +=
                '<tr class="' + (done ? '' : 'table-warning') + '">'
                + '<td>' + (idx + 1) + '</td>'
                + '<td>' + dateRange + '</td>'
                + '<td>' + esc(leg.route_custom || leg.boat_name_from_dict || leg.boat_name || '–') + '</td>'
                + '<td class="text-end">' + dist + '</td>'
                + '<td class="text-center">' + (done ? '<i class="bi bi-check-circle-fill text-success"></i>' : '<i class="bi bi-hourglass-split text-warning"></i>') + '</td>'
                + '</tr>';
        });

        body.innerHTML =
            '<div class="mb-3">'
            + '<h6 class="mb-1">' + esc(tour.name) + '</h6>'
            + '<div class="small text-muted">'
            + (tour.location ? esc(tour.location) + ' &middot; ' : '')
            + 'Gesamt: <strong>' + (tour.total_km || 0) + ' km</strong> ueber ' + (tour.leg_count || 0) + ' Etappe(n)'
            + '</div>'
            + '</div>'
            + '<div class="table-responsive">'
            + '<table class="table table-sm align-middle">'
            + '<thead><tr><th>#</th><th>Datum</th><th>Strecke / Boot</th><th class="text-end">km</th><th class="text-center">Status</th></tr></thead>'
            + '<tbody>' + (rows || '<tr><td colspan="5" class="text-center text-muted">Keine Etappen</td></tr>') + '</tbody>'
            + '</table>'
            + '</div>';

        // Footer-Buttons setzen
        var footer = document.getElementById('wanderfahrtModalFooter');
        footer.innerHTML =
            '<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Schliessen</button>'
            + '<button type="button" class="btn btn-outline-primary" id="wfBtnLegAdd"><i class="bi bi-arrow-right-circle"></i> Etappe abschliessen</button>'
            + '<button type="button" class="btn btn-success" id="wfBtnFinishTour"><i class="bi bi-flag-fill"></i> Tour beenden</button>';

        document.getElementById('wfBtnLegAdd').addEventListener('click', function() {
            openLegModal(false);
        });
        document.getElementById('wfBtnFinishTour').addEventListener('click', function() {
            openLegModal(true);
        });
    }

    // ── Etappe abschliessen / Tour beenden ───────────────────────────

    function openLegModal(finishTour) {
        if (!_activeTour) return;
        document.getElementById('wfLeg_groupId').value = _activeTour.id;
        document.getElementById('wfLeg_finishTour').value = finishTour ? '1' : '0';
        document.getElementById('wfLeg_distance').value = '';
        document.getElementById('wfLeg_route').value = '';
        document.getElementById('wfLegResult').innerHTML = '';

        var now = new Date();
        document.getElementById('wfLeg_end_date').value =
            now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
        document.getElementById('wfLeg_end_time').value =
            String(now.getHours()).padStart(2, '0') + ':' + String(now.getMinutes()).padStart(2, '0');

        // Modal-Titel + Button-Label anpassen
        var modalEl = document.getElementById('wanderfahrtLegModal');
        modalEl.querySelector('.modal-title').innerHTML = finishTour
            ? '<i class="bi bi-flag-fill"></i> Tour beenden'
            : '<i class="bi bi-flag"></i> Etappe abschliessen';
        document.getElementById('wfLegSubmitBtn').innerHTML = finishTour
            ? '<i class="bi bi-check-circle"></i> Tour beenden'
            : '<i class="bi bi-arrow-right-circle"></i> Etappe abschliessen';

        // Status-Modal schliessen, Sub-Modal oeffnen
        var statusInstance = bootstrap.Modal.getInstance(document.getElementById('wanderfahrtModal'));
        if (statusInstance) statusInstance.hide();

        var modal = new bootstrap.Modal(modalEl);
        modal.show();
    }

    function submitLeg() {
        var form = document.getElementById('wfLegForm');
        if (!form.checkValidity()) { form.reportValidity(); return; }

        var groupId = document.getElementById('wfLeg_groupId').value;
        var finishTour = document.getElementById('wfLeg_finishTour').value === '1';
        var endpoint = finishTour ? '/api/session-groups/finish.php' : '/api/session-groups/leg-add.php';

        var btn = document.getElementById('wfLegSubmitBtn');
        btn.disabled = true;

        var fd = new FormData(form);
        fd.append('session_group_id', groupId);

        fetch(base + endpoint, { method: 'POST', body: fd })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                btn.disabled = false;
                var resultEl = document.getElementById('wfLegResult');
                if (!d.success) {
                    resultEl.innerHTML = '<div class="alert alert-danger mt-3">' + esc(d.message || 'Fehler') + '</div>';
                    return;
                }
                var msg = finishTour
                    ? '<div class="alert alert-success mt-3"><strong>Tour abgeschlossen!</strong><br>Gesamt: ' + (d.total_km || 0) + ' km in ' + (d.leg_count || 0) + ' Etappen.'
                        + (d.new_badges_count ? '<div class="mt-2"><strong>Neue Errungenschaft:</strong> ' + (d.new_badges_html || '') + '</div>' : '')
                        + '</div>'
                    : '<div class="alert alert-success mt-3">Etappe abgeschlossen, naechste Etappe ist offen.</div>';
                resultEl.innerHTML = msg;
                setTimeout(function() {
                    bootstrap.Modal.getInstance(document.getElementById('wanderfahrtLegModal')).hide();
                    setTimeout(function() { window.location.reload(); }, 400);
                }, 1500);
            })
            .catch(function(e) {
                btn.disabled = false;
                document.getElementById('wfLegResult').innerHTML =
                    '<div class="alert alert-danger mt-3">Verbindungsfehler: ' + esc(e.message) + '</div>';
            });
    }

    // ── Init ─────────────────────────────────────────────────────────

    document.addEventListener('DOMContentLoaded', function() {
        var subBtn = document.getElementById('wfLegSubmitBtn');
        if (subBtn) subBtn.addEventListener('click', submitLeg);
        loadActiveTour();
    });
})();
