/**
 * Laufende Fahrten nach gemeinsamer Ausfahrt (trip_groups) bündeln — für Startseite
 * und "Auf dem Wasser". Fahrten kommen aus /api/fahrt/auf_dem_wasser.php.
 *
 *   gruppiere(fahrten)  → [{ typ: 'gruppe', id, name, fahrten, since, since_ts, mine, can_join }
 *                          | { typ: 'solo', fahrt }]   (Reihenfolge wie geliefert, neueste zuerst)
 *   anschliessen(eintrag) → Wizard "Fahrt anschließen" mit diesem Ziel öffnen
 *   gruppenTitel(name, strecke) → Anzeigename einer Ausfahrt
 */
import { navigate } from '../router.js';

/**
 * Automatisch vergebene Namen ("Gemeinsame Ausfahrt 18.10.") sagen am Wasser wenig —
 * dann die Strecke zeigen. Eigene Namen (z.B. aus einem Termin) bleiben. Nur Anzeige,
 * im Fahrtenbuch bleibt der Name unverändert.
 */
export function gruppenTitel(name, strecke) {
  const auto = !name || /^Gemeinsame Ausfahrt/i.test(name);
  return auto && strecke ? strecke : (name || 'Gemeinsame Ausfahrt');
}

export function gruppiere(fahrten) {
  const out = [], gruppen = new Map();
  for (const f of fahrten) {
    if (!f.group_id) { out.push({ typ: 'solo', fahrt: f }); continue; }
    let g = gruppen.get(f.group_id);
    if (!g) {
      g = { typ: 'gruppe', id: f.group_id, name: f.group_name || 'Gemeinsame Ausfahrt', fahrten: [] };
      gruppen.set(f.group_id, g);
      out.push(g);
    }
    g.fahrten.push(f);
  }
  for (const g of gruppen.values()) {
    const erste = g.fahrten.reduce((a, b) => (a.since_ts <= b.since_ts ? a : b));
    g.since = erste.since;
    g.since_ts = erste.since_ts;
    g.mine = g.fahrten.some(f => f.mine);
    g.can_join = !g.mine && g.fahrten.some(f => f.can_join);
    g.route_label = g.fahrten.find(f => f.route_label)?.route_label || null;
    g.name = gruppenTitel(g.name, g.route_label);
  }
  return out;
}

/** Alle Namen einer Gruppe (Vornamen), z.B. "Detlef, Martin, Udo" */
export function gruppenNamen(g) {
  return g.fahrten.flatMap(f => f.crew.map(c => c.name.split(' ')[0])).join(', ');
}

export function anschliessen(eintrag) {
  const join = eintrag.typ === 'gruppe'
    ? { group_id: eintrag.id, label: eintrag.name, crew: gruppenNamen(eintrag), since: eintrag.since, route_label: eintrag.route_label }
    : { trip_id: eintrag.fahrt.trip_id, label: 'Fahrt mit ' + (eintrag.fahrt.crew.map(c => c.name).join(', ') || eintrag.fahrt.boat),
        crew: eintrag.fahrt.boat, since: eintrag.fahrt.since, route_label: eintrag.fahrt.route_label };
  try { sessionStorage.setItem('kh_wizard_prefill', JSON.stringify({ join })); } catch {}
  navigate('/fahrt-starten');
}
