/**
 * Kanuhub Fahrtenbuch Beta — boats.js
 * Task 04: Bootsliste laden, filtern, rendern
 */
(function () {
    'use strict';

    let _boats = [];
    let _filter = { ownership: 'all', seats: 'all' };
    let _search = '';
    let _selectedBoatId = null;

    // ── Name + Eigentümer aus "Name (Eigentümer)" parsen ─────────

    function parseName(raw) {
        const m = (raw || '').match(/^(.+?)\s*\((.+)\)\s*$/);
        return m ? { display: m[1].trim(), owner: m[2].trim() } : { display: raw, owner: null };
    }

    // ── Boot-Typ Icon ─────────────────────────────────────────────

    function boatTypeIcon(typeFull) {
        const t = (typeFull || '').toLowerCase();
        if (t.includes('canadier') || t.includes('wildwasser-can')) return '/assets/images/boot_canadier.png';
        if (t.includes('sup'))                                        return '/assets/images/boot_sup.png';
        return '/assets/images/boot_kajak.png';
    }

    // ── Sitze-Normierung ──────────────────────────────────────────

    function seatsKey(seats) {
        const n = parseInt(seats, 10) || 1;
        return n >= 5 ? '5+' : String(n);
    }

    // ── Filter anwenden ───────────────────────────────────────────

    function applyFilters(boats) {
        const q = _search.toLowerCase();
        return boats.filter(b => {
            // Anhänger immer herausfiltern (eigener Bereich)
            if ((b.type_full || '').toLowerCase() === 'anhänger') return false;
            // Nicht verfügbare nicht anzeigen
            if (b.status !== 'available') return false;
            // Ownership
            if (_filter.ownership === 'club'    && !b.is_club_boat)  return false;
            if (_filter.ownership === 'private' &&  b.is_club_boat)  return false;
            // Sitze
            if (_filter.seats !== 'all' && seatsKey(b.seats) !== _filter.seats) return false;
            // Suche
            if (q && !b.name.toLowerCase().includes(q) &&
                     !(b.type_full || '').toLowerCase().includes(q)) return false;
            return true;
        });
    }

    // ── Boot-Zeile rendern ────────────────────────────────────────

    function renderBoats(boats) {
        const list = document.getElementById('boatList');
        if (!list) return;

        const visible = applyFilters(boats);

        // Verfügbar-Zähler
        const allAvail = boats.filter(b =>
            b.status === 'available' &&
            (b.type_full || '').toLowerCase() !== 'anhänger'
        ).length;
        const badge = document.getElementById('boatAvailCount');
        if (badge) { badge.textContent = allAvail + ' verfügbar'; badge.style.display = ''; }

        if (!visible.length) {
            list.innerHTML = '<div class="kh-empty">Keine Boote gefunden</div>';
            return;
        }

        list.innerHTML = visible.map(b => {
            const selected        = b.id === _selectedBoatId;
            const icon            = b.boat_icon_url || boatTypeIcon(b.type_full);
            const { display, owner } = parseName(b.name);
            const ownerLine  = owner
                ? `<div class="kh-boat-row__owner">${owner}</div>` : '';
            const typeLine   = `<div class="kh-boat-row__type">${b.type_full || b.type}</div>`;
            return `
            <div class="kh-boat-row${selected ? ' selected' : ''}" data-boat-id="${b.id}">
                <div class="kh-boat-row__info">
                    <div class="kh-boat-row__name">${display}</div>
                    ${ownerLine}
                    ${typeLine}
                </div>
                <img class="kh-boat-row__typeicon" src="${icon}" alt="${b.type}">
            </div>`;
        }).join('');

        // Anhänger-Bereich
        const trailers = boats.filter(b =>
            (b.type_full || '').toLowerCase() === 'anhänger' && b.status === 'available'
        );
        if (trailers.length) {
            list.innerHTML += `
            <div class="kh-boat-section-divider">Anhänger</div>` +
            trailers.map(b => `
            <div class="kh-boat-row" data-boat-id="${b.id}">
                <div class="kh-boat-row__info">
                    <div class="kh-boat-row__name">${b.name}</div>
                    <div class="kh-boat-row__meta">Anhänger</div>
                </div>
            </div>`).join('');
        }

        // Events
        list.querySelectorAll('.kh-boat-row').forEach(row => {
            const id = parseInt(row.dataset.boatId, 10);
            row.addEventListener('click', e => {
                if (e.target.closest('.kh-start-btn')) return;
                document.dispatchEvent(new CustomEvent('kh:open-boat-detail', { detail: { boatId: id } }));
            });
        });
    }

    // ── Filter rendern ────────────────────────────────────────────

    function renderFilters(boats) {
        const container = document.getElementById('boatFilters');
        if (!container) return;

        // Verfügbare Sitze ermitteln (nur available, kein Anhänger)
        const availSeats = new Set(
            boats
                .filter(b => b.status === 'available' && (b.type_full||'').toLowerCase() !== 'anhänger')
                .map(b => seatsKey(b.seats))
        );
        const seatOpts = ['all','1','2','3','4','5+'].filter(s => s === 'all' || availSeats.has(s));

        container.innerHTML = `
            <div class="kh-filter-ownership">
                ${[['all','Alle'],['club','Verein'],['private','Privat']].map(([val,lbl]) => `
                    <button class="kh-ownership-btn${_filter.ownership === val ? ' active' : ''}"
                            data-filter-ownership="${val}">${lbl}</button>
                `).join('')}
            </div>
            <div class="kh-filter-divider"></div>
            <div class="kh-filter-label">Sitzplätze</div>
            <div class="kh-filter-seats">
                ${seatOpts.map(s => `
                    <button class="kh-filter-pill${_filter.seats === s ? ' active' : ''}"
                            data-filter-seats="${s}">${s === 'all' ? 'Alle' : s}</button>
                `).join('')}
            </div>`;

        container.addEventListener('click', e => {
            const btn = e.target.closest('[data-filter-ownership],[data-filter-seats]');
            if (!btn) return;
            if (btn.dataset.filterOwnership !== undefined) _filter.ownership = btn.dataset.filterOwnership;
            if (btn.dataset.filterSeats     !== undefined) _filter.seats     = btn.dataset.filterSeats;
            renderFilters(_boats);
            renderBoats(_boats);
        });
    }

    // ── Load ──────────────────────────────────────────────────────

    async function loadBoats() {
        try {
            const data = await KH.api('/boats/all.php');
            _boats = Array.isArray(data) ? data : (data.boats || []);
            window._khBoats = _boats;
            renderFilters(_boats);
            renderBoats(_boats);
            // Dashboard-KPIs (Auf dem Wasser / Verfügbar) informieren
            document.dispatchEvent(new CustomEvent('kh:boats-loaded', {
                detail: { available: _boats.filter(b => b.status === 'available').length },
            }));
        } catch (e) {
            const list = document.getElementById('boatList');
            if (list) list.innerHTML = '<div class="kh-error"><i class="bi bi-exclamation-triangle"></i> Bootsliste konnte nicht geladen werden.</div>';
        }
    }

    // ── Init + Events ─────────────────────────────────────────────

    // Kiosk-Auto-Reset: Suche nach 60 s Inaktivität leeren, damit wieder die
    // ganze Bootsliste sichtbar ist (sonst "bleibt sie stehen" bei einer Eingabe).
    const SEARCH_IDLE_MS = 60000;
    let _searchIdleTimer = null;
    function clearSearch(si) {
        clearTimeout(_searchIdleTimer);
        _searchIdleTimer = null;
        if (_search === '' && (!si || si.value === '')) return;
        _search = '';
        if (si) si.value = '';
        renderBoats(_boats);
    }
    function armSearchIdle(si) {
        clearTimeout(_searchIdleTimer);
        if (_search === '') return; // leere Suche → kein Reset nötig
        _searchIdleTimer = setTimeout(() => clearSearch(si), SEARCH_IDLE_MS);
    }

    document.addEventListener('DOMContentLoaded', () => {
        loadBoats();
        const si = document.getElementById('boatSearch');
        if (si) si.addEventListener('input', e => {
            _search = e.target.value.trim();
            renderBoats(_boats);
            armSearchIdle(si); // Timer bei jeder Eingabe neu starten
        });
    });

    document.addEventListener('kh:poll',          loadBoats);
    document.addEventListener('kh:refresh-boats', loadBoats);
    document.addEventListener('kh:select-boat',   e => { _selectedBoatId = e.detail?.boatId ?? null; renderBoats(_boats); });
    document.addEventListener('kh:deselect-boat', () => { _selectedBoatId = null; renderBoats(_boats); });

})();
