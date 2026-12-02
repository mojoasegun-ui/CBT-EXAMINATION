<?php
declare(strict_types=1);
/**
 * Shared by the public pages (sign-in front door, pricing): footer.
 * Expects $appName, $nameA, $nameB, $company, $cap, $here (see partials/front-vars.php) and $navActive ('home'|'pricing').
 */
?>
<footer class="hx-footer">
    <div class="hx-footer-in">
        <div class="hx-footer-brand">
            <a href="<?= e(url('/')) ?>" class="hx-brand"><span class="hx-cap"><?= $cap ?></span><span><span class="hx-brand-name"><?= e($nameA) ?><b><?= e($nameB) ?></b></span><span class="hx-brand-sub">By <?= e($company) ?></span></span></a>
            <p><?= e($tagline ?? 'Innovative Learning, Greater Future.') ?> Computer-based testing and examination management for Nigerian schools.</p>
        </div>
        <div><h3>Platform</h3><a href="<?= e(url('/')) ?>">Home</a><a href="<?= e($here('#features')) ?>">Features</a><a href="<?= e(url('/practice')) ?>">Free practice</a><a href="<?= e(url('/check-result')) ?>">Check a result</a><a href="<?= e(url('/student/login')) ?>">Student sign in</a></div>
        <div><h3>Schools</h3><a href="<?= e(url('/get-started')) ?>">Register your school</a><a href="<?= e(url('/pricing')) ?>">Pricing</a><a href="<?= e(url('/login?as=admin')) ?>">Admin sign in</a><a href="<?= e(url('/aremu#contact')) ?>">Contact &amp; demo</a></div>
        <div><h3>Company</h3><a href="<?= e(url('/aremu#about')) ?>">About</a><a href="<?= e(url('/privacy')) ?>">Privacy Policy</a><a href="<?= e(url('/terms')) ?>">Terms of Service</a></div>
    </div>
    <p class="hx-copy">&copy; <?= date('Y') ?> <?= e($company) ?>. <?= e($appName) ?> is developed by <?= e($company) ?>.</p>
</footer>
<nav class="hx-dock" aria-label="Quick actions">
    <a class="hx-btn hx-btn-light" href="<?= e($full ? '#login' : url('/student/login')) ?>"<?= $full ? ' data-hx-open-login' : '' ?>><?= icon('user', 'h-5 w-5') ?>Log in</a>
    <a class="hx-btn hx-btn-orange" href="<?= e(url('/get-started')) ?>"><?= icon('sparkles', 'h-5 w-5') ?>Register your school</a>
</nav>
<script defer src="<?= e(asset('js/front.js')) ?>"></script>
