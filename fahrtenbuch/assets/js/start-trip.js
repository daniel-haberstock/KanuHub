/**
 * Kanuhub Fahrtenbuch Beta — start-trip.js
 * 4-Schritt-Wizard: Boot → Mannschaft → Strecke → Bestätigen
 * Design: Kanuhub Fahrtenbuch v2.html — Logik: Original fahrtenbuch_bootshaus
 */
(function () {
    'use strict';

    const STEPS = ['Boot', 'Mannschaft', 'Strecke', 'Bestätigen'];

    let _step        = 1;
    let _boatId      = null;
    let _boatName    = null;
    let _boatSeats   = 1;
    let _boatType    = null;   // Bootstyp, für Anhänger-Sonderbehandlung
    let _foreign     = null;   // Fremdboot (nicht im Bootsbestand): { type, seats } — _boatId bleibt null
    const FOREIGN_TYPES = ['Kajak', 'Seekajak', 'Canadier', 'SUP', 'Sonstiges'];
    let _ownerFilter  = null;  // null | '__club' | '__private'
    let _typeFilter   = null;  // null | seat-count string
    let _boatNoteStart  = null;
    let _defaultCrew    = [];  // [{name, memberId}] — Standardbesatzung des Boots
    let _bSearch     = '';
    let _crew      = [];   // [{name, memberId}]
    let _routeId   = null;
    let _routeLabel= '';
    let _startDate = '';
    let _startTime = '';
    let _isBacklog = false;
    let _endDate   = '';
    let _endTime   = '';
    let _distance  = '';
    let _allMembers= [];
    let _allRoutes = [];
    // Event/Gruppenfahrt
    let _tripGroupId         = '';
    let _tripGroupSourceId   = '';
    let _tripGroupSourceType = '';
    let _tripGroupName       = '';
    // Fahrtart (Normal | Wanderfahrt | Regatta | Trainingslager | Schulung)
    let _sessionType      = 'Normal';
    let _eventName        = '';
    let _eventLocation    = '';
    let _plannedEndDate   = '';
    let _plannedDistance  = '';
    let _vereinsbootAck   = false;
    // Reservierung
    let _reservationId = null;

    // GPS-Tracker (aus V1/classic übernommen)
    let _trackerId    = null;   // gewählter Tracker
    let _trackerData  = null;   // { memberId, allowed, trackers[] } — Cache je Fahrer/in 1

    // ── DOM helpers ───────────────────────────────────────────────

    const body   = () => document.getElementById('startTripBody');
    const footer = () => document.getElementById('startTripFooter');

    // ── Anhänger-Sonderfall (Logik wie Original fahrtenbuch_bootshaus) ──
    function isTrailer() { return (_boatType || '').toLowerCase() === 'anhänger'; }
    function trailerWarnHtml() {
        return isTrailer()
            ? `<div class="kh-wiz-trailer-warn" style="margin-bottom:10px;padding:8px 12px;background:#fee2e2;color:#991b1b;border-left:4px solid #dc2626;border-radius:6px;font-size:.85rem">
                   <i class="bi bi-exclamation-triangle-fill"></i> <strong>WICHTIG:</strong> Für Schäden am Anhänger trägt der Ausleiher Verantwortung!
               </div>`
            : '';
    }

    // ── Step indicator ────────────────────────────────────────────

    function stepBar() {
        return `<div class="kh-wiz-bar">
            ${STEPS.map((label, i) => {
                const n = i + 1;
                const cls = n < _step ? 'done' : n === _step ? 'active' : '';
                return `<div class="kh-wiz-step ${cls}">
                    <span class="kh-wiz-dot">${n < _step ? '<i class="bi bi-check-lg"></i>' : n}</span>
                    <span class="kh-wiz-label">${label}</span>
                </div>${i < STEPS.length - 1 ? '<div class="kh-wiz-line"></div>' : ''}`;
            }).join('')}
        </div>`;
    }

    // ── Footer ─────────────────────────────────────────────────────

    function renderFooter(canNext, nextLabel) {
        const f = footer();
        if (!f) return;
        const backLabel = _step === 1 ? 'Abbrechen' : '← Zurück';
        f.innerHTML = `
            <button class="kh-btn kh-btn--ghost" id="stBtnBack">${backLabel}</button>
            <div class="kh-wiz-footer-right">
                ${_step === 1 ? `<span class="kh-wiz-hint" id="stBoatHint">${(_boatId || _foreign) ? escHtml(_boatName) + (_foreign ? ' (Fremdboot)' : '') + ' ausgewählt' : 'Wähle ein freies Boot'}</span>` : ''}
                <button class="kh-btn ${_step === 4 ? 'kh-btn--green' : 'kh-btn--primary'}" id="stBtnNext" ${canNext ? '' : 'disabled'}>
                    ${nextLabel || 'Weiter →'}
                </button>
            </div>`;
        document.getElementById('stBtnBack').addEventListener('click', () => {
            if (_step === 1) KH.closeModal('startTripModal');
            else { _step--; render(); }
        });
        document.getElementById('stBtnNext').addEventListener('click', handleNext);
    }

    // ── Render dispatcher ─────────────────────────────────────────

    function setDialogSize(xl) {
        const d = document.getElementById('startTripDialog');
        if (!d) return;
        d.classList.toggle('modal-xl', xl);
        d.classList.toggle('modal-lg', !xl);
    }

    function render() {
        switch (_step) {
            case 1: setDialogSize(true);  renderBoot();    break;
            case 2: setDialogSize(false); renderCrew();    break;
            case 3: setDialogSize(false); renderStrecke(); break;
            case 4: setDialogSize(false); renderConfirm(); break;
        }
    }

    function handleNext() {
        if (_step === 4) { submitTrip(); return; }
        _step++;
        render();
    }

    // ── Step 1: Boot ──────────────────────────────────────────────

    function renderBoot() {
        const b = body();
        if (!b) return;

        const allBoats = window._khBoats || [];
        const pool = _isBacklog
            ? allBoats.filter(b => (b.type_full || '').toLowerCase() !== 'anhänger')
            : allBoats.filter(b => b.status === 'available');

        // Owner quick-filter counts (over full pool)
        const clubCount    = pool.filter(b => b.is_club_boat).length;
        const privateCount = pool.filter(b => !b.is_club_boat).length;

        // Owner-Filter anwenden, dann Sitzplätze aus diesem Subset ableiten
        const ownerPool = pool.filter(b => {
            if (_ownerFilter === '__club')    return b.is_club_boat;
            if (_ownerFilter === '__private') return !b.is_club_boat;
            if (_ownerFilter === '__foreign') return false;
            return true;
        });

        const isForeignMode = _ownerFilter === '__foreign';

        const seatCounts = {};
        ownerPool.forEach(b => {
            const s = String(b.seats || 1);
            seatCounts[s] = (seatCounts[s] || 0) + 1;
        });
        const seatKeys = Object.keys(seatCounts).sort((a, b) => parseInt(a) - parseInt(b));

        // Wenn aktueller Filter nicht mehr im Subset → zurücksetzen
        if (_typeFilter && !seatCounts[_typeFilter]) _typeFilter = null;

        const filtered = ownerPool
            .filter(b => !_typeFilter || String(b.seats || 1) === _typeFilter)
            .filter(b => !_bSearch || parseName(b.name).display.toLowerCase().includes(_bSearch.toLowerCase()))
            .sort((a, b) => parseName(a.name).display.localeCompare(parseName(b.name).display, 'de'));

        const ownerBtn = (key, label, count) => `
            <button class="kh-wiz-type-btn${_ownerFilter === key ? ' active' : ''}" data-owner="${escHtml(key)}">
                <span>${escHtml(label)}</span>
                <span class="kh-wiz-type-count">${count}</span>
            </button>`;
        const seatBtn = (s, count) => `
            <button class="kh-wiz-type-btn${_typeFilter === s ? ' active' : ''}" data-type="${escHtml(s)}">
                <span>${s === '1' ? '1 Platz' : s + ' Plätze'}</span>
                <span class="kh-wiz-type-count">${count}</span>
            </button>`;

        b.innerHTML = stepBar() + `
            <div class="kh-wiz-boot">
                <div class="kh-wiz-type-list">
                    ${clubCount    > 0 ? ownerBtn('__club',    'Vereinsboot', clubCount)    : ''}
                    ${privateCount > 0 ? ownerBtn('__private', 'Privatboot',  privateCount) : ''}
                    <button class="kh-wiz-type-btn${_ownerFilter === '__foreign' ? ' active' : ''}" data-owner="__foreign">
                        <span><i class="bi bi-plus-circle"></i> Fremdboot</span>
                    </button>
                    ${!isForeignMode && seatKeys.length > 0 ? '<div class="kh-wiz-type-sep"></div>' : ''}
                    ${isForeignMode ? '' : seatKeys.map(s => seatBtn(s, seatCounts[s])).join('')}
                </div>
                <div class="kh-wiz-boat-panel">
                    ${isForeignMode ? foreignFormHtml() : `
                    <input class="kh-input kh-wiz-boat-search" id="stBoatSearch"
                           placeholder="${filtered.length} Boote – nach Name suchen…"
                           value="${escHtml(_bSearch)}" autocomplete="off">
                    <div class="kh-wiz-boat-list" id="stBoatList">
                        ${filtered.length
                            ? filtered.map(bt => boatRowHtml(bt)).join('')
                            : '<div class="kh-wiz-empty">Keine Boote verfügbar</div>'}
                    </div>`}
                </div>
            </div>`;

        if (isForeignMode) bindForeignForm(b);

        // Owner + type filter clicks
        b.querySelectorAll('.kh-wiz-type-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                if (btn.dataset.ftype) return;   // Bootstyp-Knöpfe im Fremdboot-Formular
                if (btn.dataset.owner) {
                    // Toggle owner filter
                    _ownerFilter = _ownerFilter === btn.dataset.owner ? null : btn.dataset.owner;
                    if (_ownerFilter !== '__foreign' && _foreign) { _foreign = null; _boatName = null; _boatSeats = 1; }
                } else {
                    // Toggle type filter
                    _typeFilter = _typeFilter === btn.dataset.type ? null : btn.dataset.type;
                }
                _bSearch = '';
                renderBoot();
            });
        });

        // Boat search
        const searchInput = b.querySelector('#stBoatSearch');
        if (searchInput) {
            searchInput.addEventListener('input', () => {
                _bSearch = searchInput.value;
                // Refresh grid only
                const grid = b.querySelector('#stBoatList');
                if (!grid) return;
                const pool2 = (_isBacklog ? allBoats.filter(x => (x.type_full||'').toLowerCase() !== 'anhänger') : allBoats.filter(x => x.status === 'available'))
                    .filter(x => {
                        if (_ownerFilter === '__club')    return x.is_club_boat;
                        if (_ownerFilter === '__private') return !x.is_club_boat;
                        return true;
                    })
                    .filter(x => !_typeFilter || String(x.seats || 1) === _typeFilter)
                    .filter(x => !_bSearch || parseName(x.name).display.toLowerCase().includes(_bSearch.toLowerCase()))
                    .sort((a, b) => parseName(a.name).display.localeCompare(parseName(b.name).display, 'de'));
                if (!pool2.length) { grid.innerHTML = '<div class="kh-wiz-empty">Keine Boote gefunden</div>'; return; }
                grid.innerHTML = pool2.map(bt => boatRowHtml(bt)).join('');
                bindBoatCards(b);
                renderFooter(!!_boatId);
            });
        }

        bindBoatCards(b);
        renderFooter(!!_boatId || !!(_foreign && _boatName));
    }

    // ── Fremdboot (nicht im Bootsbestand) ─────────────────────────
    // Wird mit boat_id = NULL gespeichert; ein Admin kann die Fahrt später einem
    // angelegten Boot zuordnen (admin/unmatched-boats.php).

    function foreignFormHtml() {
        const f = _foreign || { type: '', seats: 1 };
        const name = _foreign ? (_boatName || '') : '';
        return `
            <div class="kh-wiz-foreign" style="padding:4px 2px">
                <p style="font-size:.85rem;color:var(--muted);margin:0 0 10px">Geliehenes oder fremdes Boot, das nicht im Bootsbestand ist.</p>
                <label style="display:block;font-size:.78rem;color:var(--muted);margin-bottom:3px;font-weight:600">Bootsname *</label>
                <input class="kh-input" id="stForeignName" style="width:100%" value="${escHtml(name)}"
                       placeholder="z.B. Prijon Seayak (geliehen von Max)" autocomplete="off">
                <label style="display:block;font-size:.78rem;color:var(--muted);margin:12px 0 4px;font-weight:600">Bootstyp (optional)</label>
                <div style="display:flex;flex-wrap:wrap;gap:4px" id="stForeignTypes">
                    ${FOREIGN_TYPES.map(t => `<button type="button" class="kh-wiz-type-btn${f.type === t ? ' active' : ''}" data-ftype="${t}" style="width:auto">${t}</button>`).join('')}
                </div>
                <label style="display:block;font-size:.78rem;color:var(--muted);margin:12px 0 4px;font-weight:600">Sitzplätze</label>
                <div style="display:flex;align-items:center;gap:8px">
                    <button type="button" class="kh-btn kh-btn--ghost" data-fseat="-1" style="width:44px">−</button>
                    <strong id="stForeignSeats" style="min-width:24px;text-align:center">${f.seats}</strong>
                    <button type="button" class="kh-btn kh-btn--ghost" data-fseat="1" style="width:44px">+</button>
                    <span style="font-size:.78rem;color:var(--muted)">bestimmt die Anzahl der Crew-Plätze</span>
                </div>
            </div>`;
    }

    function bindForeignForm(b) {
        if (!_foreign) _foreign = { type: '', seats: 1 };
        // Bestandsboot-Auswahl verwerfen
        _boatId = null; _boatType = null; _boatNoteStart = null; _defaultCrew = [];
        const nameIn = b.querySelector('#stForeignName');
        const sync = () => {
            _boatName  = nameIn.value.trim() || null;
            _boatSeats = _foreign.seats;
            const hint = document.getElementById('stBoatHint');
            if (hint) hint.textContent = _boatName ? _boatName + ' (Fremdboot) ausgewählt' : 'Bootsname eingeben';
            const next = document.getElementById('stBtnNext');
            if (next) next.disabled = !(_boatName && _boatName.length > 1);
        };
        nameIn.addEventListener('input', sync);
        b.querySelectorAll('[data-ftype]').forEach(btn => btn.addEventListener('click', () => {
            _foreign.type = _foreign.type === btn.dataset.ftype ? '' : btn.dataset.ftype;
            b.querySelectorAll('[data-ftype]').forEach(x => x.classList.toggle('active', x.dataset.ftype === _foreign.type));
        }));
        b.querySelectorAll('[data-fseat]').forEach(btn => btn.addEventListener('click', () => {
            _foreign.seats = Math.max(1, Math.min(10, _foreign.seats + parseInt(btn.dataset.fseat, 10)));
            b.querySelector('#stForeignSeats').textContent = _foreign.seats;
            _crew = _crew.slice(0, _foreign.seats);
            sync();
        }));
        sync();
        setTimeout(() => nameIn.focus(), 50);
    }

    // ── Steckbrief im Panel ───────────────────────────────────────

    const STAB_LABEL = { 1:'Sehr kippelig', 2:'Kippelig', 3:'Mittel', 4:'Stabil', 5:'Sehr stabil' };
    const STAB_COLOR = { 1:'var(--red)', 2:'var(--red)', 3:'var(--amber)', 4:'var(--green)', 5:'var(--green)' };

    function wizStabBar(val) {
        const v = Math.min(5, Math.max(1, parseInt(val, 10) || 3));
        return `<div class="kh-stab-bar">
            ${[1,2,3,4,5].map(i =>
                `<div class="kh-stab-seg${i <= v ? ' kh-stab-seg--on' : ''}"
                      style="${i <= v ? 'background:' + STAB_COLOR[v] : ''}"></div>`
            ).join('')}
            <span class="kh-stab-label">${STAB_LABEL[v]}</span>
        </div>`;
    }

    function wizSpecGrid(specs) {
        const vis = specs.filter(s => s.value !== null && s.value !== undefined && s.value !== '');
        if (!vis.length) return '';
        return `<div class="kh-spec-grid">${vis.map(s => `
            <div class="kh-spec-item">
                <div class="kh-spec-label">${s.label}</div>
                <div class="kh-spec-value">${escHtml(String(s.value))}</div>
            </div>`).join('')}</div>`;
    }

    function renderPanelDetail(panel, boat) {
        const d = boat.boat_details || {};
        const { display, owner } = parseName(boat.name);
        const icon = boat.boat_icon_url || boatTypeIcon(boat.type_full);

        const HTML_KEYS = ['sitzkomfort', 'eigenheiten', 'schwaechen'];
        function empty(v) { return !v || String(v).replace(/<[^>]*>/g, '').trim() === ''; }
        function fv(k) {
            const v = k === '_seats' ? boat.seats : d[k];
            return HTML_KEYS.includes(k) ? String(v || '') : escHtml(String(v || ''));
        }
        function hasVal(k) { return !empty(k === '_seats' ? boat.seats : d[k]); }

        // Paare: je 2 Felder in einer Zeile (3-Spalten-Grid)
        const ROWS = [
            ['_seats',              'Sitzplätze',       'modell',              'Modell'           ],
            ['laenge',              'Länge',             'breite',              'Breite'           ],
            ['gewicht',             'Gewicht',           'material',            'Material'         ],
            ['steuerung',           'Steuerung',         'stauraum',            'Stauraum'         ],
            ['empfohlenes_gewicht', 'Empf. Gewicht',     'koerpergroesse',      'Körpergröße'     ],
            ['erfahrungslevel',     'Erfahrungslevel',   'stabilitaet',         'Stabilität'      ],
            ['geschwindigkeit',     'Geschwindigkeit',   'wendigkeit',          'Wendigkeit'       ],
            ['wind_wellen',         'Wind/Wellen',       'paddler_gewicht',     'Paddler-Gewicht'  ],
            ['sitzkomfort',         'Sitzkomfort'],
            ['eigenheiten',         'Eigenheiten'],
            ['schwaechen',          'Schwächen'],
            ['hinweis',             'Hinweis'],
            ['pflegehinweis',       'Pflegehinweis'],
        ];

        let specHtml = '';
        ROWS.forEach(([k1, l1, k2, l2]) => {
            const h1 = hasVal(k1), h2 = k2 && hasVal(k2);
            if (!h1 && !h2) return;
            if (h1) specHtml += `<div class="kh-spec-item${!k2 || !h2 ? ' kh-spec-item--wide' : ''}">
                <div class="kh-spec-label">${l1}</div>
                <div class="kh-spec-value">${fv(k1)}</div></div>`;
            if (h2) specHtml += `<div class="kh-spec-item${!h1 ? ' kh-spec-item--wide' : ''}">
                <div class="kh-spec-label">${l2}</div>
                <div class="kh-spec-value">${fv(k2)}</div></div>`;
        });

        panel.innerHTML = `
            <div class="kh-wiz-bd">
                <div class="kh-wiz-bd__head">
                    <img class="kh-wiz-bd__icon" src="${escHtml(icon)}" alt="">
                    <div>
                        <div class="kh-wiz-bd__name">${escHtml(display)}</div>
                        ${owner ? `<div class="kh-wiz-bd__owner">${escHtml(owner)}</div>` : ''}
                        <div class="kh-wiz-bd__type">${escHtml(boat.type_full || '')}</div>
                    </div>
                </div>
                ${specHtml ? `<div class="kh-spec-grid">${specHtml}</div>` : ''}
                ${boat.note_start && !empty(boat.note_start) ? `
                <div class="kh-bd-notes kh-bd-notes--green">
                    <i class="bi bi-info-circle-fill"></i>
                    <div>
                        <div class="kh-bd-notes-title">Starthinweis</div>
                        <div class="kh-bd-notes-text">${boat.note_start}</div>
                    </div>
                </div>` : ''}
                <div class="kh-wiz-bd__back">
                    <button class="kh-btn kh-btn--ghost kh-btn--sm" id="stBdBack">
                        ← Zurück zur Übersicht
                    </button>
                </div>
            </div>`;

        panel.querySelector('#stBdBack').addEventListener('click', () => renderBoot());
    }

    function boatRowHtml(bt) {
        const { display, owner } = parseName(bt.name);
        const icon  = bt.boat_icon_url || boatTypeIcon(bt.type_full);
        const seats = bt.seats || 1;
        const sel   = _boatId === bt.id ? ' selected' : '';
        return `<div class="kh-boat-row${sel}" data-id="${bt.id}"
                     data-name="${escHtml(display)}" data-seats="${seats}"
                     data-note="${escHtml(bt.note_start || '')}">
            <div class="kh-boat-row__info">
                <div class="kh-boat-row__name">${escHtml(display)}</div>
                ${owner ? `<div class="kh-boat-row__owner">${escHtml(owner)}</div>` : ''}
                <div class="kh-boat-row__type"><i class="bi bi-person-fill"></i> ${seats} Platz${seats !== 1 ? 'ä' : ''}tze</div>
            </div>
            <img class="kh-boat-row__typeicon" src="${escHtml(icon)}" alt="">
        </div>`;
    }

    function bindBoatCards(b) {
        b.querySelectorAll('.kh-boat-row[data-id]').forEach(card => {
            card.addEventListener('click', () => {
                _foreign       = null;
                _boatId        = parseInt(card.dataset.id, 10);
                _boatName      = card.dataset.name;
                _boatSeats     = parseInt(card.dataset.seats, 10) || 1;
                _boatNoteStart = card.dataset.note?.trim() || null;
                const boatObj = (window._khBoats || []).find(x => x.id === _boatId);
                _boatType = boatObj?.type_full || null;
                _defaultCrew = [];
                if (boatObj?.default_crew_1_name) _defaultCrew.push({ name: boatObj.default_crew_1_name, memberId: boatObj.default_crew_1 });
                if (boatObj?.default_crew_2_name) _defaultCrew.push({ name: boatObj.default_crew_2_name, memberId: boatObj.default_crew_2 });
                if (!boatObj?.is_club_boat) {
                    _step = 2; render(); return;
                }
                setDialogSize(true);
                const panel = b.querySelector('.kh-wiz-boat-panel');
                if (panel && boatObj) renderPanelDetail(panel, boatObj);
                const hint = document.getElementById('stBoatHint');
                if (hint) hint.textContent = _boatName + ' ausgewählt';
                renderFooter(true);
            });
        });
    }

    // ── Step 2: Mannschaft ─────────────────────────────────────────

    function renderCrew() {
        const b = body();
        if (!b) return;

        // Standard-Crew vorbelegen – nur wenn _crew noch vollständig leer ist (nicht initialisiert)
        if (_crew.length === 0) {
            _crew = _defaultCrew.length ? [..._defaultCrew] : [];
        }
        // Mindestens so viele Slots wie Sitzplätze
        while (_crew.length < _boatSeats) _crew.push({ name: '', memberId: null });

        b.innerHTML = stepBar() + `
            <div class="kh-wiz-section">
                ${_tripGroupName ? `
                <div class="kh-wiz-event-banner">
                    <i class="bi bi-people-fill"></i>
                    <span><strong>Gemeinsame Ausfahrt:</strong> ${escHtml(_tripGroupName)}</span>
                </div>` : ''}
                <div class="kh-wiz-boat-banner">
                    <i class="bi bi-water"></i>
                    <span><strong>${escHtml(_boatName)}</strong> · ${_boatSeats} Pl.</span>
                </div>
                <div class="kh-wiz-crew-label">
                    Crew <span class="kh-wiz-crew-required">(Fahrer 1 erforderlich)</span>
                </div>
                <div id="stCrewList"></div>
                <button type="button" class="kh-wiz-add-crew-btn" id="stAddCrew">
                    <i class="bi bi-plus-circle"></i> Weitere Person hinzufügen
                </button>
            </div>`;

        renderCrewList(b);

        b.querySelector('#stAddCrew').addEventListener('click', () => {
            _crew.push({ name: '', memberId: null });
            renderCrew();
        });

        renderFooter(!!_crew[0]?.name?.trim());
    }

    function renderCrewList(b) {
        const list = b.querySelector('#stCrewList');
        if (!list) return;
        list.innerHTML = _crew.map((c, i) => {
            const label = i === 0 ? 'Fahrer 1' : 'Fahrer ' + (i + 1);
            const isRequired = i === 0;
            return `<div class="kh-wiz-crew-row" data-idx="${i}">
                <div class="kh-wiz-crew-field">
                    <label class="kh-wiz-crew-lbl${isRequired ? ' kh-wiz-required' : ''}">${label}</label>
                    <div class="kh-wiz-ac-wrap">
                        <input type="text" class="kh-input kh-wiz-crew-input"
                               value="${escHtml(c.name)}"
                               placeholder="Mitglied suchen oder Namen eingeben"
                               ${isRequired ? 'required' : ''}
                               autocomplete="off" data-idx="${i}">
                        <div class="kh-wiz-ac-dropdown" id="stCrewDrop${i}"></div>
                    </div>
                    <div class="kh-wiz-crew-recent" id="stCrewRecent${i}" style="display:none"></div>
                </div>
                ${i > 0 ? `<button type="button" class="kh-btn kh-btn--ghost kh-btn--sm kh-wiz-crew-del" data-idx="${i}">
                    <i class="bi bi-x-lg"></i>
                </button>` : ''}
            </div>`;
        }).join('');

        // Bind crew inputs
        list.querySelectorAll('.kh-wiz-crew-input').forEach(input => {
            const idx = parseInt(input.dataset.idx, 10);
            const drop = list.querySelector(`#stCrewDrop${idx}`);

            input.addEventListener('focus', () => showMemberAc(input, drop, idx));
            input.addEventListener('input', () => {
                _crew[idx] = { name: input.value, memberId: null };
                showMemberAc(input, drop, idx);
                if (idx === 0) renderFooter(!!input.value.trim());
            });

            document.addEventListener('click', e => {
                if (!input.closest('.kh-wiz-ac-wrap').contains(e.target)) {
                    drop.classList.remove('show');
                }
            });
        });

        // Remove crew member
        list.querySelectorAll('.kh-wiz-crew-del').forEach(btn => {
            btn.addEventListener('click', () => {
                const idx = parseInt(btn.dataset.idx, 10);
                _crew.splice(idx, 1);
                renderCrew();
            });
        });
    }

    function showMemberAc(input, drop, idx) {
        const q = input.value.toLowerCase().trim();
        const already = _crew.map((c, i) => i !== idx ? c.name.toLowerCase() : '').filter(Boolean);
        const matches = _allMembers.filter(m => {
            const full = (m.first_name + ' ' + m.last_name).toLowerCase();
            return (!q || full.includes(q)) && !already.includes(full);
        }).slice(0, 10);

        if (!matches.length) { drop.classList.remove('show'); return; }
        drop.innerHTML = matches.map(m =>
            `<div class="kh-wiz-ac-item" data-id="${m.id}" data-name="${escHtml(m.first_name + ' ' + m.last_name)}">
                ${highlightText(m.first_name + ' ' + m.last_name, q)}
            </div>`
        ).join('');
        drop.classList.add('show');

        drop.querySelectorAll('.kh-wiz-ac-item').forEach(item => {
            item.addEventListener('mousedown', e => {
                e.preventDefault();
                const name     = item.dataset.name;
                const memberId = parseInt(item.dataset.id, 10);
                _crew[idx] = { name, memberId };
                input.value = name;
                drop.classList.remove('show');
                if (idx === 0) renderFooter(true);
                if (memberId) loadRecentTrips(memberId, idx);
            });
        });
    }

    async function loadRecentTrips(memberId, crewIdx) {
        const recentEl = document.getElementById('stCrewRecent' + crewIdx);
        if (!recentEl) return;
        try {
            const data = await KH.api('/members/recent-trips.php?member_id=' + memberId + '&limit=5');
            const trips = Array.isArray(data) ? data : (data.trips || []);
            if (!trips.length) { recentEl.style.display = 'none'; return; }
            recentEl.innerHTML = `<div class="kh-wiz-recent-label">Letzte Fahrten:</div>` +
                trips.map(t => `<span class="kh-wiz-recent-tag">
                    ${escHtml(t.route_label || t.route_custom || '—')}${t.distance ? ' · ' + t.distance + ' km' : ''}
                </span>`).join('');
            recentEl.style.display = '';
        } catch (_) {
            recentEl.style.display = 'none';
        }
    }

    // ── Step 3: Strecke ───────────────────────────────────────────

    function renderStrecke() {
        const b = body();
        if (!b) return;

        const now = new Date();
        const pad = n => String(n).padStart(2, '0');
        if (!_startDate) _startDate = now.getFullYear() + '-' + pad(now.getMonth()+1) + '-' + pad(now.getDate());
        if (!_startTime) _startTime = pad(now.getHours()) + ':' + pad(now.getMinutes());
        if (_isBacklog && !_endDate) _endDate = _startDate;

        const routeItems = _allRoutes.map(r => ({
            id: r.id,
            text: r.description || ((r.start_point || '') + (r.end_point ? ' – ' + r.end_point : '')),
            dist: r.distance || ''
        }));

        b.innerHTML = stepBar() + `
            <div class="kh-wiz-section">
                ${trailerWarnHtml()}
                <div class="kh-wiz-row">
                    <div class="kh-wiz-field">
                        <label class="kh-wiz-lbl kh-wiz-required">Startdatum</label>
                        <input type="date" class="kh-input" id="stStartDate" value="${_startDate}" required>
                    </div>
                    <div class="kh-wiz-field">
                        <label class="kh-wiz-lbl kh-wiz-required">Startzeit</label>
                        <input type="time" class="kh-input" id="stStartTime" value="${_startTime}" required>
                    </div>
                </div>

                ${_isBacklog ? `
                <div class="kh-wiz-row">
                    <div class="kh-wiz-field">
                        <label class="kh-wiz-lbl">Rückkehr-Datum</label>
                        <input type="date" class="kh-input" id="stEndDate" value="${_endDate}">
                    </div>
                    <div class="kh-wiz-field">
                        <label class="kh-wiz-lbl">Rückkehr-Uhrzeit</label>
                        <input type="time" class="kh-input" id="stEndTime" value="${_endTime}">
                    </div>
                </div>
                <div class="kh-wiz-field kh-wiz-field--narrow">
                    <label class="kh-wiz-lbl">Entfernung (km)</label>
                    <input type="number" class="kh-input" id="stDist" step="0.1" min="0" value="${_distance}" placeholder="z.B. 12.5">
                </div>` : ''}

                ${isTrailer() ? `
                <div class="kh-wiz-field">
                    <label class="kh-wiz-lbl">Ziel <span class="kh-wiz-optional">(optional)</span></label>
                    <input type="text" class="kh-input" id="stRouteInput"
                           value="${escHtml(_routeLabel)}"
                           placeholder="Freie Eingabe (z.B. Zielort)"
                           autocomplete="off">
                </div>` : `
                <div class="kh-wiz-field">
                    <label class="kh-wiz-lbl">Strecke <span class="kh-wiz-optional">(optional)</span></label>
                    <div class="kh-wiz-ac-wrap">
                        <input type="text" class="kh-input kh-wiz-route-input" id="stRouteInput"
                               value="${escHtml(_routeLabel)}"
                               placeholder="Freie Eingabe oder aus Liste wählen"
                               autocomplete="off">
                        <div class="kh-wiz-ac-dropdown" id="stRouteDrop"></div>
                    </div>
                </div>`}
            </div>`;

        const checkDt = () => renderFooter(!!_startDate && !!_startTime, 'Weiter →');

        // Date/time binding
        b.querySelector('#stStartDate').addEventListener('change', e => { _startDate = e.target.value; checkDt(); });
        b.querySelector('#stStartTime').addEventListener('change', e => { _startTime = e.target.value; checkDt(); });
        if (_isBacklog) {
            b.querySelector('#stEndDate')?.addEventListener('change', e => _endDate = e.target.value);
            b.querySelector('#stEndTime')?.addEventListener('change', e => _endTime = e.target.value);
            b.querySelector('#stDist')?.addEventListener('change', e => _distance = e.target.value);
        }

        // Route autocomplete
        const routeInput = b.querySelector('#stRouteInput');
        const routeDrop  = b.querySelector('#stRouteDrop');
        if (routeInput && routeDrop) {
            const showRoutes = (q) => {
                const filtered = routeItems.filter(r =>
                    !q || r.text.toLowerCase().includes(q.toLowerCase())
                ).slice(0, 15);
                if (!filtered.length) { routeDrop.classList.remove('show'); return; }
                routeDrop.innerHTML = filtered.map(r =>
                    `<div class="kh-wiz-ac-item" data-id="${r.id}" data-label="${escHtml(r.text)}">
                        ${highlightText(r.text, q)}${r.dist ? ` <span class="kh-wiz-ac-meta">${r.dist} km</span>` : ''}
                    </div>`
                ).join('');
                routeDrop.classList.add('show');
                routeDrop.querySelectorAll('.kh-wiz-ac-item').forEach(item => {
                    item.addEventListener('mousedown', e => {
                        e.preventDefault();
                        _routeId    = parseInt(item.dataset.id, 10);
                        _routeLabel = item.dataset.label;
                        routeInput.value = _routeLabel;
                        routeDrop.classList.remove('show');
                    });
                });
            };
            routeInput.addEventListener('focus', () => showRoutes(routeInput.value));
            routeInput.addEventListener('input', () => {
                _routeId    = null;
                _routeLabel = routeInput.value;
                showRoutes(routeInput.value);
            });
            document.addEventListener('click', e => {
                if (!routeInput.closest('.kh-wiz-ac-wrap').contains(e.target)) {
                    routeDrop.classList.remove('show');
                }
            });
        } else if (routeInput) {
            // Anhänger: freies Zielfeld ohne Streckenliste → nur route_custom
            routeInput.addEventListener('input', () => {
                _routeId    = null;
                _routeLabel = routeInput.value;
            });
        }

        // Route optional, but date+time required
        renderFooter(!!_startDate && !!_startTime, 'Weiter →');
    }

    // ── Step 4: Bestätigen ────────────────────────────────────────

    function renderConfirm() {
        const b = body();
        if (!b) return;

        const crewNames = _crew.filter(c => c.name.trim()).map(c => c.name).join(', ') || 'Alleinfahrt';
        const routeDisplay = _routeLabel || '—';

        const clubPrefix = (window.FahrtenbuchConfig && window.FahrtenbuchConfig.clubBoatPrefix) || '';
        const isClubBoat = clubPrefix && _boatName && _boatName.toUpperCase().startsWith(clubPrefix.toUpperCase());

        const types = ['Normal','Wanderfahrt','Regatta','Trainingslager','Schulung'];
        const typeIcons = { 'Normal':'bi-circle','Wanderfahrt':'bi-map','Regatta':'bi-flag','Trainingslager':'bi-cone-striped','Schulung':'bi-mortarboard' };
        // Anzeige-Label (Wert bleibt 'Regatta', sichtbar wird 'Rennveranstaltung')
        const typeLabels = { 'Regatta':'Rennveranstaltung' };
        const pillsHtml = types.map(t => {
            const active = _sessionType === t ? ' kh-pill--active' : '';
            return `<button type="button" class="kh-pill${active}" data-st-type="${t}" style="border:1px solid #ccc;border-radius:14px;padding:5px 11px;background:${_sessionType===t?'var(--river,#0d6efd)':'#fff'};color:${_sessionType===t?'#fff':'#333'};font-size:.82rem;cursor:pointer;margin:2px"><i class="bi ${typeIcons[t]}"></i> ${typeLabels[t] || t}</button>`;
        }).join('');

        const isTour = ['Wanderfahrt','Regatta','Trainingslager'].includes(_sessionType);
        const extraFields = isTour ? `
            <div class="kh-wiz-row" style="margin-top:10px">
                <label style="display:block;font-size:.78rem;color:var(--muted);margin-bottom:3px">Veranstaltung *</label>
                <input id="st_event_name" class="kh-input" style="width:100%;padding:6px 8px;border:1px solid #ccc;border-radius:6px" value="${escHtml(_eventName)}" placeholder="z.B. Donautour 2026">
            </div>
            <div class="kh-wiz-row" style="margin-top:6px">
                <label style="display:block;font-size:.78rem;color:var(--muted);margin-bottom:3px">Ort (optional)</label>
                <input id="st_event_location" class="kh-input" style="width:100%;padding:6px 8px;border:1px solid #ccc;border-radius:6px" value="${escHtml(_eventLocation)}">
            </div>
            ${(_sessionType === 'Wanderfahrt' || _sessionType === 'Trainingslager') ? `
              <div class="kh-wiz-row" style="margin-top:6px;display:flex;gap:6px">
                <div style="flex:1"><label style="display:block;font-size:.78rem;color:var(--muted);margin-bottom:3px">Geplantes Ende</label>
                    <input id="st_planned_end" type="date" class="kh-input" style="width:100%;padding:6px 8px;border:1px solid #ccc;border-radius:6px" value="${_plannedEndDate}"></div>
                <div style="flex:1"><label style="display:block;font-size:.78rem;color:var(--muted);margin-bottom:3px">Geplante km</label>
                    <input id="st_planned_distance" type="number" step="0.1" min="0" class="kh-input" style="width:100%;padding:6px 8px;border:1px solid #ccc;border-radius:6px" value="${_plannedDistance}"></div>
              </div>` : ''}
            ${(_sessionType === 'Wanderfahrt' && isClubBoat) ? `
              <div style="margin-top:8px;padding:8px;background:#fef3c7;color:#92400e;border-radius:6px;font-size:.82rem">
                <strong>⚠️ Vereinsboot</strong> — Übernachtausleihe mit Vorstand klären.
                <label style="display:flex;align-items:center;gap:6px;margin-top:6px;font-weight:500">
                    <input id="st_vereinsboot_ack" type="checkbox" ${_vereinsbootAck ? 'checked' : ''}> Mit Vorstand abgesprochen
                </label>
              </div>` : ''}
        ` : '';

        b.innerHTML = stepBar() + `
            <div class="kh-wiz-section">
                ${trailerWarnHtml()}
                <div class="kh-wiz-confirm-box">
                    <div class="kh-wiz-confirm-title">
                        <i class="bi bi-check-circle-fill"></i>
                        Fahrt bereit zum Start
                    </div>
                    <div class="kh-wiz-confirm-grid">
                        ${[
                            { label: 'Boot',    value: _foreign ? _boatName + ' (Fremdboot' + (_foreign.type ? ', ' + _foreign.type : '') + ')' : _boatName },
                            { label: isTrailer() ? 'Ziel' : 'Strecke', value: routeDisplay },
                            { label: 'Start',   value: (_startDate ? _startDate.split('-').reverse().join('.') : '') + ' · ' + _startTime },
                            { label: 'Crew',    value: crewNames },
                            ...(_tripGroupName ? [{ label: 'Ausfahrt', value: _tripGroupName }] : []),
                        ].map(row => `
                            <div class="kh-wiz-confirm-item">
                                <div class="kh-wiz-confirm-item__label">${row.label}</div>
                                <div class="kh-wiz-confirm-item__value">${escHtml(row.value)}</div>
                            </div>`).join('')}
                    </div>
                </div>
                ${!isTrailer() ? `
                <div style="margin-top:10px">
                    <label style="display:block;font-size:.78rem;color:var(--muted);margin-bottom:4px;font-weight:600">Fahrtart</label>
                    <div style="display:flex;flex-wrap:wrap">${pillsHtml}</div>
                    ${extraFields}
                </div>` : ''}
                ${_boatNoteStart && _boatNoteStart.length >= 10 ? `
                <div class="kh-wiz-note-start">
                    <div class="kh-wiz-note-start__title"><i class="bi bi-info-circle-fill"></i> Starthinweis</div>
                    <div class="kh-wiz-note-start__text">${_boatNoteStart}</div>
                </div>` : ''}
                <div id="stTracker"></div>
                <div id="stError" class="kh-st-error" style="display:none"></div>
            </div>`;

        renderTrackerSection();

        b.querySelectorAll('[data-st-type]').forEach(btn => {
            btn.addEventListener('click', () => {
                _sessionType = btn.dataset.stType;
                renderConfirm();  // re-render
            });
        });
        if (isTour) {
            b.querySelector('#st_event_name')?.addEventListener('input', e => _eventName = e.target.value);
            b.querySelector('#st_event_location')?.addEventListener('input', e => _eventLocation = e.target.value);
            b.querySelector('#st_planned_end')?.addEventListener('change', e => _plannedEndDate = e.target.value);
            b.querySelector('#st_planned_distance')?.addEventListener('input', e => _plannedDistance = e.target.value);
            b.querySelector('#st_vereinsboot_ack')?.addEventListener('change', e => _vereinsbootAck = e.target.checked);
        }

        const submitLabel = _isBacklog
            ? '<i class="bi bi-clock-history"></i> Fahrt nachtragen'
            : '<i class="bi bi-play-circle-fill"></i> Fahrt beginnen!';
        renderFooter(true, submitLabel);
    }

    // ── GPS-Tracker-Auswahl ──────────────────────────────────────
    // Nur für Live-Fahrten mit Mitglied auf Platz 1, das eine Tracker-Freigabe hat.

    async function renderTrackerSection() {
        const el = body()?.querySelector('#stTracker');
        if (!el) return;
        const memberId = _crew[0]?.memberId;
        if (_isBacklog || isTrailer() || !memberId) { el.innerHTML = ''; _trackerId = null; return; }

        if (!_trackerData || _trackerData.memberId !== memberId) {
            el.innerHTML = '';
            try {
                const data = await KH.api('/tracker/available.php?member_id=' + encodeURIComponent(memberId));
                _trackerData = { memberId, allowed: !!data.allowed, trackers: data.trackers || [] };
            } catch (e) {
                _trackerData = { memberId, allowed: false, trackers: [] };
            }
            if (!body()?.querySelector('#stTracker')) return; // Dialog inzwischen weiter/geschlossen
        }
        if (!_trackerData.allowed) { el.innerHTML = ''; _trackerId = null; return; }

        const trackers = _trackerData.trackers;
        if (!trackers.some(t => t.id === _trackerId)) _trackerId = null;
        const opt = (id, label, extra) => `
            <label class="kh-wiz-tracker-opt" style="display:flex;align-items:center;gap:8px;padding:8px 10px;border:1px solid ${_trackerId === id ? 'var(--green,#198754)' : '#ccc'};border-radius:8px;cursor:pointer">
                <input type="radio" name="st_tracker" value="${id ?? ''}" ${_trackerId === id ? 'checked' : ''}>
                <span style="flex:1">${label}</span>${extra || ''}
            </label>`;
        el.innerHTML = `
            <div style="margin-top:12px">
                <label style="display:block;font-size:.78rem;color:var(--muted);margin-bottom:4px;font-weight:600">
                    <i class="bi bi-geo-alt-fill"></i> GPS-Tracker
                </label>
                ${trackers.length === 0
                    ? `<div style="font-size:.82rem;color:var(--muted)">Kein Tracker verfügbar (alle in Benutzung, offline oder Akku zu niedrig).</div>`
                    : `<div style="display:flex;flex-direction:column;gap:6px">
                        ${opt(null, 'Kein Tracker')}
                        ${trackers.map(t => {
                            const pct = t.battery_pct;
                            const icon = pct == null ? 'bi-battery' : pct >= 70 ? 'bi-battery-full' : pct >= 40 ? 'bi-battery-half' : 'bi-battery';
                            return opt(t.id, 'Tracker ' + escHtml(t.nummer),
                                `<span style="font-size:.8rem;color:var(--muted)"><i class="bi ${icon}"></i> ${pct == null ? '–' : pct + ' %'}</span>`);
                        }).join('')}
                       </div>`}
            </div>`;
        el.querySelectorAll('input[name="st_tracker"]').forEach(r => {
            r.addEventListener('change', () => {
                _trackerId = r.value ? parseInt(r.value, 10) : null;
                renderTrackerSection();
            });
        });
    }

    async function assignTracker(tripId) {
        const memberId = _crew[0]?.memberId;
        if (!_trackerId || !memberId || !tripId) return;
        try {
            const res = await KH.post('/tracker/assign.php', { trip_id: tripId, tracker_id: _trackerId, member_id: memberId });
            if (res && res.success) {
                KH.toast('GPS-Tracker zugeordnet – Aufzeichnung startet beim Verlassen des Bootshauses.', 'success');
            } else {
                KH.toast('Tracker konnte nicht zugeordnet werden: ' + ((res && res.message) || 'Fehler'), 'error');
            }
        } catch (e) {
            KH.toast('Tracker konnte nicht zugeordnet werden.', 'error');
        }
        _trackerId = null;
    }

    // ── Submit ────────────────────────────────────────────────────

    async function submitTrip() {
        // Validate: crew_1 required
        const c1 = _crew[0]?.name?.trim();
        if (!c1) {
            showError('Fahrer 1 muss angegeben werden.');
            return;
        }

        const btn = footer()?.querySelector('#stBtnNext');
        if (btn) { btn.disabled = true; btn.innerHTML = '<i class="bi bi-hourglass-split"></i> …'; }

        const pad = n => String(n).padStart(2, '0');
        const now = new Date();
        const today = now.getFullYear() + '-' + pad(now.getMonth()+1) + '-' + pad(now.getDate());
        const time  = pad(now.getHours()) + ':' + pad(now.getMinutes()) + ':00';

        const form = new FormData();
        form.append('boat_id',   _boatId || '');
        form.append('boat_name', _boatName || '');
        if (_foreign && !_boatId) {
            if (_foreign.type) form.append('boat_type_custom', _foreign.type);
            form.append('boat_seats_custom', _foreign.seats);
        }
        form.append('start_date', _startDate || today);
        form.append('start_time', (_startTime || time.slice(0,5)) + ':00');

        if (_isBacklog) {
            form.append('is_backlog', '1');
            if (_endDate)   form.append('end_date', _endDate);
            if (_endTime)   form.append('end_time', _endTime + ':00');
            if (_distance)  form.append('distance', _distance);
        }

        if (_routeId) {
            form.append('route_id', _routeId);
        } else if (_routeLabel.trim()) {
            form.append('route_custom', _routeLabel.trim());
        }

        _crew.filter(c => c.name.trim()).forEach((c, i) => {
            form.append('crew_' + (i+1),       c.name);
            if (c.memberId) form.append('crew_' + (i+1) + '_id', c.memberId);
        });

        // Fahrtart-Routing: Wanderfahrt/Regatta/Trainingslager → session-groups
        const isNewTour   = ['Wanderfahrt','Regatta','Trainingslager'].includes(_sessionType);
        const isGroupTrip = !isNewTour && (!!_tripGroupId || !!(_tripGroupSourceId && _tripGroupSourceType));
        let endpoint;
        if (isNewTour) {
            endpoint = '/session-groups/create.php';
            form.append('event_type', _sessionType);
            form.append('name', _eventName || '');
            if (_eventLocation)   form.append('location', _eventLocation);
            if (_plannedEndDate)  form.append('end_date', _plannedEndDate);
            if (_plannedDistance) form.append('planned_distance', _plannedDistance);
            if (_vereinsbootAck)  form.append('vereinsboot_acknowledged', '1');
        } else if (isGroupTrip) {
            endpoint = '/trips/join-group.php';
            if (_tripGroupId)         form.append('trip_group_id', _tripGroupId);
            if (_tripGroupSourceType) form.append('source_type',   _tripGroupSourceType);
            if (_tripGroupSourceId)   form.append('source_id',     _tripGroupSourceId);
            if (_tripGroupName)       form.append('group_name',    _tripGroupName);
        } else {
            endpoint = '/trips/create.php';
            if (_sessionType && _sessionType !== 'Normal') form.append('session_type', _sessionType);
        }

        try {
            const res  = await fetch(KH.apiBase + endpoint, { method: 'POST', body: form });
            const data = await res.json();
            if (!data.success) throw new Error(data.message || 'Fehler beim Speichern');

            KH.closeModal('startTripModal');

            // Nachgetragenes Rennen (data.completed): Trip ist sofort abgeschlossen
            // → direkt das Ergebnis-Modal oeffnen (alles auf einmal).
            // LIVE gestartetes Rennen bleibt offen wie eine Wanderfahrt → KEIN
            // Ergebnis-Modal; Platzierung/Zeit/km erfasst der Starter beim Beenden.
            if (data.completed && data.trip_id && window.KH_Competition) {
                KH.toast('Rennen nachgetragen – jetzt Ergebnis eintragen', 'success');
                setTimeout(() => window.KH_Competition.open(data.trip_id), 250);
            } else if (_isBacklog) {
                KH.toast('Fahrt nachgetragen', 'success');
            } else {
                document.dispatchEvent(new CustomEvent('kh:trip-started', { detail: { tripId: data.trip_id } }));
                KH.toast('Gute Fahrt!', 'success');
                if (_trackerId && data.trip_id) assignTracker(data.trip_id);
            }
            document.dispatchEvent(new CustomEvent('kh:refresh-boats'));
            // Reservierung automatisch auflösen
            if (_reservationId) {
                const cf = new FormData();
                cf.append('reservation_id', _reservationId);
                fetch(KH.apiBase + '/reservations/cancel.php', { method: 'POST', body: cf }).catch(() => {});
                _reservationId = null;
            }
        } catch (e) {
            showError(e.message);
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = _isBacklog
                    ? '<i class="bi bi-clock-history"></i> Fahrt nachtragen'
                    : '<i class="bi bi-play-circle-fill"></i> Fahrt beginnen!';
            }
        }
    }

    function showError(msg) {
        const el = document.getElementById('stError');
        if (el) { el.style.display = ''; el.textContent = msg; }
    }

    // ── Helpers ───────────────────────────────────────────────────

    function escHtml(s) {
        return String(s || '')
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function highlightText(text, q) {
        if (!q) return escHtml(text);
        let result = escHtml(text);
        q.trim().split(/\s+/).filter(Boolean).forEach(w => {
            result = result.replace(
                new RegExp('(' + w.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + ')', 'gi'),
                '<strong>$1</strong>'
            );
        });
        return result;
    }

    function parseName(raw) {
        const m = (raw || '').match(/^(.+?)\s*\((.+)\)\s*$/);
        return m ? { display: m[1].trim(), owner: m[2].trim() } : { display: raw || '', owner: null };
    }

    function boatTypeIcon(typeFull) {
        const t = (typeFull || '').toLowerCase();
        if (t.includes('canadier')) return '/assets/images/boot_canadier.png';
        if (t === 'sup')            return '/assets/images/boot_sup.png';
        return '/assets/images/boot_kajak.png';
    }

    // ── Data loading ──────────────────────────────────────────────

    async function loadData() {
        try {
            const [mData, rData] = await Promise.all([
                KH.api('/members/list.php'),
                KH.api('/routes/list.php')
            ]);
            _allMembers = Array.isArray(mData) ? mData : (mData.members || []);
            _allRoutes  = Array.isArray(rData) ? rData : (rData.routes || []);
        } catch (_) { /* non-fatal */ }
    }

    // ── Open modal ────────────────────────────────────────────────

    function openModal(boatId, isBacklog, eventData, reservationData) {
        _step        = 1;
        _trackerId   = null;
        _trackerData = null;
        _foreign     = null;
        _isBacklog   = !!isBacklog;
        _ownerFilter = null;
        _typeFilter  = null;
        _bSearch     = '';
        _crew        = [];
        _defaultCrew = [];
        _boatType    = null;
        // Fahrtart zurücksetzen (verhindert Übernahme aus vorheriger Fahrt;
        // für Anhänger muss zwingend 'Normal' gelten)
        _sessionType     = 'Normal';
        _eventName       = '';
        _eventLocation   = '';
        _plannedEndDate  = '';
        _plannedDistance = '';
        _vereinsbootAck  = false;
        _routeId   = null;
        _routeLabel= '';
        _startDate = '';
        _startTime = '';
        _endDate   = '';
        _endTime   = '';
        _distance  = '';
        _reservationId = null;
        // Event/Gruppenfahrt zurücksetzen
        _tripGroupId         = '';
        _tripGroupSourceId   = '';
        _tripGroupSourceType = '';
        _tripGroupName       = '';
        if (eventData) {
            _tripGroupSourceId   = String(eventData.id || '');
            _tripGroupSourceType = eventData.source === 'local' ? 'local_event' : 'termin';
            _tripGroupName       = eventData.title || eventData.name || '';
            _tripGroupId         = String(eventData.trip_group_id || '');
        }

        if (boatId && window._khBoats) {
            // Suche ohne Status-Filter — reserviertes Boot ist bekannt
            const boat = window._khBoats.find(b => b.id === parseInt(boatId, 10));
            if (boat) {
                _boatId        = boat.id;
                _boatName      = parseName(boat.name).display;
                _boatSeats     = parseInt(boat.seats, 10) || 1;
                _boatType      = boat.type_full || null;
                _boatNoteStart = boat.note_start?.trim() || null;
                _defaultCrew   = [];
                if (boat.default_crew_1_name) _defaultCrew.push({ name: boat.default_crew_1_name, memberId: boat.default_crew_1 });
                if (boat.default_crew_2_name) _defaultCrew.push({ name: boat.default_crew_2_name, memberId: boat.default_crew_2 });
                _step = 2;
            } else {
                _boatId = null; _boatName = null; _boatSeats = 1;
                _boatNoteStart = null; _defaultCrew = [];
            }
        } else {
            _boatId = null; _boatName = null; _boatSeats = 1;
            _boatNoteStart = null; _defaultCrew = [];
        }

        // Reservierung: Fahrer vorbelegen, richtigen Schritt wählen
        if (reservationData) {
            _reservationId = reservationData.reservationId;
            const driverName = reservationData.memberDisplay || reservationData.memberName || '';
            _crew = [{ name: driverName, memberId: reservationData.memberId || null }];
            while (_crew.length < _boatSeats) _crew.push({ name: '', memberId: null });
            // Mehr als 1 Platz → Crew-Schritt (weitere Crew eintragen)
            // Genau 1 Platz → direkt zur Strecke
            _step = _boatSeats > 1 ? 2 : 3;
        }

        const titleEl = document.getElementById('startTripTitle');
        if (titleEl) titleEl.textContent = _isBacklog ? 'Fahrt nachtragen' : 'Fahrt starten';

        render();
        KH.openModal('startTripModal');
    }

    // ── Event listeners ───────────────────────────────────────────

    document.addEventListener('DOMContentLoaded', loadData);

    document.addEventListener('kh:start-trip', e => {
        openModal(
            e.detail?.boatId    || null,
            e.detail?.backlog   || false,
            e.detail?.event     || null,
            e.detail?.reservation || null
        );
    });

    document.addEventListener('click', e => {
        if (e.target.closest('#ctaBtnStart')) openModal(null, false);
    });

})();
