/**
 * Kanuhub Fahrtenbuch — chart.js
 * Minimaler Linien-/Flaechen-Chart als Inline-SVG. Keine externen Libs,
 * keine Fonts, keine Requests — laeuft komplett vom eigenen Webserver.
 *
 * Aufruf:
 *   KH.chart.line(container, {
 *     series: [{ label:'Wind', color:'#0369A1', unit:'km/h', area:true,
 *                points:[{ t: Date|number, y: Number|null }, ...] }],
 *     unit:       'km/h',            // Einheit der Y-Achse
 *     thresholds: [{ value:25, label:'Warnung', color:'#B45309' }],
 *     xFormat:    d => '12:00',      // Achsenbeschriftung
 *     tFormat:    d => 'Mi 12:00',   // Tooltip-Kopf (default = xFormat)
 *     yMin/yMax:  optional fixe Achsengrenzen
 *     table:      true               // <details>-Tabelle unter dem Chart
 *   });
 *
 * Zeichenregeln (bewusst fix, damit alle Charts gleich aussehen):
 *   Linie 2px · Flaeche = Serienfarbe bei 10% · Marker r4 mit 2px Ring in
 *   Flaechenfarbe · Gitter hairline und zurueckhaltend · Text nie in der
 *   Serienfarbe (Identitaet kommt vom farbigen Key daneben).
 */
(function () {
    'use strict';

    window.KH = window.KH || {};

    const NS      = 'http://www.w3.org/2000/svg';
    // right laesst Platz fuer die direkten Endwert-Labels rechts neben dem Marker
    const PAD     = { top: 14, right: 52, bottom: 24, left: 40 };
    const HEIGHT  = 170;
    const SURFACE = '#FFFFFF';

    // ── Helfer ─────────────────────────────────────────────────────

    function el(name, attrs) {
        const n = document.createElementNS(NS, name);
        for (const k in attrs) {
            if (attrs[k] !== null && attrs[k] !== undefined) n.setAttribute(k, attrs[k]);
        }
        return n;
    }

    function num(v) {
        return typeof v === 'number' && isFinite(v);
    }

    /** Achsen-Ticks auf runde Werte (1/2/5 × 10^n). */
    function niceTicks(min, max, count) {
        if (min === max) { min -= 1; max += 1; }
        const raw  = (max - min) / Math.max(1, count);
        const mag  = Math.pow(10, Math.floor(Math.log10(raw)));
        const norm = raw / mag;
        const step = (norm <= 1 ? 1 : norm <= 2 ? 2 : norm <= 5 ? 5 : 10) * mag;
        const lo   = Math.floor(min / step) * step;
        const hi   = Math.ceil(max / step) * step;
        const out  = [];
        for (let v = lo; v <= hi + step / 2; v += step) out.push(+v.toFixed(6));
        return out;
    }

    function fmtNum(v) {
        if (!num(v)) return '—';
        const r = Math.abs(v) >= 100 ? Math.round(v) : Math.round(v * 10) / 10;
        return String(r).replace('.', ',');
    }

    /** rgba() aus #rrggbb — fuer die Flaechenfuellung. */
    function alpha(hex, a) {
        const h = hex.replace('#', '');
        return 'rgba(' + parseInt(h.slice(0, 2), 16) + ',' + parseInt(h.slice(2, 4), 16)
             + ',' + parseInt(h.slice(4, 6), 16) + ',' + a + ')';
    }

    // ── Chart ──────────────────────────────────────────────────────

    function line(container, spec) {
        if (!container) return null;

        const series = (spec.series || []).filter(s => (s.points || []).some(p => num(p.y)));
        if (!series.length) {
            container.innerHTML = '<div class="kh-chart-empty">Keine Daten</div>';
            return null;
        }

        const thresholds = spec.thresholds || [];
        const xFormat    = spec.xFormat || (d => String(d));
        const tFormat    = spec.tFormat || xFormat;

        // Gemeinsame X-Achse: alle Zeitpunkte, sortiert und dedupliziert
        const stamps = [...new Set(
            series.flatMap(s => s.points.filter(p => num(p.y)).map(p => +p.t))
        )].sort((a, b) => a - b);

        const xMin = stamps[0];
        const xMax = stamps[stamps.length - 1];

        const ys = series.flatMap(s => s.points.map(p => p.y)).filter(num)
                   .concat(thresholds.map(t => t.value).filter(num));
        const ticks = niceTicks(
            spec.yMin !== undefined ? spec.yMin : Math.min(...ys),
            spec.yMax !== undefined ? spec.yMax : Math.max(...ys),
            4
        );
        const yLo = ticks[0];
        const yHi = ticks[ticks.length - 1];

        const width = Math.max(260, container.clientWidth || 520);
        const iw    = width  - PAD.left - PAD.right;
        const ih    = HEIGHT - PAD.top  - PAD.bottom;

        const sx = t => PAD.left + (xMax === xMin ? iw / 2 : (t - xMin) / (xMax - xMin) * iw);
        const sy = v => PAD.top  + (yHi === yLo ? ih / 2 : (yHi - v) / (yHi - yLo) * ih);

        container.textContent = '';
        const wrap = document.createElement('div');
        wrap.className = 'kh-chart';

        const svg = el('svg', {
            width, height: HEIGHT, viewBox: `0 0 ${width} ${HEIGHT}`,
            class: 'kh-chart__svg', role: 'img', tabindex: '0',
            'aria-label': spec.ariaLabel || 'Diagramm'
        });

        // ── Gitter + Y-Achse ───────────────────────────────────────
        ticks.forEach(v => {
            const y = sy(v);
            svg.appendChild(el('line', {
                x1: PAD.left, x2: PAD.left + iw, y1: y, y2: y, class: 'kh-chart__grid'
            }));
            const lbl = el('text', { x: PAD.left - 6, y: y + 3, class: 'kh-chart__ytick' });
            lbl.textContent = fmtNum(v);
            svg.appendChild(lbl);
        });

        // ── X-Achsenbeschriftung (max. 5, damit nichts kollidiert) ──
        const xCount = Math.min(5, stamps.length);
        for (let i = 0; i < xCount; i++) {
            const t = stamps[Math.round(i * (stamps.length - 1) / Math.max(1, xCount - 1))];
            const x = sx(t);
            const lbl = el('text', {
                x, y: HEIGHT - 6, class: 'kh-chart__xtick',
                'text-anchor': i === 0 ? 'start' : i === xCount - 1 ? 'end' : 'middle'
            });
            lbl.textContent = xFormat(new Date(t));
            svg.appendChild(lbl);
        }

        // ── Schwellenwerte ─────────────────────────────────────────
        // Beschriftung linksbuendig im Plot: rechts liegen die Endwert-Labels.
        thresholds.forEach(th => {
            if (!num(th.value) || th.value < yLo || th.value > yHi) return;
            const y = sy(th.value);
            svg.appendChild(el('line', {
                x1: PAD.left, x2: PAD.left + iw, y1: y, y2: y,
                class: 'kh-chart__threshold', stroke: th.color
            }));
            const lbl = el('text', {
                x: PAD.left + 3, y: y - 4, class: 'kh-chart__thlabel', 'text-anchor': 'start'
            });
            lbl.textContent = th.label;
            svg.appendChild(lbl);
        });

        // ── Serien ─────────────────────────────────────────────────
        const endLabels = [];   // Kandidaten fuer die direkten Endwert-Labels

        series.forEach(s => {
            const pts = s.points.filter(p => num(p.y)).sort((a, b) => a.t - b.t);
            if (!pts.length) return;

            const d = pts.map((p, i) => (i ? 'L' : 'M') + sx(+p.t) + ' ' + sy(p.y)).join(' ');

            if (s.area) {
                const base = sy(Math.max(yLo, 0));
                svg.appendChild(el('path', {
                    d: d + ' L' + sx(+pts[pts.length - 1].t) + ' ' + base
                         + ' L' + sx(+pts[0].t) + ' ' + base + ' Z',
                    fill: alpha(s.color, 0.10), stroke: 'none'
                }));
            }

            svg.appendChild(el('path', {
                d, fill: 'none', stroke: s.color, 'stroke-width': 2,
                'stroke-linejoin': 'round', 'stroke-linecap': 'round'
            }));

            // Endpunkt: Marker mit Ring in Flaechenfarbe
            const last = pts[pts.length - 1];
            svg.appendChild(el('circle', {
                cx: sx(+last.t), cy: sy(last.y), r: 4,
                fill: s.color, stroke: SURFACE, 'stroke-width': 2
            }));
            endLabels.push({ x: sx(+last.t), y: sy(last.y), text: fmtNum(last.y) });
        });

        // Direktes Label am Linienende — aber nur wo es kollisionsfrei passt.
        // Bei konvergierenden Linien uebernehmen Legende und Tooltip.
        endLabels.sort((a, b) => a.y - b.y);
        let lastY = -Infinity;
        endLabels.forEach(lb => {
            if (lb.y - lastY < 13) return;   // zu dicht → weglassen statt stapeln
            lastY = lb.y;
            const t = el('text', {
                x: lb.x + 8, y: lb.y + 3, class: 'kh-chart__endlabel', 'text-anchor': 'start'
            });
            t.textContent = lb.text;
            svg.appendChild(t);
        });

        wrap.appendChild(svg);

        // ── Hover-Layer: Fadenkreuz + Tooltip ──────────────────────
        const cross = el('line', { class: 'kh-chart__cross', y1: PAD.top, y2: PAD.top + ih });
        cross.style.display = 'none';
        svg.appendChild(cross);

        const dots = stamps.map(() => null);
        const dotG = el('g', {});
        svg.appendChild(dotG);

        const tip = document.createElement('div');
        tip.className = 'kh-chart__tip';
        tip.hidden = true;
        wrap.appendChild(tip);

        let active = -1;

        function nearestIndex(px) {
            let best = 0, bestD = Infinity;
            stamps.forEach((t, i) => {
                const d = Math.abs(sx(t) - px);
                if (d < bestD) { bestD = d; best = i; }
            });
            return best;
        }

        function show(i) {
            if (i < 0 || i >= stamps.length) return;
            active = i;
            const t = stamps[i];
            const x = sx(t);

            cross.setAttribute('x1', x);
            cross.setAttribute('x2', x);
            cross.style.display = '';

            dotG.textContent = '';
            tip.textContent  = '';

            const head = document.createElement('div');
            head.className = 'kh-chart__tip-head';
            head.textContent = tFormat(new Date(t));
            tip.appendChild(head);

            series.forEach(s => {
                const p = s.points.find(q => +q.t === t && num(q.y));
                if (!p) return;

                dotG.appendChild(el('circle', {
                    cx: x, cy: sy(p.y), r: 4,
                    fill: s.color, stroke: SURFACE, 'stroke-width': 2
                }));

                const row = document.createElement('div');
                row.className = 'kh-chart__tip-row';

                const key = document.createElement('span');
                key.className = 'kh-chart__tip-key';
                key.style.background = s.color;
                row.appendChild(key);

                // Wert fuehrt, Name folgt
                const val = document.createElement('span');
                val.className = 'kh-chart__tip-val';
                val.textContent = fmtNum(p.y) + ' ' + (s.unit || spec.unit || '');
                row.appendChild(val);

                const nm = document.createElement('span');
                nm.className = 'kh-chart__tip-name';
                nm.textContent = s.label;          // untrusted → textContent
                row.appendChild(nm);

                tip.appendChild(row);
            });

            tip.hidden = false;
            // Tooltip innerhalb des Charts halten
            const tw = tip.offsetWidth || 120;
            tip.style.left = Math.min(Math.max(4, x - tw / 2), width - tw - 4) + 'px';
        }

        function hide() {
            active = -1;
            cross.style.display = 'none';
            dotG.textContent = '';
            tip.hidden = true;
        }

        svg.addEventListener('pointermove', e => {
            const r = svg.getBoundingClientRect();
            show(nearestIndex((e.clientX - r.left) * (width / r.width)));
        });
        svg.addEventListener('pointerleave', hide);
        svg.addEventListener('blur', hide);
        svg.addEventListener('focus', () => show(stamps.length - 1));
        svg.addEventListener('keydown', e => {
            if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
                e.preventDefault();
                const start = active < 0 ? stamps.length - 1 : active;
                show(Math.min(stamps.length - 1, Math.max(0, start + (e.key === 'ArrowRight' ? 1 : -1))));
            } else if (e.key === 'Escape') {
                hide();
            }
        });

        container.appendChild(wrap);

        // ── Legende (ab 2 Serien) ──────────────────────────────────
        if (series.length > 1) {
            const leg = document.createElement('div');
            leg.className = 'kh-chart__legend';
            series.forEach(s => {
                const item = document.createElement('span');
                item.className = 'kh-chart__legend-item';
                const key = document.createElement('span');
                key.className = 'kh-chart__legend-key';
                key.style.background = s.color;
                item.appendChild(key);
                const txt = document.createElement('span');
                txt.textContent = s.label;
                item.appendChild(txt);
                leg.appendChild(item);
            });
            container.appendChild(leg);
        }

        // ── Tabellenansicht (nichts ist nur per Hover erreichbar) ──
        if (spec.table !== false) {
            const det = document.createElement('details');
            det.className = 'kh-chart__table';

            const sum = document.createElement('summary');
            sum.textContent = 'Werte als Tabelle';
            det.appendChild(sum);

            const tbl  = document.createElement('table');
            const thead = document.createElement('thead');
            const hr    = document.createElement('tr');
            [''].concat(series.map(s => s.label)).forEach(h => {
                const th = document.createElement('th');
                th.textContent = h;
                hr.appendChild(th);
            });
            thead.appendChild(hr);
            tbl.appendChild(thead);

            const tb = document.createElement('tbody');
            stamps.forEach(t => {
                const tr = document.createElement('tr');
                const td0 = document.createElement('td');
                td0.textContent = tFormat(new Date(t));
                tr.appendChild(td0);
                series.forEach(s => {
                    const p  = s.points.find(q => +q.t === t && num(q.y));
                    const td = document.createElement('td');
                    td.textContent = p ? fmtNum(p.y) + ' ' + (s.unit || spec.unit || '') : '—';
                    tr.appendChild(td);
                });
                tb.appendChild(tr);
            });
            tbl.appendChild(tb);
            det.appendChild(tbl);
            container.appendChild(det);
        }

        return { redraw: () => line(container, spec) };
    }

    KH.chart = { line };

})();
