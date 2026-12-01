/**
 * Kanuhub Fahrtenbuch Beta — wetter.js
 * Lädt Wind, Pegel, Wassertemperatur und füllt Header + Wetter-Modal.
 */
(function () {
    'use strict';

    let _lastData = null;

    // ── Hilfsfunktionen ────────────────────────────────────────────

    function windDir(deg) {
        if (deg === null || deg === undefined) return '';
        const dirs = ['N','NO','O','SO','S','SW','W','NW'];
        return dirs[Math.round(deg / 45) % 8];
    }

    function windArrow(deg) {
        if (deg === null || deg === undefined) return '';
        // Pfeil zeigt in Windrichtung (woher der Wind kommt → umdrehen für "geht nach")
        const arrows = ['↓','↙','←','↖','↑','↗','→','↘'];
        return arrows[Math.round(deg / 45) % 8];
    }

    function windBft(kmh) {
        if (kmh === null) return '';
        const t = [1,6,12,20,29,39,50,62,75,89,103,117];
        for (let i = 0; i < t.length; i++) if (kmh < t[i]) return i + ' Bft';
        return '12 Bft';
    }

    function windLabel(kmh) {
        if (kmh === null) return '—';
        if (kmh < 1)  return 'Windstill';
        if (kmh < 12) return 'Leicht';
        if (kmh < 29) return 'Mäßig';
        if (kmh < 50) return 'Frisch';
        if (kmh < 75) return 'Stark';
        return 'Sturm';
    }

    // WMO Weather Interpretation Codes → Bootstrap Icon + Label
    function wmoIcon(code) {
        if (code === null || code === undefined) return 'bi-cloud';
        if (code === 0)        return 'bi-sun';
        if (code <= 2)         return 'bi-cloud-sun';
        if (code === 3)        return 'bi-clouds';
        if (code <= 48)        return 'bi-cloud-fog';
        if (code <= 55)        return 'bi-cloud-drizzle';
        if (code <= 65)        return 'bi-cloud-rain';
        if (code <= 77)        return 'bi-snow';
        if (code <= 82)        return 'bi-cloud-rain-heavy';
        if (code <= 86)        return 'bi-cloud-snow';
        if (code >= 95)        return 'bi-lightning';
        return 'bi-cloud';
    }

    function wmoLabel(code) {
        if (code === null || code === undefined) return '';
        if (code === 0)  return 'Sonnig';
        if (code <= 2)   return 'Heiter';
        if (code === 3)  return 'Bewölkt';
        if (code <= 48)  return 'Nebel';
        if (code <= 55)  return 'Nieselregen';
        if (code <= 65)  return 'Regen';
        if (code <= 77)  return 'Schnee';
        if (code <= 82)  return 'Schauer';
        if (code <= 86)  return 'Schneeschauer';
        if (code >= 95)  return 'Gewitter';
        return '';
    }

    // ── Header befüllen ────────────────────────────────────────────

    function setIconColor(id, cls) {
        const el = document.getElementById(id);
        if (!el) return;
        el.classList.remove('kh-wi--green', 'kh-wi--blue', 'kh-wi--orange', 'kh-wi--red');
        if (cls) el.classList.add(cls);
    }

    function updateHeader(data) {
        const wind      = data?.wind;
        const pegel     = data?.pegel;
        const watertemp = data?.watertemp;
        const cfg       = KH.weatherConfig || {};

        const iconEl  = document.getElementById('weatherIcon');
        const tempEl  = document.getElementById('weatherTemp');
        const condEl  = document.getElementById('weatherCond');
        const windEl  = document.getElementById('weatherWind');
        const waterEl = document.getElementById('weatherWater');
        const pegelEl = document.getElementById('weatherPegel');

        if (wind?.current) {
            const spd   = wind.current.windspeed;
            const dir   = wind.current.winddirection;
            const tmp   = wind.current.temp;
            const wcode = wind.current.windcode ?? null;

            if (iconEl) {
                iconEl.className = 'bi ' + wmoIcon(wcode) + ' kh-weather__icon';
            }
            if (tempEl && tmp !== null && tmp !== undefined)
                tempEl.textContent = Math.round(tmp) + '°C';
            if (condEl) {
                const lbl = wmoLabel(wcode);
                condEl.textContent = lbl || windLabel(spd);
            }
            if (windEl && spd !== null)
                windEl.textContent = (dir !== null ? windArrow(dir) + ' ' : '') + Math.round(spd) + ' km/h';

            if (spd !== null) {
                const warn   = cfg.windWarn   ?? 25;
                const danger = cfg.windDanger ?? 35;
                setIconColor('weatherWindIcon',
                    spd < warn   ? 'kh-wi--green' :
                    spd < danger ? 'kh-wi--orange' : 'kh-wi--red');
            }
        }

        if (watertemp?.current !== null && watertemp?.current !== undefined && waterEl) {
            const val = watertemp.current;
            waterEl.textContent = String(val).replace('.', ',') + ' °C';
            setIconColor('weatherWaterIcon',
                val < (cfg.watertempWarm ?? 17) ? 'kh-wi--blue' : 'kh-wi--green');
        }

        if (pegel?.current_cm !== null && pegel?.current_cm !== undefined && pegelEl) {
            const val = pegel.current_cm;
            pegelEl.textContent = val + ' cm';
            setIconColor('weatherPegelIcon',
                val < (cfg.pegelLow ?? 290) ? 'kh-wi--orange' : 'kh-wi--green');
        }
    }

    // ── Modal befüllen ─────────────────────────────────────────────

    function renderModal(data) {
        const body = document.getElementById('wetterBody');
        if (!body) return;

        const wind      = data?.wind;
        const pegel     = data?.pegel;
        const watertemp = data?.watertemp;

        let html = '';

        // ── Wind + Vorschau ──────────────────────────────────────
        if (wind) {
            const cur = wind.current;
            const spd = cur?.windspeed;
            const dir = cur?.winddirection;
            const gst = cur?.windgusts;
            const tmp = cur?.temp;

            html += `
            <div class="kh-weather-section">
                <div class="kh-weather-section__title"><i class="bi bi-wind"></i> Wind aktuell</div>
                <div class="kh-weather-current-row">
                    <div class="kh-weather-current-val">${spd !== null ? Math.round(spd) : '—'} <span class="kh-weather-unit">km/h</span></div>
                    <div class="kh-weather-current-meta">
                        ${dir !== null ? '<span>' + windArrow(dir) + ' ' + windDir(dir) + '</span>' : ''}
                        ${gst !== null && gst !== undefined ? '<span>Böen ' + Math.round(gst) + ' km/h</span>' : ''}
                        ${tmp !== null && tmp !== undefined ? '<span>' + Math.round(tmp) + '°C Luft</span>' : ''}
                        <span>${windBft(spd)}</span>
                    </div>
                </div>`;

            // Vorhersage heute + morgen als Diagramm
            html += `<div class="kh-chart-host" id="chartWind"></div>`;
            html += `</div>`;
        }

        // ── Wassertemperatur ─────────────────────────────────────
        if (watertemp) {
            html += `
            <div class="kh-weather-section">
                <div class="kh-weather-section__title"><i class="bi bi-thermometer-half"></i> Wassertemperatur</div>
                <div class="kh-weather-current-row">
                    <div class="kh-weather-current-val">${watertemp.current !== null ? String(watertemp.current).replace('.', ',') : '—'} <span class="kh-weather-unit">°C</span></div>
                </div>
                <div class="kh-chart-host" id="chartWatertemp"></div>
            </div>`;
        }

        // ── Pegel ────────────────────────────────────────────────
        if (pegel) {
            html += `
            <div class="kh-weather-section">
                <div class="kh-weather-section__title"><i class="bi bi-water"></i> Pegel</div>
                <div class="kh-weather-current-row">
                    <div class="kh-weather-current-val">${pegel.current_cm !== null ? pegel.current_cm : '—'} <span class="kh-weather-unit">cm ü.A.</span></div>
                </div>
                <div class="kh-chart-host" id="chartPegel"></div>
            </div>`;
        }

        if (!html) {
            html = '<div class="kh-sp-empty">Keine Wetterdaten verfügbar</div>';
        }

        body.innerHTML = html;
        renderCharts(data);
    }

    // ── Diagramme ──────────────────────────────────────────────────

    // Serienfarben: eine Blau-Rampe fuer Wind/Boeen (gleicher Farbton,
    // zwei Helligkeitsstufen — Identitaet kommt zusaetzlich aus Legende und
    // Tooltip), Teal fuer die Wassertemperatur. Schwellen tragen Statusfarben.
    const C = {
        wind:  '#0369A1',
        gust:  '#38BDF8',
        water: '#0891B2',
        pegel: '#0369A1',
        warn:  '#B45309',
        danger:'#B91C1C',
    };

    const WEEKDAY = ['So','Mo','Di','Mi','Do','Fr','Sa'];

    function renderCharts(data) {
        if (!window.KH?.chart) return;
        const cfg = KH.weatherConfig || {};

        // ── Wind: Mittelwind + Boeen, heute und morgen ────────────
        const host = document.getElementById('chartWind');
        const fc   = data?.wind?.forecast || [];
        if (host && fc.length > 1) {
            // Fenster: ab jetzt bis Ende des Folgetags
            const until = new Date();
            until.setDate(until.getDate() + 1);
            until.setHours(23, 59, 59, 999);

            const pts = fc.map(r => ({ t: new Date(r.time).getTime(), r }))
                          .filter(p => isFinite(p.t) && p.t <= until.getTime());

            KH.chart.line(host, {
                unit: 'km/h',
                ariaLabel: 'Windvorhersage für heute und morgen in km/h',
                yMin: 0,
                table: false,
                series: [
                    { label: 'Wind', color: C.wind, unit: 'km/h', area: true,
                      points: pts.map(p => ({ t: p.t, y: p.r.speed })) },
                    { label: 'Böen', color: C.gust, unit: 'km/h',
                      points: pts.map(p => ({ t: p.t, y: p.r.gust })) },
                ],
                thresholds: [
                    { value: cfg.windWarn   ?? 25, label: 'Warnung', color: C.warn },
                    { value: cfg.windDanger ?? 35, label: 'Gefahr',  color: C.danger },
                ],
                // Wochentag mit auf die Achse — ueber zwei Tage waere eine
                // reine Uhrzeit mehrdeutig.
                xFormat: d => WEEKDAY[d.getDay()] + ' ' + d.getHours() + ' Uhr',
                tFormat: d => WEEKDAY[d.getDay()] + ' '
                            + d.toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' }),
            });
        }

        // ── Wassertemperatur: Verlauf ─────────────────────────────
        drawHistory('chartWatertemp', data?.watertemp?.history, {
            unit: '°C', color: C.water, label: 'Wassertemperatur',
            ariaLabel: 'Verlauf der Wassertemperatur in Grad Celsius',
        });

        // ── Pegel: Verlauf, mit Niedrigwasser-Schwelle ────────────
        drawHistory('chartPegel', data?.pegel?.history, {
            unit: 'cm', color: C.pegel, label: 'Pegel',
            ariaLabel: 'Verlauf des Pegelstands in Zentimetern',
            thresholds: [{ value: cfg.pegelLow ?? 290, label: 'Niedrig', color: C.warn }],
        });
    }

    /** History-Arrays ([{date,value}], neueste zuerst) als Verlaufschart. */
    function drawHistory(hostId, history, opt) {
        const host = document.getElementById(hostId);
        if (!host) return;

        const pts = (history || [])
            .map(r => ({ t: new Date(r.date + 'T12:00:00').getTime(), y: Number(r.value) }))
            .filter(p => isFinite(p.t) && isFinite(p.y))
            .sort((a, b) => a.t - b.t);

        if (pts.length < 2) { host.remove(); return; }

        KH.chart.line(host, {
            unit: opt.unit,
            ariaLabel: opt.ariaLabel,
            thresholds: opt.thresholds,
            series: [{ label: opt.label, color: opt.color, unit: opt.unit, area: true, points: pts }],
            xFormat: d => d.toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit' }),
            tFormat: d => WEEKDAY[d.getDay()] + ' '
                        + d.toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit' }),
        });
    }

    // ── Open-Meteo client-seitig fetchen ──────────────────────────

    async function fetchWindLive(lat, lon) {
        const url = 'https://api.open-meteo.com/v1/forecast'
            + '?latitude='  + encodeURIComponent(lat)
            + '&longitude=' + encodeURIComponent(lon)
            + '&current_weather=true'
            + '&hourly=windspeed_10m,winddirection_10m,windgusts_10m,temperature_2m,weathercode'
            + '&forecast_days=2&timezone=Europe%2FBerlin';

        const res  = await fetch(url);
        if (!res.ok) return null;
        const om   = await res.json();
        if (!om.current_weather || !om.hourly) return null;

        const cw     = om.current_weather;
        const times  = om.hourly.time              || [];
        const speeds = om.hourly.windspeed_10m     || [];
        const dirs   = om.hourly.winddirection_10m || [];
        const gusts  = om.hourly.windgusts_10m     || [];
        const temps  = om.hourly.temperature_2m    || [];
        const wcodes = om.hourly.weathercode       || [];

        // 48 Stunden = heute + Folgetag (forecast_days=2 liefert genau das)
        const nowMs   = Date.now();
        const forecast = [];
        for (let i = 0; i < times.length && forecast.length < 48; i++) {
            if (new Date(times[i]).getTime() < nowMs - 1800000) continue;
            forecast.push({ time: times[i], speed: speeds[i] ?? null,
                            dir: dirs[i] ?? null, gust: gusts[i] ?? null,
                            temp: temps[i] ?? null, wcode: wcodes[i] ?? null });
        }

        return {
            temp: cw.temperature ?? null, windspeed: cw.windspeed ?? null,
            winddirection: cw.winddirection ?? null, windcode: cw.weathercode ?? null,
            forecast,
        };
    }

    async function maybeRefreshWind(currentData) {
        // Nur fetchen wenn letzter Wind-Eintrag älter als 4h (= max. 6×/Tag)
        const lastUpdated = currentData?.wind?.updated;
        if (lastUpdated) {
            const ageH = (Date.now() - new Date(lastUpdated).getTime()) / 3600000;
            if (ageH < 4) return currentData;
        }

        const cfg = KH.weatherConfig || {};
        const lat = cfg.lat || '47.67';
        const lon = cfg.lon || '9.17';

        try {
            const wind = await fetchWindLive(lat, lon);
            if (!wind) return currentData;

            // In DB speichern
            const form = new FormData();
            form.append('type', 'wind');
            form.append('data', JSON.stringify(wind));
            const saveRes = await fetch(KH.apiBase + '/weather/save.php',
                                        { method: 'POST', body: form });
            const saved = await saveRes.json();

            if (saved.skipped) return currentData;

            // Lokales Objekt mit frischen Werten zurückgeben
            return {
                ...currentData,
                wind: { updated: new Date().toISOString(), current: wind, forecast: wind.forecast },
            };
        } catch (e) { return currentData; }
    }

    // ── Laden ──────────────────────────────────────────────────────

    async function loadWeather() {
        try {
            let data = await KH.api('/weather/data.php');
            data     = await maybeRefreshWind(data);
            _lastData = data;
            updateHeader(data);
        } catch (e) { /* silent */ }
    }

    // ── Init ───────────────────────────────────────────────────────

    document.addEventListener('DOMContentLoaded', () => {
        loadWeather();

        // Header-Strip klickbar → Modal öffnen + befüllen
        const strip = document.getElementById('headerWeather');
        if (strip) {
            strip.style.cursor = 'pointer';
            strip.addEventListener('click', () => {
                if (_lastData) renderModal(_lastData);
                KH.openModal('wetterModal');
            });
        }

        // Charts brauchen die echte Breite — im verborgenen Modal ist
        // clientWidth 0. Deshalb nach dem Einblenden und bei Resize neu zeichnen.
        const modal = document.getElementById('wetterModal');
        if (modal) {
            modal.addEventListener('shown.bs.modal', () => {
                if (_lastData) renderCharts(_lastData);
            });

            let resizeTimer = null;
            window.addEventListener('resize', () => {
                if (!modal.classList.contains('show') || !_lastData) return;
                clearTimeout(resizeTimer);
                resizeTimer = setTimeout(() => renderCharts(_lastData), 150);
            });
        }
    });

    document.addEventListener('kh:poll', loadWeather);

})();
