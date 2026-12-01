<!-- Modal: Fahrt beenden -->
<div class="modal fade" id="endTripModal" tabindex="-1" aria-labelledby="endTripModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable" id="endTripModalDialog">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title" id="endTripModalLabel">
                    <i class="bi bi-stop-circle"></i> Fahrt beenden
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Schließen"></button>
            </div>
            <div class="modal-body">
                <form id="endTripForm">
                    <input type="hidden" id="end_trip_id" name="trip_id">
                    <input type="hidden" id="end_trip_is_trailer" name="is_trailer">
                    <input type="hidden" id="end_trip_source_table" name="source_table">

                    <div class="row g-4">
                        <!-- Linke Spalte: Formularfelder (immer sichtbar) -->
                        <div class="col-12" id="endTripFormCol">

                            <!-- Fahrt-Informationen -->
                            <div class="card mb-3">
                                <div class="card-body">
                                    <h6 class="card-subtitle mb-2 text-muted">Fahrt-Details</h6>
                                    <div id="tripDetails">
                                        <!-- Wird dynamisch gefüllt -->
                                    </div>
                                </div>
                            </div>

                            <!-- Rückkehr-Datum und Uhrzeit -->
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <label for="end_trip_end_date" class="form-label required">Rückkehr-Datum</label>
                                    <input type="date" class="form-control form-control-lg" id="end_trip_end_date" name="end_date" required>
                                </div>
                                <div class="col-md-6">
                                    <label for="end_trip_end_time" class="form-label required">Rückkehr-Uhrzeit</label>
                                    <input type="time" class="form-control form-control-lg time-picker-touch"
                                           id="end_trip_end_time" name="end_time" required>
                                </div>
                            </div>

                            <!-- Strecke -->
                            <div class="mb-3">
                                <label for="end_trip_route" class="form-label required">Strecke</label>
                                <input type="text" class="form-control kh-ac-input" id="end_trip_route" name="route_custom"
                                       data-ac-source="routes" autocomplete="off" placeholder="Freie Eingabe oder aus Liste wählen" required>
                                <input type="hidden" id="end_trip_route_id" name="route_id">
                            </div>

                            <!-- Entfernung -->
                            <div class="mb-3">
                                <label for="end_trip_distance" class="form-label required">Entfernung (km)</label>
                                <input type="text" inputmode="decimal" class="form-control" id="end_trip_distance"
                                       name="distance" pattern="[0-9]+([.,][0-9]+)?" placeholder="z.B. 12,5" required>
                            </div>

                            <!-- Notizen -->
                            <div class="mb-1">
                                <label for="end_trip_notes" class="form-label">Notizen zur Fahrt</label>
                                <textarea class="form-control" id="end_trip_notes" name="trip_notes" rows="3"
                                          placeholder="Was war besonders? Sonnenaufgang, Sonnenuntergang, Vollmondfahrt …"></textarea>
                            </div>

                        </div>

                        <!-- Mittlere Spalte: Gruppenfahrt (nur sichtbar bei Gruppenfahrt) -->
                        <div class="col-12" id="endTripGroupCol" style="display: none;">
                            <div id="group_end_section">
                                <h6><i class="bi bi-people-fill text-primary"></i> Gruppenfahrt beenden</h6>
                                <p class="text-muted small mb-3">
                                    Strecke, Kilometer und Rückkehrzeit werden für alle ausgewählten Fahrten übernommen.
                                    Nicht angehakte Fahrten bleiben aktiv.
                                </p>
                                <div id="group_trips_list">
                                    <!-- Dynamisch von trips.js befüllt -->
                                </div>
                            </div>
                        </div>

                        <!-- Dritte Spalte: Zuletzt gefahrene Strecken (nur Einzelfahrt, nur wenn Daten vorhanden) -->
                        <div class="col-12" id="endTripRecentRoutesCol" style="display: none;">
                            <div class="card h-100">
                                <div class="card-body">
                                    <h6 class="card-subtitle mb-3 text-muted">
                                        <i class="bi bi-clock-history"></i> Zuletzt gefahren
                                    </h6>
                                    <div class="d-flex flex-column gap-2" id="recentRoutesList">
                                        <!-- Dynamisch von trips.js befüllt -->
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Rechte Spalte: Erlebnisse (nur bei Einzelfahrt) -->
                        <div class="col-12" id="endTripTagsCol" style="display: none;">
                            <div class="card h-100">
                                <div class="card-body">
                                    <h6 class="card-subtitle mb-3 text-muted">
                                        <i class="bi bi-stars"></i> Wie war's?
                                    </h6>
                                    <div class="d-flex flex-column gap-2">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="trip_experiences[]" value="alles-super" id="exp_alles_super">
                                            <label class="form-check-label" for="exp_alles_super">⭐ Alles Super</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="trip_experiences[]" value="wind" id="exp_wind">
                                            <label class="form-check-label" for="exp_wind">💨 Starker Wind</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="trip_experiences[]" value="wellen" id="exp_wellen">
                                            <label class="form-check-label" for="exp_wellen">🌊 Starke Wellen</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="trip_experiences[]" value="sonnenbrand" id="exp_sonnenbrand">
                                            <label class="form-check-label" for="exp_sonnenbrand">☀️ Sonnenbrand geholt</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="trip_experiences[]" value="regen" id="exp_regen">
                                            <label class="form-check-label" for="exp_regen">🌧️ Nass durch Regen</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="trip_experiences[]" value="gekentert" id="exp_gekentert">
                                            <label class="form-check-label" for="exp_gekentert">🛶 Gekentert</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="trip_experiences[]" value="stechmuecke" id="exp_stechmuecke">
                                            <label class="form-check-label" for="exp_stechmuecke">🦟 Mückenstiche</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="trip_experiences[]" value="nebel" id="exp_nebel">
                                            <label class="form-check-label" for="exp_nebel">🌫️ Nebel / Nieselregen</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="trip_experiences[]" value="gegenwind" id="exp_gegenwind">
                                            <label class="form-check-label" for="exp_gegenwind">🌬️ Gegenwind</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="trip_experiences[]" value="neue-strecke" id="exp_neue_strecke">
                                            <label class="form-check-label" for="exp_neue_strecke">🗺️ Neue Strecke</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="trip_experiences[]" value="sehr-anstrengend" id="exp_anstrengend">
                                            <label class="form-check-label" for="exp_anstrengend">💪 Sehr anstrengend</label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                    </div>

                </form>
            </div>
            <div class="modal-footer justify-content-between">
                <button type="button" class="btn btn-outline-danger" id="abortTripBtn">
                    <i class="bi bi-x-circle me-1"></i>Fahrt abbrechen
                </button>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Schließen</button>
                    <button type="button" class="btn btn-success" id="endTripBtn">Fahrt beenden</button>
                </div>
            </div>
        </div>
    </div>
</div>
