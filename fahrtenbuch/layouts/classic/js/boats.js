/**
 * Fahrtenbuch – Bootslisten laden & anzeigen
 */

function getBoatTypeImage(boatType) {
    if (!boatType) return '';
    var type = boatType.toLowerCase();
    if (type.indexOf('sup') !== -1 || type.indexOf('stand up') !== -1) {
        return '/assets/images/boot_sup.png';
    }
    if (type.indexOf('canadier') !== -1 || type.indexOf('kanadier') !== -1 || type.indexOf('kanu') !== -1) {
        return '/assets/images/boot_canadier.png';
    }
    // Kajak-artige Typen (Seekajak, Tourenkajak, Rennkajak, Faltboot, Modul-Kajak, Packraft, Surf Ski, Outrigger, etc.)
    if (type.indexOf('kajak') !== -1 || type.indexOf('kayak') !== -1
        || type.indexOf('faltboot') !== -1 || type.indexOf('packraft') !== -1
        || type.indexOf('surf ski') !== -1 || type.indexOf('outrigger') !== -1) {
        return '/assets/images/boot_kajak.png';
    }
    return '/assets/images/boot_kajak.png';
}

function loadBoatLists() {
    loadAvailableBoats();
    loadBoatsOnTrip();
    loadDamagedBoats();
    loadReservedBoats();
}

function loadAvailableBoats() {
    $.ajax({
        url: window.APP_BASE_PATH + '/api/boats/available.php',
        method: 'GET',
        dataType: 'json',
        success: function(data) {
            let html = '';
            if (data.boats && data.boats.length > 0) {
                window.availableBoatsData = data.boats;

                // Autocomplete-Daten ebenfalls aktuell halten (wird sonst erst in openNewTripModal gesetzt)
                window.khAcData = window.khAcData || {};
                window.khAcData.boats = data.boats.map(function(boat) {
                    return {
                        text: boat.boat_name,
                        id: boat.id,
                        seats: boat.seats,
                        boat_type: boat.boat_type,
                        note_start: boat.note_start || '',
                        note_end: boat.note_end || '',
                        search: boat.boat_name.toLowerCase()
                    };
                });

                const prefix = window.FahrtenbuchConfig ? window.FahrtenbuchConfig.clubBoatPrefix : 'KH';
                const trailers = [];
                const normalBoats = [];

                data.boats.forEach(function(boat) {
                    if (boat.boat_type === 'Anhänger') {
                        trailers.push(boat);
                    } else {
                        normalBoats.push(boat);
                    }
                });

                const boatsBySeats = {};
                normalBoats.forEach(function(boat) {
                    if (!boatsBySeats[boat.seats]) boatsBySeats[boat.seats] = [];
                    boatsBySeats[boat.seats].push(boat);
                });

                const sortedSeats = Object.keys(boatsBySeats).sort((a, b) => parseInt(a) - parseInt(b));

                sortedSeats.forEach(function(seats) {
                    html += `<div class="boat-group-header">${seats} Sitzplatz${seats > 1 ? 'e' : ''}</div>`;
                    boatsBySeats[seats].forEach(function(boat) {
                        const isClub = boat.boat_name.startsWith(prefix);
                        const videoUrl = boat.video_url || '';
                        const noteStart = (boat.note_start || '').replace(/"/g, '&quot;');
                        const noteEnd = (boat.note_end || '').replace(/"/g, '&quot;');
                        var boatImg = boat.boat_icon_url || boat.boat_image || getBoatTypeImage(boat.boat_type);
                        html += `
                            <div class="boat-item ${isClub ? 'club-boat' : ''}" data-boat-id="${boat.id}"
                                 data-boat-name="${boat.boat_name}" data-boat-type="${boat.boat_type}"
                                 data-boat-seats="${boat.seats}" data-is-club="${isClub ? '1' : '0'}"
                                 data-video-url="${videoUrl}"
                                 data-note-start="${noteStart}" data-note-end="${noteEnd}">
                                <div class="d-flex align-items-center">
                                    <div class="flex-grow-1">
                                        <div class="boat-name">${videoUrl ? '<i class="bi bi-youtube text-danger" style="float:right;font-size:1.2em;line-height:1.4;"></i>' : ''}${boat.boat_name}</div>
                                        <div class="boat-info">${boat.boat_type}</div>
                                    </div>
                                    <img src="${boatImg}" alt="${boat.boat_type}" class="boat-type-img ms-2">
                                </div>
                            </div>
                        `;
                    });
                });

                if (trailers.length > 0) {
                    html += `<div class="boat-group-header trailer-header">🚛 ANHÄNGER</div>`;
                    trailers.forEach(function(trailer) {
                        const isClubTrailer = trailer.boat_name.startsWith(prefix);
                        const tVideoUrl = trailer.video_url || '';
                        const tNoteStart = (trailer.note_start || '').replace(/"/g, '&quot;');
                        const tNoteEnd = (trailer.note_end || '').replace(/"/g, '&quot;');
                        html += `
                            <div class="boat-item ${isClubTrailer ? 'club-boat' : ''} trailer-boat" data-boat-id="${trailer.id}"
                                 data-boat-name="${trailer.boat_name}" data-boat-type="${trailer.boat_type}"
                                 data-boat-seats="${trailer.seats}" data-is-club="${isClubTrailer ? '1' : '0'}"
                                 data-video-url="${tVideoUrl}"
                                 data-note-start="${tNoteStart}" data-note-end="${tNoteEnd}">
                                <div class="boat-name">${tVideoUrl ? '<i class="bi bi-youtube text-danger" style="float:right;font-size:1.2em;line-height:1.4;"></i>' : ''}${trailer.boat_name}</div>
                                <div class="boat-info">${trailer.boat_type}</div>
                            </div>
                        `;
                    });
                }
            } else {
                html = '<div class="empty-state"><i class="bi bi-inbox"></i>Keine verfügbaren Boote</div>';
            }
            $('#available-boats').html(html);

            $('.boat-item').click(function() {
                const boatId = $(this).data('boat-id');
                const selectedBoatName = $(this).data('boat-name');
                const selectedBoatType = $(this).data('boat-type');
                const boatSeats = $(this).data('boat-seats');
                const isClub = $(this).data('is-club') === 1;
                const videoUrl = $(this).data('video-url') || '';
                const noteStart = $(this).data('note-start') || '';
                const noteEnd = $(this).data('note-end') || '';
                // Volles Boot-Objekt aus availableBoatsData finden (für Steckbrief)
                var fullBoat = null;
                if (window.availableBoatsData) {
                    fullBoat = window.availableBoatsData.find(function(b) { return b.id == boatId; });
                }
                showBoatActionModal(boatId, selectedBoatName, selectedBoatType, boatSeats, isClub, videoUrl, noteStart, noteEnd, fullBoat);
            });
        },
        error: function(xhr, status, error) {
            console.error('Error loading boats:', status, error, xhr.responseText);
            $('#available-boats').html('<div class="empty-state text-danger">Fehler beim Laden<br><small>' + error + '</small></div>');
        }
    });
}

function loadBoatsOnTrip() {
    $.ajax({
        url: window.APP_BASE_PATH + '/api/trips/active.php',
        method: 'GET',
        dataType: 'json',
        success: function(data) {
            if (!data.trips || data.trips.length === 0) {
                $('#boats-on-trip').html('<div class="empty-state"><i class="bi bi-inbox"></i>Keine Boote unterwegs</div>');
                return;
            }
            $('#boats-on-trip').html(renderActiveTripsGrouped(data.trips));

            $('.trip-item').click(function() {
                const tripId = $(this).data('trip-id');
                const isTrailer = $(this).data('is-trailer') === '1';
                const sourceTable = $(this).data('source-table');
                const eventType = $(this).data('event-type');
                // Rennveranstaltung: Beenden = Ergebnis eintragen → direkt das
                // Ergebnis-Modal (schliesst den Trip beim Speichern mit ab).
                if (eventType === 'Regatta' && window.KH_Competition) {
                    window.KH_Competition.open(tripId);
                    return;
                }
                openEndTripModal(tripId, isTrailer, sourceTable);
            });
        },
        error: function(xhr, status, error) {
            console.error('Error loading trips:', status, error, xhr.responseText);
            $('#boats-on-trip').html('<div class="empty-state text-danger">Fehler beim Laden<br><small>' + error + '</small></div>');
        }
    });
}

/**
 * Rendert aktive Trips mit visueller Gruppierung:
 *   - session_group_id → Wanderfahrt/Regatta/Trainingslager-Tour
 *   - trip_group_id    → Same-Day-Tagesgruppe
 *   - sonst            → Solo-Trip (kein Container)
 *
 * Gruppen-Titel-Logik (Prioritaet):
 *   1) Session-Gruppe: session_group_name (Tour-Veranstaltung)
 *   2) Trip-Gruppe von Termin/Event: trip_group_name
 *   3) Trip-Gruppe mit eindeutiger Strecke: route_label
 *   4) Sonst: "Gruppe N" (durchnummeriert)
 */
function renderActiveTripsGrouped(trips) {
    function esc(s) {
        return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    var groupsOrder = [];           // Reihenfolge der Erst-Auftritte
    var groups     = {};           // key → {kind, title, color, icon, trips: []}
    var solo       = [];
    var counter    = 0;

    trips.forEach(function(t) {
        var key, kind;
        if (t.session_group_id) {
            key = 'sg:' + t.session_group_id;
            kind = 'session';
        } else if (t.trip_group_id) {
            key = 'tg:' + t.trip_group_id;
            kind = 'trip';
        } else {
            solo.push(t);
            return;
        }
        if (!groups[key]) {
            groupsOrder.push(key);
            groups[key] = { kind: kind, trips: [] };
        }
        groups[key].trips.push(t);
    });

    // Titel/Style pro Gruppe ableiten
    groupsOrder.forEach(function(key) {
        var g = groups[key];
        var ref = g.trips[0];
        if (g.kind === 'session') {
            g.title = ref.session_group_name || 'Tour';
            var typeIcons = { 'Wanderfahrt': 'bi-map', 'Regatta': 'bi-flag', 'Trainingslager': 'bi-cone-striped' };
            var typeColors = { 'Wanderfahrt': '#198754', 'Regatta': '#fd7e14', 'Trainingslager': '#0dcaf0' };
            g.icon  = typeIcons[ref.session_event_type] || 'bi-geo-alt';
            g.color = typeColors[ref.session_event_type] || '#6c757d';
            g.subtitle = ref.session_event_type || '';
        } else {
            // trip_group: Quelle bestimmt Titel-Prioritaet
            var st = (ref.trip_group_source_type || '').toLowerCase();
            if (st === 'termin' || st === 'local_event') {
                g.title = ref.trip_group_name || 'Termin';
            } else {
                // Wenn alle Trips dieselbe nicht-leere Strecke haben → diese
                var allSameRoute = ref.route_label && g.trips.every(function(t) { return t.route_label === ref.route_label; });
                if (allSameRoute) {
                    g.title = ref.route_label;
                } else if (ref.trip_group_name) {
                    g.title = ref.trip_group_name;
                } else {
                    counter += 1;
                    g.title = 'Gruppe ' + counter;
                }
            }
            g.icon  = 'bi-people-fill';
            g.color = '#0d6efd';
            g.subtitle = '';
        }
    });

    function renderTrip(trip) {
        var isOverdue = String(trip.is_overdue) === '1';
        var isTrailer = trip.is_trailer === true || trip.is_trailer === 1;
        return ''
            + '<div class="trip-item ' + (isOverdue ? 'overdue' : '') + '"'
            + ' data-trip-id="' + trip.id + '"'
            + ' data-is-trailer="' + (isTrailer ? '1' : '0') + '"'
            + ' data-source-table="' + esc(trip.source_table) + '"'
            + ' data-event-type="' + esc(trip.session_event_type || '') + '">'
            + '<div class="boat-name">' + esc(trip.boat_name) + '</div>'
            + '<div class="trip-info">' + esc(trip.crew_names) + '<br>seit ' + esc(trip.start_time) + '</div>'
            + '</div>';
    }

    var html = '';

    // Gruppen rendern (in Reihenfolge ihres Erst-Auftritts)
    groupsOrder.forEach(function(key) {
        var g = groups[key];
        html += ''
            + '<div class="trip-group" style="border:1px solid ' + g.color + ';border-radius:6px;padding:6px;margin-bottom:8px;">'
            + '<div class="trip-group-header" style="font-weight:600;font-size:0.85em;color:' + g.color + ';margin-bottom:4px;padding:0 2px;">'
            + '<i class="bi ' + g.icon + '"></i> ' + esc(g.title)
            + (g.subtitle ? ' <span class="text-muted small" style="font-weight:normal;">· ' + esc(g.subtitle) + '</span>' : '')
            + ' <span class="badge bg-secondary" style="font-size:0.65em;font-weight:normal;">' + g.trips.length + '</span>'
            + '</div>';
        g.trips.forEach(function(t) { html += renderTrip(t); });
        html += '</div>';
    });

    // Solo-Trips ungruppiert
    solo.forEach(function(t) { html += renderTrip(t); });

    return html;
}

function loadDamagedBoats() {
    $.ajax({
        url: window.APP_BASE_PATH + '/api/boats/damaged.php',
        method: 'GET',
        dataType: 'json',
        success: function(data) {
            let html = '';
            if (data.damages && data.damages.length > 0) {
                data.damages.forEach(function(damage) {
                    const isSevere = damage.damage_type === 'Boot nicht nutzbar';
                    html += `
                        <div class="damage-item ${isSevere ? 'severe' : ''}">
                            <div class="boat-name">${damage.boat_name}</div>
                            <div class="damage-info">
                                ${damage.damage_type}<br>
                                <small>${damage.damage_description.substring(0, 50)}...</small>
                            </div>
                        </div>
                    `;
                });
            } else {
                html = '<div class="empty-state"><i class="bi bi-check-circle"></i>Keine Schäden</div>';
            }
            $('#damaged-boats').html(html);
        },
        error: function(xhr, status, error) {
            console.error('Error loading damages:', status, error, xhr.responseText);
            $('#damaged-boats').html('<div class="empty-state text-danger">Fehler beim Laden<br><small>' + error + '</small></div>');
        }
    });
}

function loadReservedBoats() {
    $.ajax({
        url: window.APP_BASE_PATH + '/api/boats/reserved.php',
        method: 'GET',
        dataType: 'json',
        success: function(data) {
            let html = '';
            if (data.reservations && data.reservations.length > 0) {
                data.reservations.forEach(function(res) {
                    const startParts = res.start_datetime.split(/[.\s:]/);
                    const startDate = new Date(startParts[2], startParts[1] - 1, startParts[0], startParts[3] || 0, startParts[4] || 0);
                    const now = new Date();
                    const isActive = startDate <= now;
                    html += `
                        <div class="reservation-item" data-reservation-id="${res.id}" data-boat-id="${res.boat_id}" data-boat-name="${res.boat_name}">
                            <div class="boat-name">${res.boat_name}</div>
                            <div class="reservation-info">
                                ${res.member_display}<br>
                                ${isActive ? 'bis ' + res.end_datetime : 'ab ' + res.start_datetime}
                            </div>
                        </div>
                    `;
                });
            } else {
                html = '<div class="empty-state"><i class="bi bi-inbox"></i>Keine Reservierungen</div>';
            }
            $('#reserved-boats').html(html);

            $('.reservation-item').click(function() {
                const reservationId = $(this).data('reservation-id');
                const selectedBoatId2 = $(this).data('boat-id');
                const selectedBoatName2 = $(this).data('boat-name');
                openReservationActionModal(reservationId, selectedBoatId2, selectedBoatName2);
            });
        },
        error: function(xhr, status, error) {
            console.error("AJAX Error:", status, error);
            $('#reserved-boats').html('<div class="empty-state text-danger">Fehler beim Laden</div>');
        }
    });
}

function loadReferenceData() {
    $.ajax({ url: window.APP_BASE_PATH + '/api/members/list.php', method: 'GET', dataType: 'json',
        success: function(data) {
            if (data.members) {
                window.membersData = data.members;
                window.khAcData = window.khAcData || {};
                window.khAcData.members = data.members.map(function(m) {
                    return {
                        text: m.first_name + ' ' + m.last_name + ' (' + m.membership_no + ')',
                        id: m.id,
                        search: (m.first_name + ' ' + m.last_name + ' ' + m.membership_no).toLowerCase()
                    };
                });
            }
        }
    });
    $.ajax({ url: window.APP_BASE_PATH + '/api/routes/list.php', method: 'GET', dataType: 'json',
        success: function(data) {
            if (data.routes) {
                window.khAcData = window.khAcData || {};
                window.khAcData.routes = data.routes.map(function(route) {
                    let routeText = (route.description && route.description.trim() !== '')
                        ? route.description + ' (' + route.distance + ' km)'
                        : route.start_point + ' - ' + route.end_point + ' (' + route.distance + ' km)';
                    return { text: routeText, id: route.id, distance: route.distance, search: routeText.toLowerCase() };
                });
            }
        }
    });
    $.ajax({ url: window.APP_BASE_PATH + '/api/waters/list.php', method: 'GET', dataType: 'json',
        success: function(data) {
            if (data.waters) {
                window.khAcData = window.khAcData || {};
                window.khAcData.waters = data.waters.map(function(water) {
                    return { text: water.name, id: water.id, search: water.name.toLowerCase() };
                });
                let options = '<option value="">-- Gewässer auswählen --</option>';
                data.waters.forEach(function(water) {
                    options += '<option value="' + water.id + '">' + water.name + '</option>';
                });
                $('#reserve_water').html(options);
            }
        }
    });
}
