/**
 * Kanuhub Fahrtenbuch V2 — Mini-Karte des GPS-Tracks nach Fahrtende.
 * Übernommen aus layouts/classic/js/trips.js (loadLeafletOnce / renderEndTripMiniMap).
 *
 *   KH_TrackMiniMap.html()                  → Markup-Block für ein Modal
 *   KH_TrackMiniMap.render(tripId, rootEl)  → Leaflet laden und Track zeichnen
 */
(function () {
    'use strict';

    function loadLeafletOnce(cb) {
        if (window.L) return cb();
        const css = document.createElement('link');
        css.rel = 'stylesheet';
        css.href = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';
        document.head.appendChild(css);
        const s = document.createElement('script');
        s.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
        s.onload = cb;
        document.head.appendChild(s);
    }

    function fmtDur(sec) {
        if (sec == null) return '–';
        const x = Math.round(sec);
        const h = Math.floor(x / 3600), m = Math.floor((x % 3600) / 60), r = x % 60;
        return h > 0 ? `${h}:${String(m).padStart(2, '0')}:${String(r).padStart(2, '0')}`
                     : `${m}:${String(r).padStart(2, '0')}`;
    }
    const de = (n, d) => n.toLocaleString('de-DE', { minimumFractionDigits: d, maximumFractionDigits: d });

    function html() {
        return `
            <div class="card mb-3"><div class="card-body py-2 px-3">
                <h6 class="fw-bold mb-2"><i class="bi bi-map-fill text-primary"></i> Dein Track</h6>
                <div class="kh-track-minimap" style="height:220px;border-radius:6px;background:#eef"></div>
                <div class="kh-track-ministats d-flex justify-content-between mt-2">
                    <span class="text-muted small">Lade…</span>
                </div>
                <div class="text-muted small mt-1"><i class="bi bi-info-circle"></i> Details und schnellste Abschnitte findest du im Mitgliederbereich.</div>
            </div></div>`;
    }

    function render(tripId, root) {
        const mapEl   = root && root.querySelector('.kh-track-minimap');
        const statsEl = root && root.querySelector('.kh-track-ministats');
        if (!mapEl || !tripId) return;

        loadLeafletOnce(() => {
            const map = L.map(mapEl, { zoomControl: false, attributionControl: false });
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 18 }).addTo(map);
            map.setView([47.715, 8.963], 13);

            fetch((window.KH && KH.apiBase ? KH.apiBase : '/api') + '/fahrt/track.php?trip_id=' + encodeURIComponent(tripId))
                .then(r => r.ok ? r.json() : r.json().then(j => Promise.reject(j)))
                .then(data => {
                    const coords = data.track.geometry.coordinates.map(c => [c[1], c[0]]);
                    if (coords.length < 2) {
                        statsEl.innerHTML = '<span class="text-muted small">Keine Track-Daten (zu wenige GPS-Punkte)</span>';
                        return;
                    }
                    const line = L.polyline(coords, { color: '#0d6efd', weight: 4 }).addTo(map);
                    L.marker(coords[0]).addTo(map);
                    L.marker(coords[coords.length - 1]).addTo(map);
                    map.fitBounds(line.getBounds(), { padding: [15, 15] });
                    setTimeout(() => map.invalidateSize(), 100);

                    const s = data.stats || {};
                    const km  = s.distance_m   != null ? de(s.distance_m / 1000, 2) + ' km' : '–';
                    const avg = s.avg_speed_ms != null ? de(s.avg_speed_ms * 3.6, 1) + ' km/h' : '–';
                    statsEl.innerHTML =
                        `<span><strong>${km}</strong> <small class="text-muted">Strecke</small></span>` +
                        `<span><strong>${fmtDur(s.duration_s)}</strong> <small class="text-muted">Dauer</small></span>` +
                        `<span><strong>${avg}</strong> <small class="text-muted">⌀</small></span>`;
                })
                .catch(() => {
                    statsEl.innerHTML = '<span class="text-muted small">Track noch nicht verfügbar — wird beim nächsten Tracker-Upload ergänzt.</span>';
                });
        });
    }

    window.KH_TrackMiniMap = { html, render };
})();
