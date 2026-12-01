<!--
  Competition-Result-Modal — Wettkampf-Ergebnis zu einem Trip eintragen
  (oder bestehendes Ergebnis aktualisieren).

  Wird sowohl in statistik/index.php als auch in admin/trips.php inkludiert.
  Aufruf via competition.js: KH_Competition.open(tripId, existingResult)
-->
<div class="modal fade" id="competitionResultModal" tabindex="-1" aria-labelledby="crModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="crModalLabel">
                    <i class="bi bi-trophy"></i> Wettkampf-Ergebnis eintragen
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Schliessen"></button>
            </div>
            <div class="modal-body">
                <!-- Trip-Info (read-only, befuellt per JS) -->
                <div class="alert alert-light border mb-3" id="cr_tripInfo">
                    <div class="text-muted small">Trip-Daten werden geladen…</div>
                </div>

                <form id="crForm">
                    <input type="hidden" id="cr_trip_id" name="trip_id">

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="cr_discipline" class="form-label required">Disziplin</label>
                            <input type="text" class="form-control" id="cr_discipline" name="discipline"
                                   list="cr_disciplineList" required maxlength="100"
                                   placeholder="z.B. Marathon, Sprint, SUP-Race">
                            <datalist id="cr_disciplineList">
                                <option value="Sprint">
                                <option value="Marathon">
                                <option value="Slalom">
                                <option value="Wildwasser">
                                <option value="SUP-Race">
                                <option value="Drachenboot">
                                <option value="Stadt-Sprint">
                            </datalist>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="cr_boat_class" class="form-label">Bootsklasse</label>
                            <input type="text" class="form-control" id="cr_boat_class" name="boat_class"
                                   list="cr_boatClassList" maxlength="50"
                                   placeholder="z.B. K1, K2, C1">
                            <datalist id="cr_boatClassList">
                                <option value="K1">
                                <option value="K2">
                                <option value="K4">
                                <option value="C1">
                                <option value="C2">
                                <option value="C4">
                                <option value="SUP 12'6&quot;">
                                <option value="SUP 14'">
                                <option value="Drachenboot">
                            </datalist>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label for="cr_placement" class="form-label">Platzierung <span class="text-muted">(optional)</span></label>
                            <input type="number" class="form-control" id="cr_placement" name="placement"
                                   min="1" step="1" placeholder="z.B. 1">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label for="cr_participants" class="form-label">von … Teilnehmern <span class="text-muted">(optional)</span></label>
                            <input type="number" class="form-control" id="cr_participants" name="participants_total"
                                   min="1" step="1" placeholder="z.B. 24">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label for="cr_age_class" class="form-label">Altersklasse</label>
                            <input type="text" class="form-control" id="cr_age_class" name="age_class"
                                   list="cr_ageClassList" maxlength="50"
                                   placeholder="optional">
                            <datalist id="cr_ageClassList">
                                <option value="Junior">
                                <option value="Senior">
                                <option value="AK30">
                                <option value="AK40">
                                <option value="AK50">
                                <option value="AK60">
                            </datalist>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Renn-Zeit (HH:MM:SS)</label>
                        <div class="d-flex gap-2 align-items-center" style="max-width: 350px;">
                            <input type="number" class="form-control text-center" id="cr_time_h" min="0" max="99" placeholder="HH" style="width:6em;">
                            <span class="fw-bold">:</span>
                            <input type="number" class="form-control text-center" id="cr_time_m" min="0" max="59" placeholder="MM" style="width:6em;">
                            <span class="fw-bold">:</span>
                            <input type="number" class="form-control text-center" id="cr_time_s" min="0" max="59" placeholder="SS" style="width:6em;">
                            <input type="hidden" id="cr_race_time_seconds" name="race_time_seconds">
                        </div>
                        <small class="text-muted">Leer lassen, falls keine Zeitmessung.</small>
                    </div>

                    <div class="mb-3" style="max-width: 220px;">
                        <label for="cr_distance" class="form-label">Gefahrene km <span class="text-muted">(optional)</span></label>
                        <div class="input-group">
                            <input type="number" class="form-control" id="cr_distance" name="distance"
                                   min="0" step="0.1" inputmode="decimal" placeholder="z.B. 6,5">
                            <span class="input-group-text">km</span>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="cr_notes" class="form-label">Notizen (optional)</label>
                        <textarea class="form-control" id="cr_notes" name="notes" rows="2"
                                  placeholder="z.B. Wind, technische Probleme, Pace, ..."></textarea>
                    </div>

                    <div id="cr_result"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Abbrechen</button>
                <button type="button" class="btn btn-primary" id="cr_submitBtn">
                    <i class="bi bi-check-circle"></i> Speichern
                </button>
            </div>
        </div>
    </div>
</div>
