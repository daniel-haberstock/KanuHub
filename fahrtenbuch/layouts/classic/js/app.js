/**
 * Fahrtenbuch – App-Initialisierung
 * Lädt alle Module: ui.js, autocomplete.js, boats.js, crew.js, trips.js,
 * reservations.js, modals.js, events.js, weather.js, statistics.js
 */

$(document).ready(function() {
    // Header-Uhr (Datum + Sekundengenaue Zeit)
    startHeaderClock();

    // Systemmeldungen & Bootslisten laden
    loadSystemMessages();
    loadBoatLists();
    loadReferenceData();

    // Events/Termine laden (REDAXO + lokale Events)
    if (typeof initEvents === 'function') {
        initEvents();
    }

    // Auto-Refresh alle 30 Sekunden
    setInterval(loadBoatLists, 30000);

    // Boot-Suche
    $('#boat-search').on('input', function() {
        const searchTerm = $(this).val().toLowerCase();

        if (searchTerm === '') {
            $('.boat-item, .boat-group-header').show();
        } else {
            $('.boat-item').each(function() {
                const boatName = $(this).find('.boat-name').text().toLowerCase();
                const boatType = $(this).find('.boat-info').text().toLowerCase();

                if (boatName.includes(searchTerm) || boatType.includes(searchTerm)) {
                    $(this).show();
                } else {
                    $(this).hide();
                }
            });

            $('.boat-group-header').each(function() {
                const $header = $(this);
                const $visibleBoats = $header.nextUntil('.boat-group-header', '.boat-item:visible');

                if ($visibleBoats.length > 0) {
                    $header.show();
                } else {
                    $header.hide();
                }
            });
        }
    });

    // Inaktivitäts-Timer
    resetInactivityTimer();

    let lastReset = 0;
    $(document).on('mousemove keypress scroll touchstart click', function() {
        const now = Date.now();
        if (now - lastReset > 1000) {
            resetInactivityTimer();
            lastReset = now;
        }
    });

    // Button Event-Handler
    $('#btn-new-trip').click(function() { openNewTripModal(); });
    $('#btn-reserve-boat').click(function() { openReserveBoatModal(); });
    $('#btn-add-backlog').click(function() { openNewTripModal(true); });
    $('#btn-weather').click(function() { openWeatherAndStormModal(); });
    // jQuery-Binding als Backup neben inline onclick (gegen Cache-Probleme).
    // .off vorab, damit kein doppeltes Feuern wenn das Binding doch durchläuft.
    $('#btn-join-trip').off('click.khJoin').on('click.khJoin', function(e) {
        // Wenn inline-onclick schon abgefeuert hat, kann das hier auch noch ein
        // zweites mal kommen — Bootstrap.Modal verträgt mehrfaches .show() aber gut.
        if (typeof openJoinTripModal === 'function') {
            openJoinTripModal();
        }
    });

    // Modal Event-Handler
    setupModalHandlers();
});

function startHeaderClock() {
    const $root = $('#header-clock');
    if (!$root.length) return;
    const $date = $root.find('.header-clock-date');
    const $time = $root.find('.header-clock-time');
    const weekdays = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
    const pad = n => String(n).padStart(2, '0');

    function tick() {
        const d = new Date();
        $date.text(`${weekdays[d.getDay()]}, ${pad(d.getDate())}.${pad(d.getMonth() + 1)}.${d.getFullYear()}`);
        $time.text(`${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`);
    }
    tick();
    // Auf naechste volle Sekunde synchronisieren, dann sekundlich tickern
    setTimeout(() => { tick(); setInterval(tick, 1000); }, 1000 - (Date.now() % 1000));
}
