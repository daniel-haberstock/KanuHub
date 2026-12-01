<?php
/**
 * Mitglieder-Login Modal — CLASSIC-Layout (Bootstrap-Design wie Original).
 * Form-POST zu /statistik/ (Original-Fahrtenbuch-Logik).
 *
 * Die v2-Variante mit kh-modal-Klassen liegt in member-login-modal.php.
 */
?>
<!-- ── Mitglieder-Login Modal (classic) ────────────────────────────── -->
<div class="modal fade" id="memberLoginModal" tabindex="-1" aria-labelledby="memberLoginModalLabel">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 420px;">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="memberLoginModalLabel">
                    <i class="bi bi-person-circle"></i> Mitglieder-Bereich
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <p class="text-muted small mb-3">
                    Melde dich mit deinen Webseiten-Zugangsdaten an, um auf deine Statistiken,
                    den Arbeitsdienst und die Bootsverwaltung zuzugreifen.
                </p>
                <!-- Fehlermeldung (wird per JS befüllt) -->
                <div id="memberLoginError" class="alert alert-danger py-2 d-none">
                    <i class="bi bi-exclamation-circle"></i> <span id="memberLoginErrorText"></span>
                </div>
                <form id="memberLoginForm"
                      action="<?= defined('APP_BASE_PATH') ? APP_BASE_PATH : '' ?>/statistik/"
                      method="POST" autocomplete="off">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">E-Mail-Adresse</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                            <input type="email" class="form-control" name="email" id="memberLoginEmail"
                                   placeholder="E-Mail Adresse" readonly onfocus="this.removeAttribute('readonly');"
                                   required autofocus autocomplete="new-password">
                        </div>
                    </div>
                    <div class="mb-4">
                        <label class="form-label fw-semibold">Passwort</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="bi bi-key"></i></span>
                            <input type="password" class="form-control" name="password"
                                   id="memberLoginPassword"
                                   placeholder="Passwort" autocomplete="one-time-code" required>
                        </div>
                    </div>
                    <div class="d-grid">
                        <button type="submit" class="btn btn-primary btn-lg" id="memberLoginBtn">
                            <i class="bi bi-box-arrow-in-right"></i> Anmelden &amp; zum Mitglieder-Bereich
                        </button>
                    </div>
                </form>
            </div>
            <div class="modal-footer justify-content-center py-2">
                <small class="text-muted">
                    <i class="bi bi-info-circle"></i>
                    Zugangsdaten von der Vereinswebseite verwenden
                </small>
            </div>
        </div>
    </div>
</div>
