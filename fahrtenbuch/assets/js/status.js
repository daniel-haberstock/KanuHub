/**
 * Kanuhub Fahrtenbuch Beta — status.js
 * Task 06: Status-Panel — Aktive Fahrten, Reservierungen, Schäden
 */
(function () {
    'use strict';

    // ── Hilfsfunktionen ───────────────────────────────────────────

    function escHtml(s) {
        return String(s || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    function setCount(id, n) {
        const el = document.getElementById(id);
        if (el) { el.textContent = n; el.style.display = n > 0 ? '' : 'none'; }
    }

    function isMyTrip(trip) {
        if (!KH.loggedIn || !KH.memberName) return false;
        const first = KH.memberName.split(' ')[0];
        return trip.crew_names && trip.crew_names.includes(first);
    }

    function timeSince(dateStr, timeStr) {
        if (!dateStr || !timeStr) return '';
        const start = new Date(dateStr + 'T' + timeStr);
        const mins  = Math.round((Date.now() - start) / 60000);
        if (mins < 60)  return mins + ' min';
        const h = Math.floor(mins / 60), m = mins % 60;
        return h + 'h ' + (m > 0 ? m + 'min' : '');
    }

    // ── Aktive Fahrten ────────────────────────────────────────────

    function renderActiveTrips(trips) {
        const el = document.getElementById('activeTrips');
        if (!el) return;
        setCount('countOnWater', trips.length);

        if (!trips.length) {
            el.innerHTML = '<div class="kh-sp-empty">Niemand auf dem Wasser</div>';
            return;
        }

        el.innerHTML = renderActiveTripsGrouped(trips);

        el.querySelectorAll('.kh-sp-item--clickable').forEach(item => {
            item.addEventListener('click', () =>
                document.dispatchEvent(new CustomEvent('kh:end-trip', {
                    detail: {
                        tripId:      parseInt(item.dataset.tripId, 10),
                        isTrailer:   item.dataset.isTrailer === '1',
                        sourceTable: item.dataset.sourceTable || 'trips',
                        eventType:   item.dataset.eventType || '',
                    }
                })));
        });
    }

    // ── Gruppierte Render-Logik (analog classic#boats.js) ─────────
    // Trips die zu einer Tour / Tagesgruppe gehoeren, werden visuell in
    // einem 1px-Rahmen-Container gestapelt. Solo-Trips bleiben einzeln.
    function renderActiveTripsGrouped(trips) {
        const typeColors = { 'Wanderfahrt': '#198754', 'Regatta': '#fd7e14', 'Trainingslager': '#0dcaf0', 'Anderes': '#6c757d' };
        const typeIcons  = { 'Wanderfahrt': 'bi-map', 'Regatta': 'bi-flag', 'Trainingslager': 'bi-cone-striped', 'Anderes': 'bi-geo-alt' };
        const groupsOrder = [];
        const groups = {};
        const solo = [];
        let counter = 0;

        trips.forEach(t => {
            let key, kind;
            if (t.session_group_id) { key = 'sg:' + t.session_group_id; kind = 'session'; }
            else if (t.trip_group_id) { key = 'tg:' + t.trip_group_id; kind = 'trip'; }
            else { solo.push(t); return; }
            if (!groups[key]) { groupsOrder.push(key); groups[key] = { kind, trips: [] }; }
            groups[key].trips.push(t);
        });

        // Titel-Logik
        groupsOrder.forEach(key => {
            const g = groups[key];
            const ref = g.trips[0];
            if (g.kind === 'session') {
                g.title = ref.session_group_name || 'Tour';
                g.icon  = typeIcons[ref.session_event_type] || 'bi-geo-alt';
                g.color = typeColors[ref.session_event_type] || '#6c757d';
                g.subtitle = ref.session_event_type === 'Regatta' ? 'Rennveranstaltung' : (ref.session_event_type || '');
            } else {
                const st = (ref.trip_group_source_type || '').toLowerCase();
                if (st === 'termin' || st === 'local_event') {
                    g.title = ref.trip_group_name || 'Termin';
                } else {
                    const allSameRoute = ref.route_label && g.trips.every(t => t.route_label === ref.route_label);
                    if (allSameRoute)              g.title = ref.route_label;
                    else if (ref.trip_group_name)  g.title = ref.trip_group_name;
                    else                            g.title = 'Gruppe ' + (++counter);
                }
                g.icon  = 'bi-people-fill';
                g.color = '#0d6efd';
                g.subtitle = '';
            }
        });

        function renderTripItem(t) {
            const mine    = isMyTrip(t);
            const dur     = timeSince(t.start_date, t.start_time_raw || t.start_time);
            const overdue = t.is_overdue ? ' kh-sp-item--overdue' : '';
            return `
            <div class="kh-sp-item kh-sp-item--clickable${overdue}"
                 data-trip-id="${t.id}"
                 data-is-trailer="${t.is_trailer ? '1' : '0'}"
                 data-source-table="${t.source_table || 'trips'}"
                 data-event-type="${t.session_event_type || ''}">
                <div class="kh-sp-item__header">
                    <span class="kh-sp-item__name">${t.crew_names || '—'}</span>
                    ${t.is_overdue ? '<span class="kh-sp-badge kh-sp-badge--red">Überfällig</span>' : ''}
                    ${mine ? '<span class="kh-sp-badge kh-sp-badge--mine">Meine Fahrt</span>' : ''}
                </div>
                <div class="kh-sp-item__meta">
                    <span>${t.boat_name || ''}${t.boat_type ? ' · ' + t.boat_type : ''}</span>
                    ${dur ? `<span class="kh-sp-dur">${dur}</span>` : ''}
                </div>
                <div class="kh-sp-item__meta">Seit ${t.start_time || ''}</div>
                <div class="kh-sp-item__end-hint"><i class="bi bi-flag-fill"></i> Tippen zum Beenden</div>
            </div>`;
        }

        let html = '';
        groupsOrder.forEach(key => {
            const g = groups[key];
            html += `<div class="kh-sp-trip-group" style="border:1px solid ${g.color};border-radius:8px;padding:6px;margin-bottom:8px">`;
            html += `<div style="font-weight:600;font-size:.85em;color:${g.color};margin:0 4px 4px;display:flex;align-items:center;gap:6px">`;
            html += `<i class="bi ${g.icon}"></i> ${g.title}`;
            if (g.subtitle) html += ` <span style="font-weight:400;color:var(--muted)">· ${g.subtitle}</span>`;
            html += ` <span style="margin-left:auto;background:rgba(0,0,0,.08);color:#333;border-radius:9px;padding:1px 7px;font-size:.7rem;font-weight:500">${g.trips.length}</span>`;
            html += `</div>`;
            g.trips.forEach(t => { html += renderTripItem(t); });
            html += `</div>`;
        });
        solo.forEach(t => { html += renderTripItem(t); });
        return html;
    }

    async function loadActiveTrips() {
        try {
            const data = await KH.api('/trips/active.php');
            renderActiveTrips(Array.isArray(data) ? data : (data.trips || []));
        } catch (e) {
            const el = document.getElementById('activeTrips');
            if (el) el.innerHTML = '<div class="kh-sp-empty">Fehler beim Laden</div>';
        }
    }

    // ── Reservierungen ────────────────────────────────────────────

    function fmtReservTime(start, end) {
        // "28.04.2026 14:30" → "28.04. 14:30 – 15:30"
        const [datePart, startTime] = (start || '').split(' ');
        const endTime = (end || '').split(' ')[1] || '';
        const shortDate = datePart ? datePart.slice(0, 6) : '';
        return shortDate + ' ' + (startTime || '') + ' – ' + (endTime || '');
    }

    function renderReservations(reservations) {
        const el = document.getElementById('activeReservations');
        if (!el) return;
        setCount('countReserved', reservations.length);

        if (!reservations.length) {
            el.innerHTML = '<div class="kh-sp-empty">Keine Reservierungen</div>';
            return;
        }

        el.innerHTML = reservations.map(r => {
            const member = escHtml(r.member_display || r.member_name || '—');
            const time   = escHtml(fmtReservTime(r.start_datetime, r.end_datetime));
            return `
            <div class="kh-sp-item kh-sp-item--clickable"
                 data-res-id="${r.id}"
                 data-boat-id="${r.boat_id}"
                 data-boat-name="${escHtml(r.boat_name)}"
                 data-member-id="${r.member_id || ''}"
                 data-member-name="${escHtml(r.member_name || '')}"
                 data-member-display="${member}"
                 data-seats="${r.seats || 1}">
                <div class="kh-sp-item__header">
                    <span class="kh-sp-item__name">${escHtml(r.boat_name)}</span>
                </div>
                <div class="kh-sp-item__meta"><i class="bi bi-person"></i> ${member}</div>
                <div class="kh-sp-item__meta"><i class="bi bi-clock"></i> ${time}</div>
                ${r.reason ? `<div class="kh-sp-item__note">${escHtml(r.reason)}</div>` : ''}
                <div class="kh-sp-item__end-hint"><i class="bi bi-hand-index-thumb"></i> Tippen für Optionen</div>
            </div>`;
        }).join('');

        el.querySelectorAll('.kh-sp-item--clickable').forEach(item => {
            item.addEventListener('click', () => openReservationActions({
                id:            parseInt(item.dataset.resId, 10),
                boat_id:       parseInt(item.dataset.boatId, 10),
                boat_name:     item.dataset.boatName,
                member_id:     item.dataset.memberId ? parseInt(item.dataset.memberId, 10) : null,
                member_name:   item.dataset.memberName,
                member_display: item.dataset.memberDisplay,
                seats:         parseInt(item.dataset.seats, 10) || 1,
            }));
        });
    }

    function openReservationActions(r) {
        const titleEl = document.getElementById('resActionTitle');
        const bodyEl  = document.getElementById('resActionBody');
        if (!titleEl || !bodyEl) return;

        const member = escHtml(r.member_display || r.member_name || '—');
        titleEl.textContent = r.boat_name;
        bodyEl.innerHTML = `
            <div class="kh-res-action-meta">
                <span><i class="bi bi-person"></i> ${member}</span>
            </div>
            <div class="d-grid gap-2 mt-3">
                <button class="kh-btn kh-btn--green kh-btn--lg" id="resActionStart">
                    <i class="bi bi-play-circle-fill"></i> Fahrt beginnen
                </button>
                <button class="kh-btn kh-btn--ghost kh-res-action-danger" id="resActionCancel">
                    <i class="bi bi-x-circle"></i> Reservierung abbrechen
                </button>
            </div>`;

        KH.openModal('reservationActionModal');

        document.getElementById('resActionCancel').addEventListener('click', async () => {
            if (!confirm('Reservierung für ' + r.boat_name + ' wirklich abbrechen?')) return;
            try {
                const form = new FormData();
                form.append('reservation_id', r.id);
                const res  = await fetch(KH.apiBase + '/reservations/cancel.php', { method: 'POST', body: form });
                const data = await res.json();
                if (!data.success) throw new Error(data.message || 'Fehler');
                KH.closeModal('reservationActionModal');
                KH.toast('Reservierung abgebrochen', 'success');
                loadReservations();
            } catch (e) { KH.toast(e.message, 'error'); }
        }, { once: true });

        document.getElementById('resActionStart').addEventListener('click', () => {
            KH.closeModal('reservationActionModal');
            document.dispatchEvent(new CustomEvent('kh:start-trip', { detail: {
                boatId:      r.boat_id,
                reservation: {
                    reservationId:  r.id,
                    memberId:       r.member_id,
                    memberName:     r.member_name,
                    memberDisplay:  r.member_display || r.member_name,
                    seats:          r.seats,
                },
            }}));
        }, { once: true });
    }

    async function loadReservations() {
        try {
            const data = await KH.api('/boats/reserved.php');
            renderReservations(Array.isArray(data) ? data : (data.reservations || []));
        } catch (e) {
            const el = document.getElementById('activeReservations');
            if (el) el.innerHTML = '<div class="kh-sp-empty">Fehler beim Laden</div>';
        }
    }

    // ── Schäden / Wartung ─────────────────────────────────────────

    function renderDamages(damages) {
        const el = document.getElementById('damagedBoats');
        if (!el) return;
        setCount('countDamaged', damages.length);

        if (!damages.length) {
            el.innerHTML = '<div class="kh-sp-empty">Keine Schäden gemeldet</div>';
            return;
        }

        el.innerHTML = damages.map(d => `
            <div class="kh-sp-item kh-sp-item--damage">
                <div class="kh-sp-item__name">${d.boat_name}</div>
                <div class="kh-sp-item__meta">${d.damage_description || d.damage_type || '—'}</div>
                <div class="kh-sp-item__meta kh-sp-item__time">
                    <i class="bi bi-calendar3"></i> ${d.created_at ? d.created_at.slice(0, 10).split('-').reverse().join('.') : ''}
                </div>
            </div>`).join('');
    }

    async function loadDamages() {
        try {
            const data = await KH.api('/boats/damaged.php');
            renderDamages(Array.isArray(data) ? data : (data.damages || []));
        } catch (e) {
            const el = document.getElementById('damagedBoats');
            if (el) el.innerHTML = '<div class="kh-sp-empty">Fehler beim Laden</div>';
        }
    }

    // ── Init ──────────────────────────────────────────────────────

    function loadAll() {
        loadActiveTrips();
        loadReservations();
        loadDamages();
    }

    document.addEventListener('DOMContentLoaded', () => {
        loadAll();

        const btnRes = document.getElementById('btnReserveFromPanel');
        if (btnRes) btnRes.addEventListener('click', () =>
            document.dispatchEvent(new CustomEvent('kh:open-reserve')));
    });

    document.addEventListener('kh:poll',        loadAll);
    document.addEventListener('kh:trip-ended',  loadAll);
    document.addEventListener('kh:trip-started',loadAll);

})();
