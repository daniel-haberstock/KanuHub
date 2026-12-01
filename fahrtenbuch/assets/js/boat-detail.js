/**
 * Kanuhub Fahrtenbuch Beta — boat-detail.js
 * Task 08: Boot-Steckbrief Modal
 */
(function () {
    'use strict';

    const STABILITY_LABEL = { 1:'Sehr kippelig', 2:'Kippelig', 3:'Mittel', 4:'Stabil', 5:'Sehr stabil' };
    const STABILITY_COLOR = { 1:'var(--red)', 2:'var(--red)', 3:'var(--amber)', 4:'var(--green)', 5:'var(--green)' };
    const LEVEL_COLOR     = { 'Anfänger':'var(--green)', 'Fortgeschritten':'var(--amber)', 'Experte':'var(--red)' };

    const DAMAGE_TYPES = ['Rumpf', 'Cockpit', 'Sitz', 'Steuer', 'Paddel', 'Sonstiges'];

    function escHtml(s) {
        return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    function stabilityBar(val) {
        const v = Math.min(5, Math.max(1, parseInt(val, 10) || 3));
        const color = STABILITY_COLOR[v];
        const label = STABILITY_LABEL[v];
        return `<div class="kh-stab-bar">
            ${[1,2,3,4,5].map(i =>
                `<div class="kh-stab-seg${i <= v ? ' kh-stab-seg--on' : ''}"
                      style="${i <= v ? 'background:' + color : ''}"></div>`
            ).join('')}
            <span class="kh-stab-label">${label}</span>
        </div>`;
    }

    function specGrid(specs) {
        const visible = specs.filter(s => s.value !== null && s.value !== undefined && s.value !== '');
        if (!visible.length) return '';
        return `<div class="kh-spec-grid">` +
            visible.map(s => `
            <div class="kh-spec-item">
                <div class="kh-spec-label">${s.label}</div>
                <div class="kh-spec-value">${s.value}</div>
            </div>`).join('') +
        `</div>`;
    }

    // ── Schadensmeldung (inline im Modal) ─────────────────────────

    function renderDamageForm(boat) {
        const body = document.getElementById('boatDetailBody');
        if (!body) return;

        body.innerHTML = `
            <div class="kh-bd-damage-form">
                <p class="kh-bd-damage-intro">Schaden für <strong>${parseName(boat.name).display}</strong> melden</p>

                <div class="kh-et-field">
                    <label class="kh-et-label">Was ist betroffen? *</label>
                    <div class="kh-bd-damage-types" id="bdDmgTypes">
                        ${DAMAGE_TYPES.map(t => `
                        <button class="kh-et-cond-btn" data-val="${t}">${t}</button>`).join('')}
                    </div>
                </div>

                <div class="kh-et-field">
                    <label class="kh-et-label">Beschreibung *</label>
                    <textarea class="kh-input kh-et-textarea" id="bdDmgDesc" rows="3"
                              placeholder="Was genau ist beschädigt?"></textarea>
                </div>

                <div class="kh-et-field">
                    <label class="kh-et-label">Ist das Boot noch nutzbar?</label>
                    <div class="kh-bd-damage-types" id="bdDmgUsable">
                        <button class="kh-et-cond-btn active" data-val="Boot eingeschränkt nutzbar">Eingeschränkt</button>
                        <button class="kh-et-cond-btn" data-val="Boot voll nutzbar">Voll nutzbar</button>
                        <button class="kh-et-cond-btn" data-val="Boot nicht nutzbar">Nicht nutzbar</button>
                    </div>
                </div>

                <div class="kh-et-field">
                    <label class="kh-et-label">Foto (optional)</label>
                    <input type="file" class="kh-input" id="bdDmgPhoto" accept="image/jpeg,image/png,image/webp" capture="environment">
                </div>

                <div class="kh-et-field">
                    <label class="kh-et-label">Gemeldet von</label>
                    <input type="text" class="kh-input" id="bdDmgName"
                           placeholder="Dein Name (optional)"
                           value="${KH.memberName || ''}">
                </div>

                <div id="bdDmgError" class="kh-st-error" style="display:none"></div>

                <div class="kh-bd-footer">
                    <div class="kh-bd-footer-grid">
                        <button class="kh-btn kh-btn--red" id="bdDmgSubmit">
                            <i class="bi bi-exclamation-triangle-fill"></i> Melden
                        </button>
                        <button class="kh-btn kh-btn--ghost" id="bdDmgBack">Zurück</button>
                    </div>
                </div>
            </div>`;

        let selectedType = null;
        let selectedUsable = 'Boot eingeschränkt nutzbar';

        body.querySelectorAll('#bdDmgUsable .kh-et-cond-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                body.querySelectorAll('#bdDmgUsable .kh-et-cond-btn').forEach(b => b.classList.remove('active'));
                btn.classList.add('active');
                selectedUsable = btn.dataset.val;
            });
        });

        body.querySelectorAll('#bdDmgTypes .kh-et-cond-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                body.querySelectorAll('#bdDmgTypes .kh-et-cond-btn').forEach(b => b.classList.remove('active'));
                btn.classList.add('active');
                selectedType = btn.dataset.val;
            });
        });

        body.querySelector('#bdDmgBack').addEventListener('click', () => renderModal(boat));

        body.querySelector('#bdDmgSubmit').addEventListener('click', async () => {
            const desc = body.querySelector('#bdDmgDesc').value.trim();
            const name = body.querySelector('#bdDmgName').value.trim();
            const errEl = body.querySelector('#bdDmgError');

            if (!selectedType || !desc) {
                errEl.textContent = 'Bitte betroffenes Bauteil und Beschreibung angeben.';
                errEl.style.display = '';
                return;
            }
            errEl.style.display = 'none';

            try {
                const fd = new FormData();
                fd.append('boat', boat.id);
                fd.append('damage_category', selectedType);
                fd.append('damage_type', selectedUsable);
                const photo = body.querySelector('#bdDmgPhoto').files[0];
                if (photo) fd.append('photo', photo);
                fd.append('damage_description', desc);
                if (name) fd.append('reporter_name', name);
                if (KH.memberId) fd.append('reporter_id', KH.memberId);

                const res = await KH.api('/damages/create.php', { method: 'POST', body: fd });
                if (res.success) {
                    KH.closeModal('boatDetailModal');
                    KH.toast(res.locked
                        ? 'Schaden gemeldet. Boot gesperrt bis zur Reparatur.'
                        : 'Schaden gemeldet – der Bootswart prüft das Boot.', 'success');
                    document.dispatchEvent(new CustomEvent('kh:trip-ended'));
                } else {
                    errEl.textContent = res.message || 'Fehler beim Melden.';
                    errEl.style.display = '';
                }
            } catch (e) {
                errEl.textContent = 'Netzwerkfehler. Bitte erneut versuchen.';
                errEl.style.display = '';
            }
        });
    }

    // ── Hauptansicht ──────────────────────────────────────────────

    function renderModal(boat) {
        const titleEl    = document.getElementById('boatDetailTitle');
        const subtitleEl = document.getElementById('boatDetailSubtitle');
        const metaEl     = document.getElementById('boatDetailMeta');
        const body       = document.getElementById('boatDetailBody');
        if (!titleEl || !body) return;

        const d     = boat.boat_details || {};
        const avail = boat.status === 'available';
        const isClub = !!boat.is_club_boat;
        // Anhänger: kein "Anschließen" und kein "Nachtragen" (Sonderfall wie Original)
        const isTrailer = (boat.type_full || '').toLowerCase() === 'anhänger';
        const { display: displayName } = parseName(boat.name);

        // ── Header ────────────────────────────────────────────────
        titleEl.textContent = displayName;

        if (subtitleEl) {
            const parts = [
                boat.type_full || boat.type,
                d.material,
                d.weight ? d.weight + ' kg' : null,
            ].filter(Boolean);
            subtitleEl.textContent = parts.join(' · ');
        }

        if (metaEl) {
            const levelColor = LEVEL_COLOR[d.level] || 'var(--muted)';
            metaEl.innerHTML = `
                <span class="kh-bd-status-dot kh-bd-status-dot--${boat.status}"></span>
                <span class="kh-bd-status-label">${statusLabel(boat.status)}</span>
                ${d.level ? `<span class="kh-bd-level" style="color:${levelColor};border-color:${levelColor}40;background:${levelColor}12">${d.level}</span>` : ''}
            `;
        }

        // ── Specs ─────────────────────────────────────────────────
        const specItems = [
            { label: 'Sitzplätze',      value: boat.seats              },
            { label: 'Modell',          value: d.modell                },
            { label: 'Länge',           value: d.laenge                },
            { label: 'Breite',          value: d.breite                },
            { label: 'Gewicht',         value: d.gewicht               },
            { label: 'Material',        value: d.material              },
            { label: 'Steuerung',       value: d.steuerung             },
            { label: 'Empf. Gewicht',   value: d.empfohlenes_gewicht   },
            { label: 'Körpergröße',     value: d.koerpergroesse        },
            { label: 'Erfahrungslevel', value: d.erfahrungslevel       },
            { label: 'Stabilität',      value: d.stabilitaet           },
            { label: 'Geschwindigkeit', value: d.geschwindigkeit       },
            { label: 'Wendigkeit',      value: d.wendigkeit            },
        ];

        // ── Body ──────────────────────────────────────────────────
        body.innerHTML = `
            ${specGrid(specItems)}

            ${(boat.stability || d.stabilitaet) ? `
            <div class="kh-bd-section">
                <div class="kh-bd-section-label">Stabilität</div>
                ${stabilityBar(boat.stability || d.stabilitaet)}
            </div>` : ''}

            ${boat.note_start && boat.note_start.trim().length >= 10 ? `
            <div class="kh-bd-notes kh-bd-notes--green">
                <i class="bi bi-info-circle-fill"></i>
                <div>
                    <div class="kh-bd-notes-title">Starthinweis</div>
                    <div class="kh-bd-notes-text">${boat.note_start}</div>
                </div>
            </div>` : ''}

            ${d.eigenheiten && d.eigenheiten.replace(/<[^>]*>/g,'').trim() ? `
            <div class="kh-bd-notes">
                <i class="bi bi-exclamation-triangle-fill"></i>
                <div>
                    <div class="kh-bd-notes-title">Eigenheiten</div>
                    <div class="kh-bd-notes-text">${d.eigenheiten}</div>
                </div>
            </div>` : ''}

            ${boat.status === 'onWater' ? `
            <div class="kh-bd-onwater">
                <i class="bi bi-water"></i>
                Seit ${boat.since || '—'} auf dem Wasser
                ${boat.crew ? ' · ' + boat.crew : ''}
            </div>` : ''}

            ${boat.status === 'damaged' ? `
            <div class="kh-bd-damage">
                <i class="bi bi-tools"></i> Gesperrt${boat.lock_reason ? ' · ' + escHtml(boat.lock_reason) : ' — Boot nicht verfügbar'}
            </div>` : (boat.damage_reported ? `
            <div class="kh-bd-damage" style="opacity:.85">
                <i class="bi bi-exclamation-circle"></i> Schaden gemeldet — wird vom Bootswart geprüft
            </div>` : '')}

            <div class="kh-bd-footer">
                <button class="kh-btn kh-btn--green kh-btn--full" id="bdBtnStart"${!avail ? ' disabled' : ''}>
                    <i class="bi bi-play-circle"></i> Fahrt beginnen
                </button>
                <div class="kh-bd-footer-grid">
                    ${!isTrailer ? `
                    <button class="kh-btn kh-btn--teal" id="bdBtnJoin">
                        <i class="bi bi-people-fill"></i> Anschließen
                    </button>
                    <button class="kh-btn kh-btn--red" id="bdBtnBacklog">
                        <i class="bi bi-clock-history"></i> Nachtragen
                    </button>` : ''}
                    ${isClub ? `
                    <button class="kh-btn kh-btn--amber" id="bdBtnReserve">
                        <i class="bi bi-calendar-plus"></i> Reservieren
                    </button>
                    <button class="kh-btn kh-btn--red kh-btn--outline" id="bdBtnDamage">
                        <i class="bi bi-exclamation-triangle"></i> Schaden
                    </button>` : ''}
                    <button class="kh-btn kh-btn--ghost ${isClub ? '' : 'kh-bd-footer-full'}" data-bs-dismiss="modal">Schliessen</button>
                </div>
            </div>`;

        // ── Events ────────────────────────────────────────────────
        body.querySelector('#bdBtnStart')?.addEventListener('click', () => {
            KH.closeModal('boatDetailModal');
            document.dispatchEvent(new CustomEvent('kh:start-trip', { detail: { boatId: boat.id } }));
        });
        body.querySelector('#bdBtnJoin')?.addEventListener('click', () => {
            KH.closeModal('boatDetailModal');
            document.dispatchEvent(new CustomEvent('kh:open-join', { detail: { boatId: boat.id } }));
        });
        body.querySelector('#bdBtnBacklog')?.addEventListener('click', () => {
            KH.closeModal('boatDetailModal');
            document.dispatchEvent(new CustomEvent('kh:start-trip', { detail: { boatId: boat.id, backlog: true } }));
        });
        body.querySelector('#bdBtnReserve')?.addEventListener('click', () => {
            KH.closeModal('boatDetailModal');
            document.dispatchEvent(new CustomEvent('kh:open-reserve', { detail: { boatId: boat.id } }));
        });
        body.querySelector('#bdBtnDamage')?.addEventListener('click', () => {
            renderDamageForm(boat);
        });
    }

    function statusLabel(s) {
        return { available:'Verfügbar', onWater:'Auf dem Wasser', reserved:'Reserviert',
                 damaged:'Schaden', maintenance:'Wartung' }[s] || s;
    }

    function parseName(raw) {
        const m = (raw || '').match(/^(.+?)\s*\((.+)\)\s*$/);
        return m ? { display: m[1].trim() } : { display: raw };
    }

    // ── Event-Listener ────────────────────────────────────────────

    document.addEventListener('kh:open-boat-detail', e => {
        const boatId = e.detail && (e.detail.boatId || e.detail.id);
        if (!boatId) return;

        const boat = (window._khBoats || []).find(b => b.id === parseInt(boatId, 10));
        if (!boat) return;

        renderModal(boat);
        KH.openModal('boatDetailModal');
    });

})();
