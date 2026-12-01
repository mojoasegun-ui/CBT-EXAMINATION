<?php
declare(strict_types=1);
/**
 * Shown when someone who is still signed in opens the app's front page (or the installed app): a short branded splash
 * that then opens their own dashboard. Expired sessions never see this; they get the normal front page.
 * @var string $target @var string $appName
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
<noscript><meta http-equiv="refresh" content="0;url=<?= e($target) ?>"></noscript>
<style nonce="<?= e($cspNonce) ?>">
    html,body{height:100%;margin:0}
    body{display:grid;place-items:center;overflow:hidden;background:radial-gradient(120% 80% at 50% 0%,#eef4ff 0%,#fff 60%);font-family:"InterVariable",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:#0f172a}
    .sp{display:grid;justify-items:center;gap:1.25rem}
    .sp-mark{position:relative;width:96px;height:96px;animation:sp-pop .6s cubic-bezier(.2,.9,.3,1.2) both}
    .sp-mark::before{content:"";position:absolute;inset:-14px;border-radius:34px;border:2px solid rgb(37 99 235/.25);animation:sp-ring 1.6s ease-out .5s infinite}
    .sp-logo{position:relative;display:block;width:96px;height:96px;border-radius:28px;box-shadow:0 18px 40px -16px rgb(37 99 235/.6)}
    .sp-name{margin:0;font-weight:800;font-size:1.5rem;letter-spacing:-.02em;animation:sp-up .5s ease-out .25s both}
    .sp-name b{color:#2563eb}
    .sp-tag{margin:-.6rem 0 0;font-size:.8rem;color:#64748b;letter-spacing:.02em;animation:sp-up .5s ease-out .35s both}
    .sp-dots{display:flex;gap:.45rem;margin-top:.5rem;animation:sp-up .5s ease-out .45s both}
    .sp-dots i{width:8px;height:8px;border-radius:50%;background:#2563eb;animation:sp-dot 1s ease-in-out infinite}
    .sp-dots i:nth-child(2){background:#3b82f6;animation-delay:.15s}
    .sp-dots i:nth-child(3){background:#f97316;animation-delay:.3s}
    .sp-foot{position:fixed;bottom:calc(1.5rem + env(safe-area-inset-bottom));left:0;right:0;margin:0;text-align:center;font-size:.72rem;color:#94a3b8;letter-spacing:.04em}
    @keyframes sp-pop{from{opacity:0;transform:scale(.7)}}
    @keyframes sp-up{from{opacity:0;transform:translateY(8px)}}
    @keyframes sp-ring{0%{opacity:.9;transform:scale(.9)}100%{opacity:0;transform:scale(1.25)}}
    @keyframes sp-dot{0%,80%,100%{transform:scale(.6);opacity:.5}40%{transform:scale(1);opacity:1}}
    @media (prefers-reduced-motion:reduce){*,*::before{animation:none!important}}
</style>
</head>
<body>
<main class="sp" role="status" aria-label="Loading">
    <div class="sp-mark"><img class="sp-logo" src="<?= e(asset('icons/icon-192.png')) ?>" alt="" width="96" height="96"></div>
    <p class="sp-name">Aremu <b>CBT</b></p>
    <p class="sp-tag">Innovative Learning, Greater Future.</p>
    <div class="sp-dots" aria-hidden="true"><i></i><i></i><i></i></div>
</main>
<p class="sp-foot">by Aremu Technology</p>
<script nonce="<?= e($cspNonce) ?>">setTimeout(function () { location.replace(<?= json_encode($target, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>); }, 700);</script>
</body>
</html>
