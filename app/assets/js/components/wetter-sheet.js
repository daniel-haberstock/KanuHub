/**
 * Wetter-Sheet: Pegel und Wassertemperatur mit Verlauf, Wind (aktuell + Vorhersage
 * heute/morgen) — wie das Wetter-Modal im Fahrtenbuch (assets/js/wetter.js).
 *   openWetterSheet(data)   data = Antwort von /proxy/fahrtenbuch.php?resource=wetter
 */
import { openSheet, esc } from './sheet.js';
import { lineChart } from './chart.js';

// Schwellen wie im Fahrtenbuch (config.php: WEATHER_WIND_WARN / _DANGER / _PEGEL_LOW)
const SCHWELLE = { windWarn: 25, windDanger: 35, pegelLow: 290 };

// Farben wie im Fahrtenbuch-Modal: Blau-Rampe Wind/Böen, Teal Wasser, Status für Schwellen
const C = { wind: '#0369A1', gust: '#38BDF8', water: '#0891B2', pegel: '#0369A1', warn: '#B45309', danger: '#B91C1C' };
const WEEKDAY = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];

function windDir(deg) {
  if (deg === null || deg === undefined) return '';
  return ['N', 'NO', 'O', 'SO', 'S', 'SW', 'W', 'NW'][Math.round(deg / 45) % 8];
}
function windArrow(deg) {
  if (deg === null || deg === undefined) return '';
  return ['↓', '↙', '←', '↖', '↑', '↗', '→', '↘'][Math.round(deg / 45) % 8];
}
function windBft(kmh) {
  if (kmh === null || kmh === undefined) return '';
  const t = [1, 6, 12, 20, 29, 39, 50, 62, 75, 89, 103, 117];
  for (let i = 0; i < t.length; i++) if (kmh < t[i]) return i + ' Bft';
  return '12 Bft';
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
const zahl = (v, stellen = 0) => (v === null || v === undefined || v === '') ? '—'
  : Number(v).toLocaleString('de-DE', { minimumFractionDigits: stellen, maximumFractionDigits: stellen });

export function openWetterSheet(data) {
  const wind = data?.wind, pegel = data?.pegel, wasser = data?.watertemp;
  let body = '';

  // Reihenfolge: Pegel, Wassertemperatur, Wind
  if (pegel) {
    body += `
      <div class="wx-section">
        <div class="wx-title">🌊 Pegel${pegel.name ? ' · ' + esc(pegel.name) : ''}</div>
        <div class="wx-now"><span class="wx-val">${zahl(pegel.current_cm)} <span class="wx-unit">cm</span></span></div>
        <div id="wx-chart-pegel"></div>
      </div>`;
  }
  if (wasser) {
    body += `
      <div class="wx-section">
        <div class="wx-title">🌡 Wassertemperatur</div>
        <div class="wx-now"><span class="wx-val">${zahl(wasser.current, 1)} <span class="wx-unit">°C</span></span></div>
        <div id="wx-chart-wasser"></div>
      </div>`;
  }
  if (wind) {
    const c = wind.current || {};
    body += `
      <div class="wx-section">
        <div class="wx-title">🌬 Wind aktuell</div>
        <div class="wx-now">
          <span class="wx-val">${zahl(c.windspeed)} <span class="wx-unit">km/h</span></span>
          <span class="wx-meta">
            ${c.winddirection != null ? `<span>${windArrow(c.winddirection)} ${windDir(c.winddirection)}</span>` : ''}
            ${c.windgusts != null ? `<span>Böen ${zahl(c.windgusts)} km/h</span>` : ''}
            ${c.temp != null ? `<span>${zahl(c.temp)} °C Luft</span>` : ''}
            ${c.windcode != null && wmoLabel(c.windcode) ? `<span>${wmoLabel(c.windcode)}</span>` : ''}
            <span>${windBft(c.windspeed)}</span>
          </span>
        </div>
        <div id="wx-chart-wind"></div>
      </div>`;
  }
  if (!body) body = '<div style="color:var(--ink3);text-align:center;padding:24px 0">Keine Wetterdaten verfügbar.</div>';

  const sh = openSheet({ title: 'Wetter & Wasser', sub: 'Pegel, Wassertemperatur und Wind', body });

  // Diagramme erst zeichnen, wenn das Sheet im DOM ist (Breite messbar)
  requestAnimationFrame(() => {
    const host = id => sh.el.querySelector('#' + id);

    // Wind: Mittelwind + Böen von jetzt bis Ende des Folgetags
    const fc = wind?.forecast || [];
    if (host('wx-chart-wind') && fc.length > 1) {
      const bis = new Date(); bis.setDate(bis.getDate() + 1); bis.setHours(23, 59, 59, 999);
      const pts = fc.map(r => ({ t: new Date(r.time).getTime(), r })).filter(p => isFinite(p.t) && p.t <= bis.getTime());
      lineChart(host('wx-chart-wind'), {
        unit: 'km/h', yMin: 0, table: false,
        ariaLabel: 'Windvorhersage für heute und morgen in km/h',
        series: [
          { label: 'Wind', color: C.wind, unit: 'km/h', area: true, points: pts.map(p => ({ t: p.t, y: p.r.speed })) },
          { label: 'Böen', color: C.gust, unit: 'km/h', points: pts.map(p => ({ t: p.t, y: p.r.gust })) },
        ],
        thresholds: [
          { value: SCHWELLE.windWarn,   label: 'Warnung', color: C.warn },
          { value: SCHWELLE.windDanger, label: 'Gefahr',  color: C.danger },
        ],
        // Wochentag mit auf die Achse — über zwei Tage wäre die Uhrzeit allein mehrdeutig
        xFormat: d => WEEKDAY[d.getDay()] + ' ' + d.getHours() + ' Uhr',
        tFormat: d => WEEKDAY[d.getDay()] + ' ' + d.toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' }),
      });
    } else host('wx-chart-wind')?.remove();

    verlauf(host('wx-chart-wasser'), wasser?.history, {
      unit: '°C', color: C.water, label: 'Wassertemperatur', ariaLabel: 'Verlauf der Wassertemperatur in Grad Celsius',
    });
    verlauf(host('wx-chart-pegel'), pegel?.history, {
      unit: 'cm', color: C.pegel, label: 'Pegel', ariaLabel: 'Verlauf des Pegelstands in Zentimetern',
      thresholds: [{ value: SCHWELLE.pegelLow, label: 'Niedrig', color: C.warn }],
    });
  });
  return sh;
}

/** History-Array [{date, value}] (neueste zuerst) als Verlaufsdiagramm */
function verlauf(host, history, opt) {
  if (!host) return;
  const pts = (history || [])
    .map(r => ({ t: new Date(r.date + 'T12:00:00').getTime(), y: Number(r.value) }))
    .filter(p => isFinite(p.t) && isFinite(p.y))
    .sort((a, b) => a.t - b.t);
  if (pts.length < 2) { host.remove(); return; }
  lineChart(host, {
    unit: opt.unit, ariaLabel: opt.ariaLabel, thresholds: opt.thresholds,
    series: [{ label: opt.label, color: opt.color, unit: opt.unit, area: true, points: pts }],
    xFormat: d => d.toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit' }),
    tFormat: d => WEEKDAY[d.getDay()] + ' ' + d.toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit' }),
  });
}
