<?php
// Task 04: boat_sidebar.php — Bootsliste mit Filter und Suche
?>
<div class="kh-boat-sidebar" id="boatSidebar">
    <div class="kh-sidebar__header">
        <div class="kh-sidebar__titlerow">
            <span class="kh-sidebar__title">Boote</span>
            <span class="kh-badge kh-badge--green" id="boatAvailCount" style="display:none"></span>
        </div>
        <div class="kh-sidebar__search">
            <i class="bi bi-search kh-sidebar__search-icon"></i>
            <input type="search" id="boatSearch" class="kh-sidebar__search-input"
                   placeholder="Boot suchen…" autocomplete="off">
        </div>
        <div class="kh-sidebar__filters" id="boatFilters"></div>
    </div>
    <div class="kh-sidebar__list" id="boatList">
        <div class="kh-loading"><i class="bi bi-arrow-clockwise kh-spin"></i> Lade Boote…</div>
    </div>
</div>
