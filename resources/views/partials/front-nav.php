<?php
declare(strict_types=1);
/**
 * Shared by the public pages (sign-in front door, pricing): top navigation with the phone menu.
 * Expects $appName, $nameA, $nameB, $company, $cap, $here (see partials/front-vars.php) and $navActive ('home'|'pricing').
 */
?>
<header class="hx-nav" data-hx-nav>
    <div class="hx-nav-in">
        <a href="<?= e(url('/')) ?>" class="hx-brand" aria-label="<?= e($appName) ?> home">
            <span class="hx-cap"><?= $cap ?></span>
            <span><span class="hx-brand-name"><?= e($nameA) ?><b><?= e($nameB) ?></b></span><span class="hx-brand-sub">By <?= e($company) ?></span></span>
        </a>
        <nav class="hx-menu" id="hx-menu" aria-label="Main" data-hx-menu>
            <a href="<?= e(url('/')) ?>" <?= ($navActive ?? 'home') === 'home' ? 'aria-current="page"' : '' ?>>Home</a>
            <a href="<?= e(url('/practice')) ?>" <?= ($navActive ?? '') === 'practice' ? 'aria-current="page"' : '' ?>>Free practice</a>
            <a href="<?= e($here('#features')) ?>">Features</a>
            <a href="<?= e(url('/pricing')) ?>" <?= ($navActive ?? '') === 'pricing' ? 'aria-current="page"' : '' ?>>Pricing</a>
            <a href="<?= e(url('/aremu#about')) ?>">About</a>
            <span class="hx-menu-cta"><a class="hx-btn hx-btn-ghost" href="<?= e(url('/student/login')) ?>">Log in</a><a class="hx-btn hx-btn-orange" href="<?= e(url('/get-started')) ?>"><?= icon('sparkles', 'h-4 w-4') ?>Register your school</a></span>
        </nav>
        <div class="hx-actions">
            <a class="hx-btn hx-btn-ghost" href="<?= e(url('/student/login')) ?>">Log in</a>
            <a class="hx-btn hx-btn-orange" href="<?= e(url('/get-started')) ?>"><?= icon('sparkles', 'h-4 w-4') ?>Register your school</a>
        </div>
        <button type="button" class="hx-burger" aria-label="Open menu" aria-expanded="false" aria-controls="hx-menu" data-hx-burger><span></span><span></span><span></span></button>
    </div>
</header>
