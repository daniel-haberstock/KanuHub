<!--
  Wanderfahrt-Status-Modal — zeigt aktive Tour eines Mitglieds mit allen Etappen
  und den Aktionen "Etappe abschliessen" / "Tour beenden".

  Wird in statistik/index.php inkludiert. Befuellung erfolgt via wanderfahrt.js
  beim Klick auf die Dashboard-Card (#activeWanderfahrtCard).
-->
<div class="modal fade" id="wanderfahrtModal" tabindex="-1" aria-labelledby="wanderfahrtModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="wanderfahrtModalLabel">
                    <i class="bi bi-map"></i> Wanderfahrt verwalten
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Schliessen"></button>
            </div>
            <div class="modal-body" id="wanderfahrtModalBody">
                <div class="text-center text-muted py-5">
                    <div class="spinner-border" role="status"></div>
                    <div class="mt-2">Lade Tour…</div>
                </div>
            </div>
            <div class="modal-footer" id="wanderfahrtModalFooter">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Schliessen</button>
            </div>
        </div>
    </div>
</div>

<!-- Sub-Modal: Etappe abschliessen -->
<div class="modal fade" id="wanderfahrtLegModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-flag"></i> Etappe abschliessen</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="wfLegForm">
                    <input type="hidden" id="wfLeg_groupId" name="session_group_id">
                    <input type="hidden" id="wfLeg_finishTour" name="finish_tour" value="0">
                    <div class="mb-3">
                        <label for="wfLeg_distance" class="form-label required">Strecke heute (km)</label>
                        <input type="number" class="form-control form-control-lg" id="wfLeg_distance" name="distance" step="0.1" min="0" required>
                    </div>
                    <div class="row">
                        <div class="col-6 mb-3">
                            <label for="wfLeg_end_date" class="form-label">Ende Datum</label>
                            <input type="date" class="form-control" id="wfLeg_end_date" name="end_date">
                        </div>
                        <div class="col-6 mb-3">
                            <label for="wfLeg_end_time" class="form-label">Ende Uhrzeit</label>
                            <input type="time" class="form-control" id="wfLeg_end_time" name="end_time">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="wfLeg_route" class="form-label">Strecke / Etappe (optional)</label>
                        <input type="text" class="form-control" id="wfLeg_route" name="route_custom" placeholder="z.B. Passau-Linz">
                    </div>
                    <div id="wfLegResult"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Abbrechen</button>
                <button type="button" class="btn btn-primary" id="wfLegSubmitBtn">
                    <i class="bi bi-arrow-right-circle"></i> Etappe abschliessen
                </button>
            </div>
        </div>
    </div>
</div>
