<?php
// Task 07: header.php — Logo, Uhr, Wetter-Strip, Login/Member
$_initials = '';
if ($loggedIn && !empty($memberName)) {
    $parts = explode(' ', trim($memberName));
    $_initials = strtoupper(substr($parts[0], 0, 1) . (isset($parts[1]) ? substr($parts[1], 0, 1) : ''));
}
?>
<header class="kh-header">

    <!-- ── Brand ──────────────────────────────────────────────── -->
    <div class="kh-header__brand">
        <div class="kh-header__logo-icon"><?= htmlspecialchars(mb_substr(CLUB_NAME, 0, 2)) ?></div>
        <div>
            <div class="kh-header__title"><?= htmlspecialchars(CLUB_NAME) ?> Fahrtenbuch</div>
            <div class="kh-header__subtitle">Saison <?= htmlspecialchars($currentSeason) ?></div>
        </div>
    </div>

    <div class="kh-header__spacer"></div>

    <!-- ── Kanu-Hub-Logo (mittig) ─────────────────────────────── -->
    <div class="kh-header__hub-logo" title="Kanu-Hub">
        <img src="<?= APP_BASE_PATH ?>/assets/kanuhub-logo.png" alt="Kanu-Hub" height="34">
    </div>

    <div class="kh-header__spacer"></div>

    <!-- ── Uhr (direkt vor dem Wetter-Strip) ──────────────────── -->
    <div class="kh-header__clock">
        <div class="kh-header__time" id="headerTime">--:--</div>
        <div class="kh-header__date" id="headerDate"></div>
    </div>

    <!-- ── Wetter-Strip ───────────────────────────────────────── -->
    <div class="kh-header__weather" id="headerWeather">
        <i class="bi bi-cloud-sun kh-weather__icon" id="weatherIcon"></i>
        <span class="kh-weather__temp" id="weatherTemp">–</span>
        <span class="kh-weather__sep">·</span>
        <span class="kh-weather__cond" id="weatherCond">–</span>
        <span class="kh-weather__div">|</span>
        <i class="bi bi-wind kh-weather__wi" id="weatherWindIcon"></i>
        <span id="weatherWind">– km/h</span>
        <span class="kh-weather__div">|</span>
        <i class="bi bi-thermometer-half kh-weather__wi" id="weatherWaterIcon"></i>
        <span>Wasser <span id="weatherWater">–</span></span>
        <span class="kh-weather__sep">·</span>
        <i class="bi bi-moisture kh-weather__wi" id="weatherPegelIcon"></i>
        <span id="weatherPegel">– cm</span>
    </div>

    <div class="kh-header__vdiv"></div>

    <!-- ── User ───────────────────────────────────────────────── -->
    <?php if ($loggedIn): ?>
        <div class="kh-header__user">
            <a href="<?= APP_BASE_PATH ?>/statistik/" class="kh-header__member-btn" id="btnOpenMember">
                <span class="kh-header__avatar"><?= htmlspecialchars($_initials) ?></span>
                <?= htmlspecialchars($memberName ?? '') ?>
            </a>
            <a href="<?= APP_BASE_PATH ?>/statistik/?logout" class="kh-btn kh-btn--ghost kh-btn--sm">Abmelden</a>
        </div>
    <?php else: ?>
        <button class="kh-btn kh-btn--primary kh-btn--sm" data-bs-toggle="modal" data-bs-target="#memberLoginModal">
            <i class="bi bi-person"></i> Anmelden
        </button>
    <?php endif; ?>

    <button class="kh-header__icon" title="Feedback / Verbesserungsvorschlag"
            data-bs-toggle="modal" data-bs-target="#feedbackModal">
        <i class="bi bi-envelope-plus"></i>
    </button>
    <a href="<?= APP_BASE_PATH ?>/admin/" class="kh-header__icon" title="Admin"><i class="bi bi-gear"></i></a>

</header>
