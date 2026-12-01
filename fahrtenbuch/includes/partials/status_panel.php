<?php
// Task 06: status_panel.php — Auf dem Wasser, Reservierungen, Schäden
?>
<div class="kh-status-panel" id="statusPanel">

    <!-- Auf dem Wasser -->
    <section class="kh-sp-section">
        <div class="kh-sp-heading kh-sp-heading--teal">
            <span class="kh-live-dot"></span>
            <span>Auf dem Wasser</span>
            <span class="kh-sp-count" id="countOnWater">0</span>
        </div>
        <div id="activeTrips" class="kh-sp-list">
            <div class="kh-loading kh-loading--sm"><i class="bi bi-arrow-clockwise kh-spin"></i></div>
        </div>
    </section>

    <!-- Reservierungen -->
    <section class="kh-sp-section">
        <div class="kh-sp-heading kh-sp-heading--amber">
            <i class="bi bi-calendar-check"></i>
            <span>Reservierungen</span>
            <span class="kh-sp-count" id="countReserved">0</span>
        </div>
        <div id="activeReservations" class="kh-sp-list">
            <div class="kh-loading kh-loading--sm"><i class="bi bi-arrow-clockwise kh-spin"></i></div>
        </div>
    </section>

    <!-- Schäden / Wartung -->
    <section class="kh-sp-section">
        <div class="kh-sp-heading kh-sp-heading--red">
            <i class="bi bi-tools"></i>
            <span>Schäden / Wartung</span>
            <span class="kh-sp-count" id="countDamaged">0</span>
        </div>
        <div id="damagedBoats" class="kh-sp-list">
            <div class="kh-loading kh-loading--sm"><i class="bi bi-arrow-clockwise kh-spin"></i></div>
        </div>
    </section>

    <!-- Reservieren-Button -->
    <div class="kh-sp-footer">
        <button class="kh-sp-reserve-btn" id="btnReserveFromPanel">
            <i class="bi bi-calendar-plus"></i> Boot reservieren
        </button>
    </div>

</div>
