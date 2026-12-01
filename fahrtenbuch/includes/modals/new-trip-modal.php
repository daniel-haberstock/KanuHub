<!-- Modal: Neue Fahrt beginnen -->
<div class="modal fade" id="newTripModal" tabindex="-1" aria-labelledby="newTripModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="newTripModalLabel">
                    <i class="bi bi-play-circle"></i> Neue Fahrt beginnen
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Schließen"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <!-- Linke Spalte: Formular -->
                    <div id="tripFormCol" class="col-12">
                        <form id="newTripForm">
                            <input type="hidden" id="trip_boat_id" name="boat_id">
                            <input type="hidden" id="trip_boat_type" name="boat_type">
                            <input type="hidden" id="trip_is_backlog" name="is_backlog" value="0">
                            <!-- Gruppen-/Event-Daten (von events.js oder join-trip befüllt) -->
                            <input type="hidden" id="trip_group_id" name="trip_group_id">
                            <input type="hidden" id="trip_group_source_id" name="source_id">
                            <input type="hidden" id="trip_group_source_type" name="source_type">
                            <input type="hidden" id="trip_group_name" name="group_name">
                            <!-- Beitritt zu existierender Wanderfahrt/Regatta -->
                            <input type="hidden" id="trip_session_group_id" name="session_group_id">
                            <input type="hidden" id="trip_session_group_event_type" name="event_type_inherited">

                            <!-- Event-Banner (wird dynamisch von events.js/trips.js befüllt) -->
                            <div id="tripEventBanner" style="display: none;"></div>

                            <!-- Bootsauswahl -->
                            <div class="mb-3">
                                <label for="trip_boat" class="form-label required">Boot</label>
                                <input type="text" class="form-control kh-ac-input" id="trip_boat" name="boat_name"
                                       data-ac-source="boats" autocomplete="off" placeholder="Boot auswählen oder Namen eingeben" required>
                                <small class="form-text text-muted">Boot aus Liste wählen oder frei eingeben (z.B. externes Boot)</small>
                            </div>

                            <!-- Fremdboot (nur sichtbar, wenn der Name nicht im Bootsbestand ist) -->
                            <div class="row mb-3 g-2" id="tripForeignBoatFields" style="display:none">
                                <div class="col-12">
                                    <div class="alert alert-secondary py-2 mb-1 small">
                                        <i class="bi bi-info-circle"></i> <strong>Fremdboot</strong> – nicht im Bootsbestand.
                                        Ein Admin kann die Fahrt später einem angelegten Boot zuordnen.
                                    </div>
                                </div>
                                <div class="col-md-7">
                                    <label for="trip_boat_type_custom" class="form-label">Bootstyp (optional)</label>
                                    <select class="form-select" id="trip_boat_type_custom" name="boat_type_custom" disabled>
                                        <option value="">– unbekannt –</option>
                                        <option>Kajak</option>
                                        <option>Seekajak</option>
                                        <option>Canadier</option>
                                        <option>SUP</option>
                                        <option>Sonstiges</option>
                                    </select>
                                </div>
                                <div class="col-md-5">
                                    <label for="trip_boat_seats_custom" class="form-label">Sitzplätze</label>
                                    <input type="number" class="form-control" id="trip_boat_seats_custom" name="boat_seats_custom"
                                           min="1" max="10" value="2" disabled>
                                </div>
                            </div>

                            <!-- Start-Datum und Uhrzeit -->
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <label for="trip_start_date" class="form-label required">Start-Datum</label>
                                    <input type="date" class="form-control form-control-lg" id="trip_start_date" name="start_date" required>
                                </div>
                                <div class="col-md-6">
                                    <label for="trip_start_time" class="form-label required">Start-Uhrzeit</label>
                                    <input type="time" class="form-control form-control-lg time-picker-touch"
                                           id="trip_start_time" name="start_time" required>
                                </div>
                            </div>

                            <!-- Rückkehr-Datum und Uhrzeit -->
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <label for="trip_end_date" class="form-label">Rückkehr-Datum</label>
                                    <input type="date" class="form-control form-control-lg" id="trip_end_date" name="end_date">
                                </div>
                                <div class="col-md-6">
                                    <label for="trip_end_time" class="form-label">Rückkehr-Uhrzeit</label>
                                    <input type="time" class="form-control form-control-lg time-picker-touch"
                                           id="trip_end_time" name="end_time">
                                </div>
                            </div>

                            <!-- Strecke -->
                            <div class="mb-3">
                                <label for="trip_route" class="form-label">Strecke</label>
                                <input type="text" class="form-control kh-ac-input" id="trip_route" name="route_custom"
                                       data-ac-source="routes" autocomplete="off" placeholder="Freie Eingabe oder aus Liste wählen">
                                <input type="hidden" id="trip_route_id" name="route_id">
                            </div>

                            <!-- Gewässer (nur bei manueller Strecken-Eingabe) -->
                            <div class="mb-3" id="water_field_container" style="display: none;">
                                <label for="trip_water" class="form-label">Gewässer</label>
                                <input type="text" class="form-control kh-ac-input" id="trip_water" name="water_custom"
                                       data-ac-source="waters" autocomplete="off" placeholder="Gewässer eingeben" value="Bodensee">
                                <input type="hidden" id="trip_water_id" name="water_id">
                                <small class="form-text text-muted">Gewässer aus Liste wählen oder frei eingeben</small>
                            </div>

                            <!-- Entfernung (nur bei Backlog sichtbar) -->
                            <div class="mb-3" id="trip_distance_container" style="display: none;">
                                <label for="trip_distance" class="form-label">Entfernung (km)</label>
                                <input type="number" class="form-control form-control-lg" id="trip_distance"
                                       name="distance" step="0.1" min="0" placeholder="z.B. 12.5">
                            </div>

                            <!-- Fahrtart (Normal / Wanderfahrt / Regatta / Trainingslager / Schulung) -->
                            <div class="mb-3 border-top pt-3" id="sessionTypeBlock">
                                <label class="form-label fw-semibold">
                                    <i class="bi bi-tag"></i> Fahrtart
                                </label>
                                <div class="btn-group flex-wrap" role="group" aria-label="Fahrtart" id="sessionTypeGroup">
                                    <input type="radio" class="btn-check" name="session_type" id="st_normal" value="Normal" checked>
                                    <label class="btn btn-outline-secondary btn-sm" for="st_normal">Normal</label>
                                    <input type="radio" class="btn-check" name="session_type" id="st_wander" value="Wanderfahrt">
                                    <label class="btn btn-outline-secondary btn-sm" for="st_wander"><i class="bi bi-map"></i> Wanderfahrt</label>
                                    <input type="radio" class="btn-check" name="session_type" id="st_regatta" value="Regatta">
                                    <label class="btn btn-outline-secondary btn-sm" for="st_regatta"><i class="bi bi-flag"></i> Rennveranstaltung</label>
                                    <input type="radio" class="btn-check" name="session_type" id="st_tlager" value="Trainingslager">
                                    <label class="btn btn-outline-secondary btn-sm" for="st_tlager"><i class="bi bi-cone-striped"></i> Trainingslager</label>
                                    <input type="radio" class="btn-check" name="session_type" id="st_schulung" value="Schulung">
                                    <label class="btn btn-outline-secondary btn-sm" for="st_schulung"><i class="bi bi-mortarboard"></i> Schulung</label>
                                </div>
                            </div>

                            <!-- Wanderfahrt-spezifische Felder (collapsible) -->
                            <div class="mb-3 p-3 bg-light rounded border" id="wanderfahrtFields" style="display:none;">
                                <div class="alert alert-info py-2 mb-3">
                                    <i class="bi bi-info-circle-fill"></i>
                                    Wanderfahrten laufen ueber mehrere Tage. Du beendest spaeter pro Tag eine Etappe und schliesst die Tour am Ende ueber dein Mitglied-Profil ab.
                                </div>
                                <div class="mb-2">
                                    <label for="wf_event_name" class="form-label required">Veranstaltung / Tour-Name</label>
                                    <input type="text" class="form-control" id="wf_event_name" name="event_name" placeholder="z.B. Donautour 2026" maxlength="255">
                                </div>
                                <div class="row">
                                    <div class="col-md-6 mb-2">
                                        <label for="wf_location" class="form-label">Zielort / Region</label>
                                        <input type="text" class="form-control" id="wf_location" name="location" placeholder="z.B. Passau-Wien" maxlength="255">
                                    </div>
                                    <div class="col-md-6 mb-2">
                                        <label for="wf_planned_end" class="form-label">Geplantes Ende</label>
                                        <input type="date" class="form-control" id="wf_planned_end" name="end_date">
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-6 mb-2">
                                        <label for="wf_planned_distance" class="form-label">Geplante Gesamtstrecke (km)</label>
                                        <input type="number" class="form-control" id="wf_planned_distance" name="planned_distance" step="0.1" min="0" placeholder="z.B. 250">
                                    </div>
                                    <div class="col-md-6 mb-2">
                                        <label for="wf_organizer" class="form-label">Organisator (optional)</label>
                                        <input type="text" class="form-control" id="wf_organizer" name="organizer" maxlength="255">
                                    </div>
                                </div>
                                <div class="alert alert-warning py-2 mt-2 mb-0" id="vereinsbootWarning" style="display:none;">
                                    <i class="bi bi-exclamation-triangle-fill"></i>
                                    <strong>Vereinsboot</strong> &mdash; Uebernachtausleihe muss mit dem Vorstand abgesprochen sein.
                                    <div class="form-check mt-2">
                                        <input type="checkbox" class="form-check-input" id="vereinsbootAck" name="vereinsboot_acknowledged" value="1">
                                        <label class="form-check-label small" for="vereinsbootAck">
                                            Ich habe die Ausleihe mit dem Vorstand abgesprochen.
                                        </label>
                                    </div>
                                </div>
                            </div>

                            <!-- Rennveranstaltung-spezifische Felder (collapsible) -->
                            <div class="mb-3 p-3 bg-light rounded border" id="regattaFields" style="display:none;">
                                <div class="alert alert-info py-2 mb-3 small">
                                    <i class="bi bi-info-circle-fill"></i>
                                    <strong>Live starten:</strong> wie eine Wanderfahrt — die Veranstaltung bleibt offen, weitere Boote
                                    können sich anschließen. Platzierung/Klasse/Zeit/km trägt <strong>jeder beim Beenden</strong>
                                    seiner eigenen Fahrt ein.<br>
                                    <strong>Nachtragen</strong> (über „Fahrt nachtragen"): alles auf einmal — Renntag + Ergebnis,
                                    danach ist nichts mehr offen.
                                </div>
                                <div class="alert alert-warning py-2 mb-3 small">
                                    <i class="bi bi-people-fill"></i>
                                    <strong>Ein Eintrag = ein Boot.</strong> Das Ergebnis gilt für dieses Boot und seine Crew
                                    (Mannschaftsboot K2/K4 teilt Platz/Zeit). Es gibt kein gemeinsames „für alle beenden".
                                </div>
                                <div class="mb-2">
                                    <label for="rg_event_name" class="form-label required">Veranstaltung</label>
                                    <input type="text" class="form-control" id="rg_event_name" name="event_name" placeholder="z.B. Bodensee-Marathon 2026" maxlength="255">
                                </div>
                                <div class="row">
                                    <div class="col-md-6 mb-2">
                                        <label for="rg_location" class="form-label">Ort</label>
                                        <input type="text" class="form-control" id="rg_location" name="location" placeholder="z.B. Konstanz" maxlength="255">
                                    </div>
                                    <div class="col-md-6 mb-2">
                                        <label for="rg_organizer" class="form-label">Veranstalter (optional)</label>
                                        <input type="text" class="form-control" id="rg_organizer" name="organizer" maxlength="255">
                                    </div>
                                </div>
                            </div>

                            <!-- Trainingslager-Felder (analog zu Wanderfahrt, kompakter) -->
                            <div class="mb-3 p-3 bg-light rounded border" id="trainingslagerFields" style="display:none;">
                                <div class="mb-2">
                                    <label for="tl_event_name" class="form-label required">Trainingslager-Name</label>
                                    <input type="text" class="form-control" id="tl_event_name" name="event_name" placeholder="z.B. Trainingslager Gardasee 2026" maxlength="255">
                                </div>
                                <div class="row">
                                    <div class="col-md-6 mb-2">
                                        <label for="tl_location" class="form-label">Ort</label>
                                        <input type="text" class="form-control" id="tl_location" name="location" maxlength="255">
                                    </div>
                                    <div class="col-md-6 mb-2">
                                        <label for="tl_planned_end" class="form-label">Geplantes Ende</label>
                                        <input type="date" class="form-control" id="tl_planned_end" name="end_date">
                                    </div>
                                </div>
                            </div>

                            <!-- Crew -->
                            <div id="crewContainer">
                                <!-- Wird dynamisch gefüllt basierend auf Bootstyp -->
                            </div>

                            <!-- Warnungen -->
                            <div id="trip_warnings"></div>

                            <!-- GPS-Tracker (wird per JS ein-/ausgeblendet) -->
                            <div id="trackerSection" style="display:none;" class="mt-3 border-top pt-3">
                                <label class="form-label fw-semibold">
                                    <i class="bi bi-geo-alt-fill text-success"></i> GPS-Tracker verwenden
                                    <span class="fw-normal text-muted small">(optional)</span>
                                </label>
                                <div id="trackerList">
                                    <div class="text-muted small"><i class="bi bi-arrow-repeat"></i> Tracker werden geladen…</div>
                                </div>
                                <input type="hidden" id="selected_tracker_id" name="tracker_id" value="">
                                <small class="text-muted d-block mt-1">
                                    <i class="bi bi-info-circle"></i>
                                    Aufzeichnung startet automatisch, sobald ihr das Bootshaus verlasst.
                                </small>
                            </div>

                        </form>
                    </div>

                    <!-- Rechte Spalte: Boot-Steckbrief (wird per JS ein-/ausgeblendet) -->
                    <div id="tripBoatInfoCol" class="col-12 col-md-5" style="display: none;">
                        <div class="card bg-light border-0 h-100">
                            <div class="card-body">
                                <h6 class="card-title mb-3">
                                    <i class="bi bi-info-circle text-primary"></i> Boot-Steckbrief
                                </h6>
                                <div id="tripBoatInfoImg" class="text-center mb-3" style="display: none;">
                                    <img src="" alt="Boot" class="img-fluid rounded" style="max-height: 120px;">
                                </div>
                                <div id="tripBoatInfoContent">
                                    <!-- Dynamisch befüllt -->
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Abbrechen</button>
                <button type="button" class="btn btn-primary" id="saveTripBtn">Fahrt beginnen</button>
            </div>
        </div>
    </div>
</div>
