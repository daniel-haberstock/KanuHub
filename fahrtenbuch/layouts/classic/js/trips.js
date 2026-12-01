/**
 * Fahrtenbuch – Fahrten-Verwaltung
 * Neue Fahrt, Fahrt beenden, Speichern, Trip-End-Modal
 * Gruppenfahrten: Join-Trip, Sammelbeendigung
 */

/** "2026-04-10" → "10.04.2026" */
function formatDate(str) {
    if (!str) return '';
    var p = str.substring(0, 10).split('-');
    return p.length === 3 ? p[2] + '.' + p[1] + '.' + p[0] : str;
}

/** "20:42:00" → "20:42" */
function formatTime(str) {
    if (!str) return '';
    return str.substring(0, 5);
}

// ── Tracker-Auswahl ─────────────────────────────────────────────────────────

function loadTrackerOptions(memberId) {
    if (!memberId) { $('#trackerSection').hide(); return; }
    $.getJSON(window.APP_BASE_PATH + '/api/tracker/available.php', { member_id: memberId }, function(data) {
        if (!data.allowed) { $('#trackerSection').hide(); return; }

        if (!data.trackers || data.trackers.length === 0) {
            $('#trackerList').html('<div class="alert alert-secondary py-2 mb-0 small">'
                + '<i class="bi bi-geo-alt"></i> Kein Tracker verfügbar (alle in Benutzung, offline oder Akku zu niedrig).'
                + '</div>');
            $('#selected_tracker_id').val('');
            $('#trackerSection').show();
            return;
        }
        var html = '<div class="d-flex flex-column gap-2 mt-1" id="trackerRadioGroup">';
        html += '<label class="d-flex align-items-center gap-2 p-2 border rounded cursor-pointer tracker-opt" data-id="">'
             + '<input type="radio" name="tracker_choice" value="" checked class="form-check-input mt-0"> '
             + '<span>Kein Tracker</span></label>';
        data.trackers.forEach(function(t) {
            var pct = t.battery_pct !== null ? t.battery_pct : null;
            var mv  = t.battery_mv  !== null ? (t.battery_mv / 1000).toFixed(2) + ' V' : '';
            var barColor = pct >= 60 ? 'bg-success' : (pct >= 30 ? 'bg-warning' : 'bg-danger');
            var barHtml = pct !== null
                ? '<div class="progress flex-shrink-0" style="width:60px;height:8px;"><div class="progress-bar ' + barColor + '" style="width:' + pct + '%"></div></div>'
                  + '<small class="text-' + (pct>=60?'success':pct>=30?'warning':'danger') + ' ms-1">' + pct + '% (' + mv + ')</small>'
                : '<small class="text-muted">–</small>';
            html += '<label class="d-flex align-items-center gap-2 p-2 border rounded cursor-pointer tracker-opt" data-id="' + t.id + '">'
                 + '<input type="radio" name="tracker_choice" value="' + t.id + '" class="form-check-input mt-0"> '
                 + '<strong>' + t.nummer + '</strong>'
                 + '<span class="d-flex align-items-center gap-1 ms-auto">' + barHtml + '</span>'
                 + '</label>';
        });
        html += '</div>';
        $('#trackerList').html(html);
        $('#trackerSection').show();

        $(document).off('change', 'input[name="tracker_choice"]').on('change', 'input[name="tracker_choice"]', function() {
            $('#selected_tracker_id').val($(this).val());
            $('#trackerRadioGroup .tracker-opt').removeClass('border-success');
            if ($(this).val()) $(this).closest('.tracker-opt').addClass('border-success');
        });
    }).fail(function() { $('#trackerSection').hide(); });
}

// ── Ende Tracker-Auswahl ─────────────────────────────────────────────────────

function openNewTripModal(isBacklog, preselectedBoatId) {
    isBacklog = isBacklog || false;
    preselectedBoatId = preselectedBoatId || null;

    $('#newTripForm')[0].reset();
    if (typeof toggleForeignBoatFields === 'function') toggleForeignBoatFields(false);
    $('#trip_warnings').html('');
    $('#trackerSection').hide();
    $('#selected_tracker_id').val('');
    window._lastSelectedBoatName = '';

    // Event-/Gruppen-Daten zurücksetzen
    var eventBanner = document.getElementById('tripEventBanner');
    if (eventBanner) { eventBanner.innerHTML = ''; eventBanner.style.display = 'none'; }
    $('#trip_group_id').val('');
    $('#trip_group_source_id').val('');
    $('#trip_group_source_type').val('');
    $('#trip_group_name').val('');
    // Session-Group-Anschluss-Felder zuruecksetzen
    $('#trip_session_group_id').val('');
    $('#trip_session_group_event_type').val('');
    $('#sessionTypeBlock').show();
    // Modal-Reset: alle Felder die beim Anschluss ausgeblendet werden, sind wieder sichtbar.
    resetJoinFieldsVisibility();

    $('#trip_is_backlog').val(isBacklog ? '1' : '0');

    // Backlog: Distanz-Feld + Rückkehr-Felder anzeigen, Button-Text anpassen
    if (isBacklog) {
        $('#trip_distance_container').show();
        $('#saveTripBtn').text('Fahrt nachtragen');
        $('#newTripModalLabel').html('<i class="bi bi-journal-plus"></i> Fahrt nachtragen');
    } else {
        $('#trip_distance_container').hide();
        $('#saveTripBtn').text('Fahrt beginnen');
        $('#newTripModalLabel').html('<i class="bi bi-play-circle"></i> Neue Fahrt beginnen');
    }

    // Server-Zeitzone verwenden statt System-Zeit
    var now;
    if (window.FahrtenbuchConfig && window.FahrtenbuchConfig.serverTimezone) {
        try {
            now = new Date(new Date().toLocaleString('en-US', { timeZone: window.FahrtenbuchConfig.serverTimezone }));
        } catch(e) { now = new Date(); }
    } else {
        now = new Date();
    }
    const dateStr = now.getFullYear() + '-' + String(now.getMonth()+1).padStart(2,'0') + '-' + String(now.getDate()).padStart(2,'0');
    const timeStr = String(now.getHours()).padStart(2,'0') + ':' + String(now.getMinutes()).padStart(2,'0');
    $('#trip_start_date').val(dateStr);
    $('#trip_start_time').val(timeStr);

    $.ajax({
        url: window.APP_BASE_PATH + '/api/boats/available.php',
        method: 'GET',
        dataType: 'json',
        success: function(data) {
            if (data.boats) {
                window.availableBoatsData = data.boats;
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
            }
            if (preselectedBoatId) {
                const selectedBoat = data.boats.find(b => b.id == preselectedBoatId);
                if (selectedBoat) {
                    $('#trip_boat').val(selectedBoat.boat_name);
                    $('#trip_boat_id').val(selectedBoat.id);
                    generateCrewInputs(selectedBoat.seats, 'crewContainer');
                    setTimeout(function() { fillDefaultCrew(selectedBoat); }, 100);
                }
            }
        }
    });

    var modal = new bootstrap.Modal(document.getElementById('newTripModal'));
    modal.show();
}

function openEndTripModal(tripId, isTrailer, sourceTable) {
    const useTrailerTable = (sourceTable === 'trailer_trips');
    $.ajax({
        url: window.APP_BASE_PATH + '/api/trips/get.php?id=' + tripId + '&is_trailer=' + (useTrailerTable ? '1' : '0'),
        method: 'GET',
        dataType: 'json',
        success: function(data) {
            if (data.trip) {
                $('#end_trip_id').val(tripId);
                $('#end_trip_is_trailer').val(isTrailer ? '1' : '0');
                $('#end_trip_source_table').val(sourceTable);
                // Rennveranstaltung merken → nach dem Beenden Ergebnis-Modal oeffnen.
                window._endTripEventType = data.trip.session_event_type || null;

                let details = `
                    <p><strong>Boot:</strong> ${data.trip.boat_name}</p>
                    <p><strong>Crew:</strong> ${data.trip.crew_names}</p>
                    <p><strong>Start:</strong> ${formatDate(data.trip.start_date)} ${formatTime(data.trip.start_time)}</p>
                `;
                if (data.trip.trip_group_name) {
                    details += `<p><strong>Gruppe:</strong> <span class="badge bg-primary"><i class="bi bi-people-fill"></i> ${data.trip.trip_group_name}</span></p>`;
                }
                $('#tripDetails').html(details);

                var now;
                if (window.FahrtenbuchConfig && window.FahrtenbuchConfig.serverTimezone) {
                    try { now = new Date(new Date().toLocaleString('en-US', { timeZone: window.FahrtenbuchConfig.serverTimezone })); }
                    catch(e) { now = new Date(); }
                } else { now = new Date(); }
                $('#end_trip_end_date').val(now.getFullYear() + '-' + String(now.getMonth()+1).padStart(2,'0') + '-' + String(now.getDate()).padStart(2,'0'));
                $('#end_trip_end_time').val(String(now.getHours()).padStart(2,'0') + ':' + String(now.getMinutes()).padStart(2,'0'));

                if (data.trip.route_description) {
                    $('#end_trip_route').val(data.trip.route_description);
                } else if (data.trip.route_custom) {
                    $('#end_trip_route').val(data.trip.route_custom);
                }

                var $distField = $('#end_trip_distance');
                if (data.trip.gps_distance_km !== null && data.trip.gps_distance_km !== undefined) {
                    $distField.val(String(data.trip.gps_distance_km).replace('.', ',')).attr('data-gps', '1');
                } else {
                    $distField.removeAttr('data-gps');
                    if (data.trip.route_distance) {
                        $distField.val(data.trip.route_distance);
                    } else if (data.trip.distance) {
                        $distField.val(data.trip.distance);
                    }
                }

                // Gruppen-Trips für Sammelbeendigung anzeigen
                var groupSection = document.getElementById('group_end_section');
                var groupList = document.getElementById('group_trips_list');
                var groupCol         = document.getElementById('endTripGroupCol');
                var formCol          = document.getElementById('endTripFormCol');
                var tagsCol          = document.getElementById('endTripTagsCol');
                var recentRoutesCol  = document.getElementById('endTripRecentRoutesCol');
                var recentRoutesList = document.getElementById('recentRoutesList');
                var dialog           = document.getElementById('endTripModalDialog');

                // Erlebnis-Checkboxen zurücksetzen
                document.querySelectorAll('[name="trip_experiences[]"]').forEach(function(cb) { cb.checked = false; });

                if (groupList && groupCol && formCol && dialog) {
                    // Modal immer auf xl verbreitern
                    dialog.classList.remove('modal-lg');
                    dialog.classList.add('modal-xl');

                    // Recent-Routes-Spalte zurücksetzen
                    if (recentRoutesCol) { recentRoutesCol.style.display = 'none'; recentRoutesCol.className = 'col-12'; }

                    if (data.trip.group_trips && data.trip.group_trips.length > 0) {
                        var html = '';
                        data.trip.group_trips.forEach(function(gt) {
                            html += '<div class="form-check mb-2">' +
                                '<input type="checkbox" class="form-check-input group-end-cb" ' +
                                'name="group_end_trip_ids[]" value="' + gt.id + '" id="group_trip_' + gt.id + '" checked>' +
                                '<label class="form-check-label" for="group_trip_' + gt.id + '">' +
                                '<strong>' + gt.boat_name + '</strong><br>' +
                                '<span class="text-muted small">' + (gt.crew || 'Keine Crew') + '</span>' +
                                '</label></div>';
                        });
                        groupList.innerHTML = html;
                        // Gruppenfahrt: Form(6) | Gruppenfahrten(6), Erlebnisse + Strecken ausblenden
                        formCol.className  = 'col-md-6';
                        groupCol.className = 'col-md-6';
                        groupCol.style.display = 'block';
                        dialog.style.maxWidth = '';
                        if (tagsCol) { tagsCol.style.display = 'none'; tagsCol.className = 'col-12'; }
                    } else {
                        groupList.innerHTML = '';
                        groupCol.className = 'col-12';
                        groupCol.style.display = 'none';

                        var recentRoutes = (data.trip.recent_routes && data.trip.recent_routes.length > 0)
                            ? data.trip.recent_routes : [];

                        if (recentRoutes.length > 0) {
                            // Modal verbreitern damit Form nicht kleiner wird
                            dialog.style.maxWidth = 'min(95vw, 1500px)';
                            // 2-Spalten: Form(9) | Strecken(3)
                            formCol.className = 'col-md-9';
                            if (tagsCol) { tagsCol.style.display = 'none'; tagsCol.className = 'col-12'; }
                            if (recentRoutesCol) { recentRoutesCol.className = 'col-md-3'; recentRoutesCol.style.display = 'block'; }

                            var rrHtml = '';
                            recentRoutes.forEach(function(route) {
                                var distLabel = route.distance ? String(route.distance).replace('.', ',') + ' km' : '';
                                rrHtml += '<button type="button" class="btn btn-outline-secondary btn-sm text-start w-100 recent-route-btn" ' +
                                    'data-route-id="' + (route.route_id || '') + '" ' +
                                    'data-route-label="' + route.route_label.replace(/"/g, '&quot;') + '" ' +
                                    'data-distance="' + (route.distance || '') + '">' +
                                    '<span class="d-block fw-semibold">' + route.route_label + '</span>' +
                                    (distLabel ? '<span class="text-muted small">' + distLabel + '</span>' : '') +
                                    '</button>';
                            });
                            if (recentRoutesList) recentRoutesList.innerHTML = rrHtml;
                        } else {
                            // 1-Spalte (Original, keine Vorfahrten): Form(12)
                            dialog.style.maxWidth = '';
                            formCol.className = 'col-12';
                            if (tagsCol) { tagsCol.style.display = 'none'; tagsCol.className = 'col-12'; }
                        }
                    }
                }

                var modal = new bootstrap.Modal(document.getElementById('endTripModal'));
                modal.show();
            }
        }
    });
}

function saveTrip() {
    const form = $('#newTripForm')[0];
    if (!form.checkValidity()) { form.reportValidity(); return; }

    // ── Routing-Logik (in dieser Prioritaet) ──────────────────────────────
    //   1) session_group_id Hidden → Anschluss an bestehende Wanderfahrt
    //   2) session_type ∈ {Wanderfahrt/Regatta/Trainingslager} → neue Tour
    //   3) trip_group_id / source_id / joinTripId → klassische Tagesgruppe
    //   4) sonst → ganz normaler Trip
    var joinSessionGroupId = $('#trip_session_group_id').val();
    var isJoinSessionGroup = !!joinSessionGroupId;

    var sessionType = ($('input[name="session_type"]:checked').val() || 'Normal');
    var isNewSessionGroup = !isJoinSessionGroup &&
        (sessionType === 'Wanderfahrt' || sessionType === 'Regatta' || sessionType === 'Trainingslager');

    var joinTripId = $('#trip_join_trip_id').val();
    var tripGroupId = $('#trip_group_id').val();
    var sourceType = $('#trip_group_source_type').val();
    var sourceId = $('#trip_group_source_id').val();
    var groupName = $('#trip_group_name').val();

    var useJoinEndpoint = !isJoinSessionGroup && !isNewSessionGroup &&
        (joinTripId || tripGroupId || (sourceType && sourceId));

    var apiUrl;
    if (isJoinSessionGroup) {
        apiUrl = window.APP_BASE_PATH + '/api/session-groups/join.php';
    } else if (isNewSessionGroup) {
        apiUrl = window.APP_BASE_PATH + '/api/session-groups/create.php';
    } else if (useJoinEndpoint) {
        apiUrl = window.APP_BASE_PATH + '/api/trips/join-group.php';
    } else {
        apiUrl = window.APP_BASE_PATH + '/api/trips/create.php';
    }

    // Form-Daten zusammenstellen
    var formData = $('#newTripForm').serialize();
    if (isNewSessionGroup) {
        formData += '&event_type=' + encodeURIComponent(sessionType);
        var eventName = $('#newTripForm input[name="event_name"]:not(:disabled)').val();
        if (eventName) formData += '&name=' + encodeURIComponent(eventName);
    }
    // session_group_id wird bei isJoinSessionGroup bereits durch das Hidden mitgesendet.
    if (useJoinEndpoint) {
        if (sourceType) formData += '&source_type=' + encodeURIComponent(sourceType);
        if (sourceId) formData += '&source_id=' + encodeURIComponent(sourceId);
        if (groupName) formData += '&group_name=' + encodeURIComponent(groupName);
    }

    // Debug: gesendete Daten + Ziel-URL in Konsole loggen (hilfreich fuer Server-Fehler-Diagnose)
    console.groupCollapsed('[saveTrip] POST ' + apiUrl);
    console.log('session_type:', sessionType, '— isNewSessionGroup:', isNewSessionGroup, '— isJoinSessionGroup:', isJoinSessionGroup);
    console.log('form data:', formData);
    console.groupEnd();

    $.ajax({
        url: apiUrl,
        method: 'POST',
        data: formData,
        dataType: 'json',
        success: function(response) {
            if (response.success) {
                bootstrap.Modal.getInstance(document.getElementById('newTripModal')).hide();
                loadBoatLists();

                // Nachgetragenes Rennen (response.completed): Trip ist sofort
                // abgeschlossen → direkt das Ergebnis-Modal oeffnen (alles auf einmal).
                // LIVE gestartetes/beigetretenes Rennen bleibt offen wie eine
                // Wanderfahrt → KEIN Ergebnis-Modal; Platzierung/Zeit/km erfasst der
                // Starter beim Beenden seines eigenen Trips.
                if (response.completed && response.trip_id && window.KH_Competition) {
                    setTimeout(function() { window.KH_Competition.open(response.trip_id); }, 350);
                    return;
                }

                var startMsg = getSystemMessageText('trip_start_success') || 'Beim Zurückkommen bitte gleich das Boot ordnungsgemäß säubern und verräumen. Sei ein gutes Vorbild für andere.';
                var boatNote = !isEmptyHtml(window._currentBoatNoteEnd) ? '<br><br><div class="alert alert-primary border-start border-4 border-primary mt-2 mb-0"><i class="bi bi-info-circle-fill"></i> <strong>Rückkehr-Hinweis:</strong><br><br>' + window._currentBoatNoteEnd + '</div>' : '';

                var trackerId = $('#selected_tracker_id').val();
                var memberId  = $('#crew_1_id').val();
                if (trackerId && memberId && response.trip_id) {
                    $.post(window.APP_BASE_PATH + '/api/tracker/assign.php', {
                        trip_id: response.trip_id,
                        tracker_id: trackerId,
                        member_id: memberId
                    }).always(function() {
                        showSuccess('Fahrt wurde erfolgreich begonnen!<br><br><strong>Hinweis:</strong> ' + startMsg + boatNote
                            + '<br><br><div class="alert alert-success border-start border-4 border-success mt-2 mb-0"><i class="bi bi-geo-alt-fill"></i> GPS-Tracker zugeordnet. Aufzeichnung startet automatisch beim Verlassen des Bootshauses.</div>');
                    });
                } else {
                    showSuccess('Fahrt wurde erfolgreich begonnen!<br><br><strong>Hinweis:</strong> ' + startMsg + boatNote);
                }
            } else {
                console.error('[saveTrip] Server-Fehler:', response);
                showError((response.message || 'Fehler beim Speichern der Fahrt')
                    + '<br><small class="text-muted">Details: siehe Browser-Konsole (F12)</small>');
            }
        },
        error: function(xhr, status, err) {
            // Server-Fehler-Body in Konsole zeigen — egal ob JSON oder Plaintext
            console.error('[saveTrip] AJAX-Fehler:', {
                url: apiUrl,
                status: xhr.status,
                statusText: xhr.statusText,
                ajaxStatus: status,
                error: err,
                responseText: xhr.responseText
            });
            var serverMsg = '';
            try {
                var j = JSON.parse(xhr.responseText);
                serverMsg = j.message || '';
            } catch (e) {
                serverMsg = (xhr.responseText || '').substring(0, 300);
            }
            showError('Fehler beim Speichern der Fahrt'
                + (serverMsg ? '<br><strong>Server:</strong> <code>' + $('<div>').text(serverMsg).html() + '</code>' : '')
                + '<br><small class="text-muted">HTTP ' + xhr.status + ' &mdash; Details: siehe Browser-Konsole (F12)</small>');
        }
    });
}

function endTrip() {
    const form = $('#endTripForm')[0];
    if (!form.checkValidity()) { form.reportValidity(); return; }

    $.ajax({
        url: window.APP_BASE_PATH + '/api/trips/end.php',
        method: 'POST',
        data: $('#endTripForm').serialize(),
        dataType: 'json',
        success: function(response) {
            if (response.success) {
                var endedTripId = $('#end_trip_id').val();
                bootstrap.Modal.getInstance(document.getElementById('endTripModal')).hide();
                loadBoatLists();

                // Rennveranstaltung: beim Beenden traegt der Starter SEIN Ergebnis
                // ein (Platzierung/Klasse/Zeit) → direkt das Ergebnis-Modal oeffnen.
                if (window._endTripEventType === 'Regatta' && endedTripId && window.KH_Competition) {
                    window._endTripEventType = null;
                    setTimeout(function() { window.KH_Competition.open(endedTripId); }, 350);
                    return;
                }

                $.ajax({
                    url: window.APP_BASE_PATH + '/api/trips/active.php', method: 'GET', dataType: 'json',
                    success: function(tripData) {
                        var allBack = (tripData.trips && tripData.trips.length === 0);
                        showTripEndModal(response, allBack);
                    },
                    error: function() { showTripEndModal(response, false); }
                });
            } else {
                showError(response.message || 'Fehler beim Beenden der Fahrt');
            }
        },
        error: function(xhr, status, error) {
            console.error('[Fahrtenbuch] Fahrt beenden – AJAX-Fehler:', status, '|', error);
            var errMsg = 'Fehler beim Beenden der Fahrt';
            try { var resp = JSON.parse(xhr.responseText); if (resp && resp.message) errMsg = resp.message; } catch(e) {}
            showError(errMsg);
        }
    });
}

function abortTrip() {
    const tripId = $('#end_trip_id').val();
    const isTrailer = $('#end_trip_is_trailer').val();

    if (!confirm('Fahrt wirklich abbrechen? Die Fahrt wird vollständig gelöscht und nicht gespeichert.')) {
        return;
    }

    $.ajax({
        url: window.APP_BASE_PATH + '/api/trips/delete.php',
        method: 'POST',
        data: { trip_id: tripId, is_trailer: isTrailer },
        dataType: 'json',
        success: function(response) {
            if (response.success) {
                bootstrap.Modal.getInstance(document.getElementById('endTripModal')).hide();
                loadBoatLists();
                showSuccess('Fahrt wurde abgebrochen und gelöscht.');
            } else {
                showError(response.message || 'Fehler beim Abbrechen der Fahrt');
            }
        },
        error: function() { showError('Fehler beim Abbrechen der Fahrt'); }
    });
}

function checkTripDateWarning() {
    const startDate = $('#trip_start_date').val();
    const endDate = $('#trip_end_date').val();
    const boatName = $('#trip_boat').val();
    var _p = window.FahrtenbuchConfig ? window.FahrtenbuchConfig.clubBoatPrefix : 'KH';
    if (startDate && endDate && startDate !== endDate && boatName && boatName.startsWith(_p)) {
        var dayMsg = getSystemMessage('club_boat_return_same_day');
        if (!dayMsg) {
            dayMsg = '<div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i> <strong>Hinweis:</strong> Bitte beachte, dass Vereinsboote am Ende des Tages wieder im Bootshaus sein müssen.</div>';
        }
        $('#trip_warnings').html(dayMsg);
    } else {
        $('#trip_warnings').html('');
    }
}

function showTripEndModal(response, allBoatsBack) {
    $('#tripEndResultModal').remove();

    if (response.boat_note_end) {
        window._currentBoatNoteEnd = response.boat_note_end;
    }

    var cp = response.club_progress || {};
    var crew = response.crew_stats || [];
    var newBadgesCount = response.new_badges_count || 0;
    var newBadgesHtml = response.new_badges_html || '';

    // Badge-Banner
    var badgeBanner = '';
    if (newBadgesCount > 0) {
        badgeBanner = '<div class="alert alert-warning text-center mb-3 badge-unlock-banner">' +
            '<h5 class="mb-2"><i class="bi bi-trophy-fill"></i> ' +
            (newBadgesCount === 1 ? 'Neues Badge freigeschaltet!' : newBadgesCount + ' neue Badges freigeschaltet!') +
            '</h5><div class="badges-container">' + newBadgesHtml + '</div></div>';
    }

    // Crew-Cards
    var crewCards = '';
    if (crew.length > 0) {
        crewCards = '<h6 class="fw-bold mb-2"><i class="bi bi-people-fill"></i> Crew-Statistiken</h6><div class="row g-2 mb-3">';
        for (var i = 0; i < crew.length; i++) {
            var m = crew[i];
            var diffSign = m.diff_km >= 0 ? '+' : '';
            var diffClass = m.diff_km >= 0 ? 'text-success' : 'text-danger';
            var diffIcon = m.diff_km >= 0 ? 'bi-arrow-up' : 'bi-arrow-down';
            var rankHtml = '';
            if (m.rank) {
                rankHtml = '<span class="badge bg-primary me-1" title="Rang"><i class="bi bi-hash"></i>' + m.rank + ' / ' + m.rank_total + '</span>';
                if (m.rank > 1 && m.gap_to_next > 0) {
                    rankHtml += '<small class="text-muted">noch ' + m.gap_to_next.toFixed(1).replace('.', ',') + ' km bis Platz ' + (m.rank - 1) + '</small>';
                } else if (m.rank === 1) {
                    rankHtml += '<small class="text-success fw-bold"><i class="bi bi-star-fill"></i> Führend!</small>';
                }
            }
            var badgeHtml = '';
            if (m.badge_count > 0 || (m.new_badges && m.new_badges.length > 0)) {
                badgeHtml = '<div class="mt-1"><span class="badge bg-secondary"><i class="bi bi-award"></i> ' +
                    m.badge_count + ' Badge' + (m.badge_count !== 1 ? 's' : '') + '</span>';
                if (m.new_badges && m.new_badges.length > 0) {
                    badgeHtml += ' <span class="badge bg-warning text-dark"><i class="bi bi-star-fill"></i> +' + m.new_badges.length + ' neu!</span>';
                }
                badgeHtml += '</div>';
            }
            crewCards += '<div class="col-md-6"><div class="card h-100 border-0 shadow-sm"><div class="card-body py-2 px-3">' +
                '<div class="d-flex justify-content-between align-items-start">' +
                '<h6 class="mb-1 fw-bold"><i class="bi bi-person-fill text-primary"></i> ' + m.name + '</h6>' +
                '<span class="badge bg-info">+' + m.trip_distance.toFixed(1).replace('.', ',') + ' km</span></div>' +
                '<div class="mb-1"><span class="fw-semibold">' + m.season_km.toFixed(1).replace('.', ',') + ' km</span>' +
                ' <small class="text-muted">Saison</small> <span class="' + diffClass + ' ms-1"><i class="bi ' + diffIcon + '"></i> ' +
                diffSign + m.diff_km.toFixed(1).replace('.', ',') + ' km vs. Vorjahr</span></div>' +
                '<div class="mb-1">' + rankHtml + '</div>' + badgeHtml +
                '</div></div></div>';
        }
        crewCards += '</div>';
    }

    // Club-Fortschritt
    var clubHtml = '';
    if (cp.season_current !== undefined) {
        var sPct = cp.season_pct || 0, mPct = cp.month_pct || 0;
        var sDiffSign = cp.season_diff >= 0 ? '+' : '', mDiffSign = cp.month_diff >= 0 ? '+' : '';
        var sDiffCls = cp.season_diff >= 0 ? 'text-success' : 'text-danger';
        var mDiffCls = cp.month_diff >= 0 ? 'text-success' : 'text-danger';
        clubHtml = '<div class="card border-0 bg-light mb-3"><div class="card-body py-2 px-3">' +
            '<h6 class="fw-bold mb-2"><i class="bi bi-trophy-fill text-warning"></i> Vereins-Fortschritt</h6><div class="row">' +
            '<div class="col-6"><small class="text-muted fw-semibold">Saison</small>' +
            '<div class="progress mb-1" style="height:8px;"><div class="progress-bar ' + (sPct >= 100 ? 'bg-success' : 'bg-info') + '" style="width:' + sPct + '%;"></div></div>' +
            '<small>' + formatKm(cp.season_current) + ' km <span class="' + sDiffCls + '">' + sDiffSign + formatKm(cp.season_diff) + '</span></small></div>' +
            '<div class="col-6"><small class="text-muted fw-semibold">Monat</small>' +
            '<div class="progress mb-1" style="height:8px;"><div class="progress-bar ' + (mPct >= 100 ? 'bg-success' : 'bg-warning') + '" style="width:' + mPct + '%;"></div></div>' +
            '<small>' + formatKm(cp.month_current) + ' km <span class="' + mDiffCls + '">' + mDiffSign + formatKm(cp.month_diff) + '</span></small></div>' +
            '</div></div></div>';
    }

    // Warnungen
    var warnings = '';
    var endNote = window._currentBoatNoteEnd || '';
    if (!isEmptyHtml(endNote)) {
        warnings += '<div class="alert alert-primary border-start border-4 border-primary py-2 mb-2">' +
            '<i class="bi bi-info-circle-fill"></i> <strong>Hinweis zu diesem Boot:</strong><br>' +
            endNote + '</div>';
    }
    if (allBoatsBack) {
        var allBackMsg = window._systemMessages['all_boats_back'];
        if (allBackMsg) {
            warnings += '<div class="alert alert-' + allBackMsg.type + ' py-2 mb-2"><i class="bi ' + allBackMsg.icon + '"></i> <strong>' + allBackMsg.text + '</strong></div>';
        } else {
            warnings += '<div class="alert alert-info py-2 mb-2"><i class="bi bi-house-fill"></i> <strong>Alle Boote sind zurück!</strong> Bitte Bootshaus abschließen.</div>';
        }
    }
    var cleanupMsg = window._systemMessages['trip_end_cleanup'];
    if (cleanupMsg) {
        warnings += '<div class="alert alert-' + cleanupMsg.type + ' py-2 mb-0"><i class="bi ' + cleanupMsg.icon + '"></i> <small>' + cleanupMsg.text + '</small></div>';
    } else {
        warnings += '<div class="alert alert-secondary py-2 mb-0"><i class="bi bi-droplet"></i> <small>Bitte Boot sauber machen, trocknen und ordentlich verräumen.</small></div>';
    }

    var isSoloTrip = !(response.group_ended_count > 0);
    var trackBlock = '';
    if (response.has_tracker_session && response.trip_id && isSoloTrip) {
        trackBlock =
            '<div class="card mb-3"><div class="card-body py-2 px-3">' +
              '<h6 class="fw-bold mb-2"><i class="bi bi-map-fill text-primary"></i> Dein Track</h6>' +
              '<div id="tripEndMiniMap" style="height:220px;border-radius:6px;background:#eef;"></div>' +
              '<div class="d-flex justify-content-between mt-2" id="tripEndMiniStats">' +
                '<span class="text-muted small">Lade…</span>' +
              '</div>' +
              '<div class="text-muted small mt-1"><i class="bi bi-info-circle"></i> Details, schnellste Abschnitte und weitere Fahrten findest du im Mitgliederbereich.</div>' +
            '</div></div>';
    }

    var modalHtml = '<div class="modal fade" id="tripEndResultModal" tabindex="-1">' +
        '<div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">' +
        '<div class="modal-header bg-success text-white"><h5 class="modal-title"><i class="bi bi-check-circle-fill"></i> Fahrt erfolgreich beendet</h5>' +
        '<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>' +
        '<div class="modal-body">' + trackBlock + badgeBanner + crewCards + clubHtml + warnings + '</div>' +
        '<div class="modal-footer">' +
        '<button type="button" class="btn btn-success" data-bs-dismiss="modal"><i class="bi bi-check-lg"></i> Alles klar!</button></div>' +
        '</div></div></div>';

    $('body').append(modalHtml);
    if (newBadgesCount > 0) {
        setTimeout(function() { $('.badge-unlock-banner').addClass('animate__animated animate__pulse'); }, 300);
    }
    var modal = new bootstrap.Modal(document.getElementById('tripEndResultModal'));
    modal.show();
    document.getElementById('tripEndResultModal').addEventListener('hidden.bs.modal', function() { $(this).remove(); });

    if (response.has_tracker_session && response.trip_id && isSoloTrip) {
        loadLeafletOnce(function() {
            document.getElementById('tripEndResultModal').addEventListener('shown.bs.modal', function() {
                renderEndTripMiniMap(response.trip_id);
            }, { once: true });
        });
    }
}

function loadLeafletOnce(cb) {
    if (window.L) return cb();
    var css = document.createElement('link');
    css.rel = 'stylesheet';
    css.href = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';
    document.head.appendChild(css);
    var s = document.createElement('script');
    s.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
    s.onload = cb;
    document.head.appendChild(s);
}

function renderEndTripMiniMap(tripId) {
    var mapEl = document.getElementById('tripEndMiniMap');
    if (!mapEl) return;
    var map = L.map(mapEl, { zoomControl: false, attributionControl: false });
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 18 }).addTo(map);
    map.setView([47.715, 8.963], 13);

    fetch(window.APP_BASE_PATH + '/api/fahrt/track.php?trip_id=' + tripId)
        .then(function(r) { return r.ok ? r.json() : r.json().then(function(j){ return Promise.reject(j); }); })
        .then(function(data) {
            var coords = data.track.geometry.coordinates.map(function(c){ return [c[1], c[0]]; });
            if (coords.length < 2) {
                document.getElementById('tripEndMiniStats').innerHTML =
                    '<span class="text-muted small">Keine Track-Daten (zu wenige GPS-Punkte)</span>';
                return;
            }
            var line = L.polyline(coords, { color: '#0d6efd', weight: 4 }).addTo(map);
            L.marker(coords[0]).addTo(map);
            L.marker(coords[coords.length-1]).addTo(map);
            map.fitBounds(line.getBounds(), { padding: [15,15] });
            setTimeout(function(){ map.invalidateSize(); }, 100);

            var s = data.stats || {};
            var km = s.distance_m != null ? (s.distance_m/1000).toFixed(2) + ' km' : '–';
            var dur = '–';
            if (s.duration_s != null) {
                var x = Math.round(s.duration_s);
                var h = Math.floor(x/3600), mm = Math.floor((x%3600)/60), r = x%60;
                dur = h > 0 ? h + ':' + String(mm).padStart(2,'0') + ':' + String(r).padStart(2,'0')
                            : mm + ':' + String(r).padStart(2,'0');
            }
            var avg = s.avg_speed_ms != null ? (s.avg_speed_ms*3.6).toFixed(1) + ' km/h' : '–';
            document.getElementById('tripEndMiniStats').innerHTML =
                '<span><strong>' + km + '</strong> <small class="text-muted">Strecke</small></span>' +
                '<span><strong>' + dur + '</strong> <small class="text-muted">Dauer</small></span>' +
                '<span><strong>' + avg + '</strong> <small class="text-muted">⌀</small></span>';
        })
        .catch(function() {
            document.getElementById('tripEndMiniStats').innerHTML =
                '<span class="text-muted small">Track noch nicht verfügbar — wird beim nächsten Tracker-Upload ergänzt.</span>';
        });
}

// ═══════════════════════════════════════════════════════════════════════
// Fahrt anschließen (Join Trip)
// ═══════════════════════════════════════════════════════════════════════

/**
 * Öffnet das "Einer Fahrt anschließen" Modal und lädt aktive Gruppen + Solo-Trips.
 */
function openJoinTripModal() {
    var modalEl = document.getElementById('joinTripModal');
    if (!modalEl || typeof bootstrap === 'undefined' || !bootstrap.Modal) {
        console.error('[openJoinTripModal] Voraussetzungen fehlen', { modalEl: modalEl, bootstrap: typeof bootstrap });
        return;
    }
    $('#joinTripLoading').show();
    $('#joinTripContent').hide();
    $('#joinTripEmpty').hide();

    var modal = new bootstrap.Modal(modalEl);
    modal.show();

    // Touren (Wanderfahrt/Regatta/Trainingslager) parallel laden — wenn der Endpoint nicht
    // existiert oder leer ist, bleibt der Block einfach ausgeblendet.
    $.get(window.APP_BASE_PATH + '/api/session-groups/list.php?is_completed=0', function(tdata) {
        if (!tdata || !tdata.success) return;
        // Beitretbar sind offene Veranstaltungen. Wanderfahrt/Trainingslager laufen
        // aktiv; Rennveranstaltungen (Regatta) bleiben offen (jeder Starter haengt
        // sein eigenes Boot/Ergebnis an), werden aber nur ~30 Tage lang zum Beitritt
        // angeboten, damit alte Events die Liste nicht zumuellen.
        var raceCutoff = new Date(Date.now() - 30 * 86400000).toISOString().slice(0, 10);
        var tours = (tdata.tours || []).filter(function(t) {
            if (parseInt(t.is_completed, 10) !== 0) return false;
            if (t.event_type === 'Regatta') {
                return (t.start_date || '').slice(0, 10) >= raceCutoff;
            }
            return true;
        });
        if (!tours.length) { $('#joinTripTours').hide(); return; }

        var typeColors = { 'Wanderfahrt': 'success', 'Regatta': 'warning', 'Trainingslager': 'info', 'Anderes': 'secondary' };

        // Container leeren und Karten als jQuery-Elemente bauen, damit Sonderzeichen
        // im Namen / Ort (Anfuehrungszeichen, &, ...) nicht das onclick-Attribut zerschiessen.
        var $list = $('#joinTripToursList').empty();
        tours.forEach(function(t) {
            var color = typeColors[t.event_type] || 'secondary';
            var $row = $('<div>').addClass('card mb-2 border-' + color);
            var $body = $('<div>').addClass('card-body py-2 px-3');
            var $flex = $('<div>').addClass('d-flex justify-content-between align-items-start');
            var $info = $('<div>');

            var isRace = t.event_type === 'Regatta';
            var typeLabel = isRace ? 'Rennveranstaltung' : t.event_type;
            $info.append($('<span>').addClass('badge bg-' + color + ' me-2').text(typeLabel));
            $info.append($('<strong>').text(t.name));
            // Bei Rennen ist "Etappen/km" irrefuehrend → Renntag/Ort zeigen.
            var meta = isRace
                ? ('Renntag ' + (t.start_date || '').slice(0, 10).split('-').reverse().join('.') +
                    (t.location ? ' · ' + t.location : ''))
                : ('Etappen: ' + t.leg_count + ' · ' +
                    Number(t.total_km).toFixed(1).replace('.', ',') + ' km bisher' +
                    (t.location ? ' · ' + t.location : ''));
            $info.append($('<div>').addClass('small text-muted').text(meta));

            var $btn = $('<button>')
                .addClass('btn btn-sm btn-' + color + ' flex-shrink-0 join-tour-btn')
                .attr('type', 'button')
                .html('<i class="bi bi-plus-circle"></i> Anschließen');
            // Closure auf t — sicher gegen Sonderzeichen im Tour-Namen,
            // weil wir den Namen nie durch HTML/onclick-String schleusen.
            (function(tour) {
                $btn.on('click', function() {
                    joinExistingSessionGroup(tour.id, tour.name, tour.event_type);
                });
            })(t);

            $flex.append($info).append($btn);
            $body.append($flex);
            $row.append($body);
            $list.append($row);
        });
        $('#joinTripTours').show();
    });

    $.get(window.APP_BASE_PATH + '/api/trips/active-groups.php', function(data) {
        if (!data.success) return;

        var hasGroups = data.groups && data.groups.length > 0;
        var hasSolo = data.solo_trips && data.solo_trips.length > 0;

        // Gruppen rendern
        if (hasGroups) {
            var groupsHtml = '';
            data.groups.forEach(function(group) {
                var tripsHtml = '';
                group.trips.forEach(function(t) {
                    tripsHtml += '<div class="ms-3 small text-muted">' +
                        '<i class="bi bi-water"></i> ' + t.boat_name +
                        (t.crew ? ' – ' + t.crew : '') + '</div>';
                });
                groupsHtml += '<div class="card mb-2 border-primary">' +
                    '<div class="card-body py-2 px-3">' +
                    '<div class="d-flex justify-content-between align-items-start">' +
                    '<div><strong><i class="bi bi-people-fill text-primary"></i> ' + group.name + '</strong>' +
                    '<span class="badge bg-primary ms-2">' + group.trips.length + ' Boot(e)</span>' +
                    '<div class="small text-muted">seit ' + group.started_at.substring(11, 16) + ' Uhr</div>' +
                    tripsHtml + '</div>' +
                    '<button class="btn btn-sm btn-success flex-shrink-0" onclick="joinExistingGroup(' + group.trip_group_id + ')">' +
                    '<i class="bi bi-plus-circle"></i> Beitreten</button>' +
                    '</div></div></div>';
            });
            $('#joinTripGroupsList').html(groupsHtml);
            $('#joinTripGroups').show();
        } else {
            $('#joinTripGroups').hide();
        }

        // Solo-Trips rendern
        if (hasSolo) {
            var soloHtml = '';
            data.solo_trips.forEach(function(trip) {
                soloHtml += '<div class="card mb-2">' +
                    '<div class="card-body py-2 px-3">' +
                    '<div class="d-flex justify-content-between align-items-center">' +
                    '<div><strong>' + trip.boat_name + '</strong>' +
                    (trip.crew ? '<span class="text-muted ms-2">– ' + trip.crew + '</span>' : '') +
                    '<div class="small text-muted">seit ' + trip.start_time + ' Uhr</div></div>' +
                    '<button class="btn btn-sm btn-outline-primary flex-shrink-0" onclick="joinSoloPaddler(' + trip.id + ')">' +
                    '<i class="bi bi-plus-circle"></i> Anschließen</button>' +
                    '</div></div></div>';
            });
            $('#joinTripSoloList').html(soloHtml);
            $('#joinTripSolo').show();
        } else {
            $('#joinTripSolo').hide();
        }

        if (!hasGroups && !hasSolo) {
            $('#joinTripEmpty').show();
        }

        $('#joinTripLoading').hide();
        $('#joinTripContent').show();
    }).fail(function() {
        $('#joinTripLoading').hide();
        $('#joinTripContent').html('<div class="alert alert-danger">Fehler beim Laden der aktiven Fahrten.</div>').show();
    });
}

/**
 * Tritt einer bestehenden Wanderfahrt/Regatta/Trainingslager bei.
 * Oeffnet Neue-Fahrt-Modal mit session_group_id im Hidden-Field — beim Submit
 * wird nicht an /api/trips/create.php gepostet, sondern an /api/session-groups/join.php.
 * Event-Daten kommen aus der Tour, Fahrtart-Block wird ausgeblendet.
 */
function joinExistingSessionGroup(sessionGroupId, tourName, eventType) {
    bootstrap.Modal.getInstance(document.getElementById('joinTripModal')).hide();
    var boatId = window._joinFromBoatId || null;
    window._joinFromBoatId = null;
    setTimeout(function() {
        openNewTripModal(false, boatId);
        setTimeout(function() {
            $('#trip_session_group_id').val(sessionGroupId);
            $('#trip_session_group_event_type').val(eventType || 'Wanderfahrt');
            // Fahrtart-Auswahl ausblenden — gehört der Tour, nicht dem Anschluss
            $('#sessionTypeBlock').hide();
            $('#wanderfahrtFields, #regattaFields, #trainingslagerFields').hide();
            $('#wanderfahrtFields input, #regattaFields input, #trainingslagerFields input').prop('disabled', true);
            // Strecke, Gewaesser, Rueckkehr, Entfernung kommen vom Original
            applyJoinFieldsVisibility();
            // Banner
            var eventBanner = document.getElementById('tripEventBanner');
            if (eventBanner) {
                var typeIcons = { 'Wanderfahrt': 'bi-map', 'Regatta': 'bi-flag', 'Trainingslager': 'bi-cone-striped' };
                var icon = typeIcons[eventType] || 'bi-geo-alt';
                eventBanner.innerHTML = '<div class="alert alert-success py-2 mb-3">' +
                    '<i class="bi ' + icon + ' me-2"></i>' +
                    '<strong>Du schließt dich der ' + (eventType || 'Tour') + ' "' +
                    $('<div>').text(tourName || '').html() +
                    '" an.</strong><br>' +
                    '<small>Wähle dein Boot, deine Crew und die Start-Uhrzeit. Veranstaltungsdaten kommen automatisch von der Tour.</small>' +
                    '</div>';
                eventBanner.style.display = 'block';
            }
        }, 400);
    }, 300);
}

/**
 * Tritt einer bestehenden Gruppe bei: Schließt Join-Modal, öffnet Neue-Fahrt-Modal mit Gruppen-ID.
 */
function joinExistingGroup(tripGroupId) {
    bootstrap.Modal.getInstance(document.getElementById('joinTripModal')).hide();
    var boatId = window._joinFromBoatId || null;
    window._joinFromBoatId = null;
    setTimeout(function() {
        openNewTripModal(false, boatId);
        // Warte bis Modal offen ist, dann Gruppen-ID setzen
        setTimeout(function() {
            $('#trip_group_id').val(tripGroupId);
            // Strecke/Gewaesser/Rueckkehr/Entfernung kommen aus den bestehenden
            // Trips der Gruppe — der User muss nur Boot + Crew + Start-Zeit eingeben.
            applyJoinFieldsVisibility();
            var eventBanner = document.getElementById('tripEventBanner');
            if (eventBanner) {
                eventBanner.innerHTML = '<div class="alert alert-info py-2 mb-3">' +
                    '<i class="bi bi-people-fill me-2"></i>' +
                    '<strong>Du trittst einer Gruppenfahrt bei.</strong> Wähle dein Boot und deine Crew.' +
                    '</div>';
                eventBanner.style.display = 'block';
            }
        }, 400);
    }, 300);
}

// ── Felder beim Anschluss an Fahrt/Gruppe/Tour aus- oder einblenden ────────
//
// Wenn man sich an etwas Bestehendem anschliesst (Solo-Paddler, Tagesgruppe,
// Wanderfahrt), uebernimmt das Backend die Strecke, Gewaesser und Entfernung
// vom Original-Trip. Die Felder im Modal werden ausgeblendet, damit der User
// nur Boot, Crew und Start-Uhrzeit eingeben muss.
// Rueckkehr-Datum/-Uhrzeit bleibt offen (jede Anschluss-Variante laeuft
// offen weiter und wird per "Fahrt beenden" geschlossen).
//
function applyJoinFieldsVisibility() {
    // Start-Datum/-Zeit ausblenden — sie bleiben aktiv (Default "jetzt"
    // wurde von openNewTripModal vorbelegt) und gehen so im POST mit.
    $('#trip_start_date').closest('.row').hide();

    // Rueckkehr-Datum/-Zeit ausblenden + disabled (kein Wert noetig)
    $('#trip_end_date').closest('.row').hide();
    $('#trip_end_date, #trip_end_time').prop('disabled', true).val('');

    // Strecke ausblenden + disabled (Backend vererbt vom Original-Trip)
    $('#trip_route').closest('.mb-3').hide();
    $('#trip_route, #trip_route_id').prop('disabled', true).val('');

    // Gewaesser ausblenden + disabled
    $('#water_field_container').hide();
    $('#trip_water, #trip_water_id').prop('disabled', true).val('');

    // Entfernung-Container bei Anschluss nie sichtbar
    $('#trip_distance_container').hide();
    $('#trip_distance').prop('disabled', true).val('');
}

function resetJoinFieldsVisibility() {
    $('#trip_start_date').closest('.row').show();

    $('#trip_end_date').closest('.row').show();
    $('#trip_end_date, #trip_end_time').prop('disabled', false);

    $('#trip_route').closest('.mb-3').show();
    $('#trip_route, #trip_route_id').prop('disabled', false);

    // water_field_container wird vom autocomplete-Modul wieder gesteuert;
    // hier nur die Inputs reaktivieren
    $('#trip_water, #trip_water_id').prop('disabled', false);

    // trip_distance_container wird von openNewTripModal je nach Backlog gesteuert
    $('#trip_distance').prop('disabled', false);
}

// ── Fahrtart-UI: Toggle + Vereinsboot-Warnung ─────────────────────────────
//
// Steuert das Ein-/Ausblenden der Sub-Container fuer Wanderfahrt/Regatta/
// Trainingslager und blendet den Vereinsboot-Hinweis ein, sobald der Bootname
// mit CLUB_BOAT_PREFIX startet.
//
(function() {
    function clubPrefix() {
        return (window.FahrtenbuchConfig && window.FahrtenbuchConfig.clubBoatPrefix)
            ? window.FahrtenbuchConfig.clubBoatPrefix : '';
    }

    function isClubBoatJs(name) {
        if (!name || !clubPrefix()) return false;
        return name.toUpperCase().startsWith(clubPrefix().toUpperCase());
    }

    function updateSessionTypeUI() {
        var st = $('input[name="session_type"]:checked').val() || 'Normal';
        var $wf = $('#wanderfahrtFields');
        var $rg = $('#regattaFields');
        var $tl = $('#trainingslagerFields');

        // Alle Sub-Container disabled + hidden zuruecksetzen
        [$wf, $rg, $tl].forEach(function($box) {
            $box.find('input, select, textarea').prop('disabled', true);
            $box.hide();
        });

        // Oberes "Rueckkehr-Datum/-Uhrzeit" Zeilen-Toggle: Bei Wanderfahrt/Regatta/
        // Trainingslager macht es keinen Sinn, daneben noch ein zweites Enddatum
        // zu fordern — End-Datum wird im Sub-Container erfasst.
        var hideClassicEnd = (st === 'Wanderfahrt' || st === 'Trainingslager' || st === 'Regatta');
        var $classicEnd = $('#trip_end_date').closest('.row');
        if (hideClassicEnd) {
            $classicEnd.hide();
            $('#trip_end_date, #trip_end_time').prop('disabled', true).val('');
        } else {
            $classicEnd.show();
            $('#trip_end_date, #trip_end_time').prop('disabled', false);
        }

        if (st === 'Wanderfahrt') {
            $wf.show().find('input, select, textarea').prop('disabled', false);
            $('#wf_event_name').prop('required', true);
            updateVereinsbootWarnung();
        } else if (st === 'Regatta') {
            $rg.show().find('input, select, textarea').prop('disabled', false);
            $('#rg_event_name').prop('required', true);
        } else if (st === 'Trainingslager') {
            $tl.show().find('input, select, textarea').prop('disabled', false);
            $('#tl_event_name').prop('required', true);
        } else {
            // Normal / Schulung — keine zusaetzlichen Felder
            $('#wf_event_name, #rg_event_name, #tl_event_name').prop('required', false);
        }
    }

    function updateVereinsbootWarnung() {
        var boatName = $('#trip_boat').val() || '';
        var st = $('input[name="session_type"]:checked').val() || 'Normal';
        var shouldShow = (st === 'Wanderfahrt') && isClubBoatJs(boatName);
        if (shouldShow) {
            $('#vereinsbootWarning').show();
            $('#vereinsbootAck').prop('required', true);
        } else {
            $('#vereinsbootWarning').hide();
            $('#vereinsbootAck').prop('required', false).prop('checked', false);
        }
    }

    // Beim Modal-Open: Default Normal, alles sauber zuruecksetzen
    $(document).on('show.bs.modal', '#newTripModal', function() {
        $('#st_normal').prop('checked', true);
        updateSessionTypeUI();
    });

    // Fahrtart-Wechsel
    $(document).on('change', 'input[name="session_type"]', updateSessionTypeUI);

    // Bootname-Aenderungen (manuelle Eingabe + Autocomplete-Auswahl)
    $(document).on('input change kh-ac-selected', '#trip_boat', updateVereinsbootWarnung);
})();

/**
 * Schließt sich einem Solo-Paddler an: Schließt Join-Modal, öffnet Neue-Fahrt-Modal.
 * Beim Speichern wird eine neue Gruppe erstellt und beide Fahrten zugeordnet.
 */
function joinSoloPaddler(tripId) {
    bootstrap.Modal.getInstance(document.getElementById('joinTripModal')).hide();
    var boatId = window._joinFromBoatId || null;
    window._joinFromBoatId = null;
    setTimeout(function() {
        openNewTripModal(false, boatId);
        setTimeout(function() {
            // Solo-Trip-ID im Hidden Field speichern
            if (!document.getElementById('trip_join_trip_id')) {
                $('#newTripForm').append('<input type="hidden" id="trip_join_trip_id" name="join_trip_id">');
            }
            $('#trip_join_trip_id').val(tripId);
            // Strecke/Gewaesser/Rueckkehr/Entfernung kommen vom Solo-Trip
            applyJoinFieldsVisibility();
            var eventBanner = document.getElementById('tripEventBanner');
            if (eventBanner) {
                eventBanner.innerHTML = '<div class="alert alert-info py-2 mb-3">' +
                    '<i class="bi bi-person-plus me-2"></i>' +
                    '<strong>Du schließt dich einem Paddler an.</strong> Eine Gruppe wird automatisch erstellt.' +
                    '</div>';
                eventBanner.style.display = 'block';
            }
        }, 400);
    }, 300);
}
