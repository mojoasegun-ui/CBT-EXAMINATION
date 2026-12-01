<?php
declare(strict_types=1);
/**
 * Shown when someone who is still signed in opens the app's front page (or the installed app): a short branded loader
 * that opens their own dashboard. Expired sessions never see this; they get the normal front page.
 * @var string $target @var string $who @var string $appName
 */
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#ffffff">
<meta name="robots" content="noindex">
<title><?= e($appName) ?></title>
<link rel="manifest" href="<?= e(url('/manifest.webmanifest')) ?>">
<link rel="icon" type="image/png" sizes="32x32" href="<?= e(asset('icons/favicon-32.png')) ?>">
<link rel="preload" href="<?= e($target) ?>" as="document">
<noscript><meta http-equiv="refresh" content="0;url=<?= e($target) ?>"></noscript>
<style nonce="<?= e($cspNonce) ?>">
    html,body{height:100%;margin:0}
    body{display:grid;place-items:center;background:#fff;font-family:"InterVariable",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:#0f172a}
    .sp{display:grid;justify-items:center;gap:1.1rem;text-align:center;padding:1.5rem;animation:sp-in .35s ease-out both}
    .sp-logo{width:76px;height:76px;border-radius:22px;box-shadow:0 14px 34px -14px rgb(37 99 235/.55)}
    .sp-name{font-weight:700;font-size:1.25rem;letter-spacing:-.01em}
    .sp-name b{color:#2563eb}
    .sp-bar{position:relative;width:150px;height:4px;border-radius:99px;background:#e2e8f0;overflow:hidden}
    .sp-bar::after{content:"";position:absolute;inset:0;width:40%;border-radius:inherit;background:linear-gradient(90deg,#2563eb,#f97316);animation:sp-run 1s ease-in-out infinite}
    .sp-text{margin:0;font-size:.875rem;color:#64748b}
    .sp-skip{font-size:.8rem;color:#94a3b8}
    @keyframes sp-in{from{opacity:0;transform:translateY(6px)}}
    @keyframes sp-run{0%{transform:translateX(-100%)}100%{transform:translateX(250%)}}
    @media (prefers-reduced-motion:reduce){.sp,.sp-bar::after{animation:none}}
</style>
</head>
<body>
<main class="sp" role="status" aria-live="polite">
    <img class="sp-logo" src="<?= e(asset('icons/icon-192.png')) ?>" alt="" width="76" height="76">
    <div class="sp-name">Aremu <b>CBT</b></div>
    <div class="sp-bar" aria-hidden="true"></div>
    <p class="sp-text">Opening <?= e($who) ?>…</p>
    <a class="sp-skip" href="<?= e(url('/?practice=1')) ?>">Free practice instead</a>
</main>
<script nonce="<?= e($cspNonce) ?>">setTimeout(function () { location.replace(<?= json_encode($target, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>); }, 350);</script>
</body>
</html>
