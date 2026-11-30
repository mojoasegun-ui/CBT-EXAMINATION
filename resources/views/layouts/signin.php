<?php
declare(strict_types=1);
/**
 * Public sign-in shell (students, teachers, school admins, parents, password reset, school registration). The Owner Console
 * keeps its own layout. Desktop: brand story on the left, the 3D students in the middle, the glass card on the right.
 * Phone: brand bar, the students as a banner, the card straight after (the form is never far down), then the story.
 * Figures are real (PlatformStats, cached) and the whole page works without JavaScript; signin.js only adds the extras.
 * @var string $content @var string $title @var string $appName @var string|null $tagline @var callable|null $platformStats
 */
$img = static fn (string $file): string => e(asset('images/aremu/signin/' . $file));
$stats = is_callable($platformStats ?? null) ? ($platformStats)() : null;
$name = trim((string) $appName);
$cut = strrpos($name, ' ');
$nameA = $cut === false ? $name : substr($name, 0, $cut);
$nameB = $cut === false ? '' : substr($name, $cut + 1);
$cap = '<svg viewBox="0 0 48 40" aria-hidden="true"><path d="M24 3 2 13l22 10 22-10L24 3Z" fill="#FF8A1F"/><path d="M11 18.5v8.2C14.3 30.4 18.9 32.5 24 32.5s9.7-2.1 13-5.8v-8.2L24 24.4 11 18.5Z" fill="#FF6F00"/><path d="M42 14.5v11" stroke="#FFC46B" stroke-width="2.6" stroke-linecap="round"/><circle cx="42" cy="27" r="2.4" fill="#FFC46B"/></svg>';
$fmt = static fn (int $n): string => number_format($n);
?>
<!doctype html>
<html lang="en">
<head>
    <?php require __DIR__ . '/../partials/portal/head.php'; ?>
    <link rel="preload" as="image" href="<?= $img('students.webp') ?>" fetchpriority="high">
</head>
<body class="sx-body">
<?php require __DIR__ . '/../partials/portal/toasts.php'; ?>
<div class="sx-scene" aria-hidden="true">
    <i class="sx-glow sx-glow-a"></i><i class="sx-glow sx-glow-b"></i><i class="sx-glow sx-glow-c"></i>
    <span class="sx-dots"><?= str_repeat('<b></b>', 14) ?></span>
    <svg class="sx-waves" viewBox="0 0 1440 320" preserveAspectRatio="none"><path class="sx-wave-1" d="M0 230C240 160 420 300 720 250s520-150 720-90v160H0Z"/><path class="sx-wave-2" d="M0 270c260-70 470 40 760 10s470-110 680-60v100H0Z"/><path class="sx-wave-3" d="M0 300c300-40 560 30 860 0s420-40 580-20v40H0Z"/></svg>
</div>

<header class="sx-nav">
    <a href="<?= e(url('/')) ?>" class="sx-brand" aria-label="<?= e($appName) ?> home">
        <span class="sx-brand-cap"><?= $cap ?></span>
        <span><span class="sx-brand-name"><?= e($appName) ?></span><span class="sx-brand-sub"><?= e($tagline ?? 'Innovative Learning, Greater Future') ?></span></span>
    </a>
    <nav class="sx-links" aria-label="Main">
        <a href="<?= e(url('/')) ?>"><img src="<?= $img('study.webp') ?>" alt="" width="30" height="30" decoding="async">Free practice</a>
        <a href="<?= e(url('/check-result')) ?>"><img src="<?= $img('result.webp') ?>" alt="" width="30" height="30" decoding="async">Check result</a>
        <a href="<?= e(url('/get-started')) ?>"><img src="<?= $img('school.webp') ?>" alt="" width="30" height="30" decoding="async">For schools</a>
        <a href="<?= e(url('/aremu')) ?>"><img src="<?= $img('growth.webp') ?>" alt="" width="30" height="30" decoding="async">About</a>
    </nav>
    <a class="sx-help" href="<?= e(url('/get-started')) ?>"><?= icon('school', 'h-4 w-4') ?><span>Register your school</span></a>
</header>

<div class="sx-main">
    <section class="sx-story" aria-label="About <?= e($appName) ?>">
        <p class="sx-badge"><?= icon('sparkles', 'h-4 w-4') ?>All-in-one school &amp; CBT platform</p>
        <h1 class="sx-title">Welcome to <span class="sx-title-a"><?= e($nameA) ?></span><?php if ($nameB !== ''): ?> <span class="sx-title-b"><?= e($nameB) ?><svg viewBox="0 0 200 18" aria-hidden="true" preserveAspectRatio="none"><path d="M3 13C50 4 120 2 197 9" fill="none" stroke="#FF6F00" stroke-width="5" stroke-linecap="round"/></svg></span><?php endif; ?></h1>
        <p class="sx-lead">Your whole school in one place: exams, results, report cards, students, teachers and parents.</p>
        <ul class="sx-features">
            <li><img src="<?= $img('exam.webp') ?>" alt="" width="52" height="52" loading="lazy" decoding="async"><div><b>Online exams</b><small>Secure CBT and paper tests, marked instantly</small></div></li>
            <li><img src="<?= $img('result.webp') ?>" alt="" width="52" height="52" loading="lazy" decoding="async"><div><b>Results &amp; report cards</b><small>Scores, positions, ratings and printable cards</small></div></li>
            <li><img src="<?= $img('study.webp') ?>" alt="" width="52" height="52" loading="lazy" decoding="async"><div><b>Practice &amp; study</b><small>Free past-question practice for every student</small></div></li>
            <li><img src="<?= $img('school.webp') ?>" alt="" width="52" height="52" loading="lazy" decoding="async"><div><b>School management</b><small>Classes, staff, scores and announcements</small></div></li>
        </ul>
        <?php if ($stats !== null && $stats['schools'] > 0): ?>
            <dl class="sx-stats" aria-label="<?= e($appName) ?> in numbers">
                <div><span class="sx-stat-ico"><?= icon('school', 'h-5 w-5') ?></span><dt>Schools</dt><dd data-count-to="<?= (int) $stats['schools'] ?>"><?= $fmt($stats['schools']) ?></dd></div>
                <div><span class="sx-stat-ico"><?= icon('users', 'h-5 w-5') ?></span><dt>Students</dt><dd data-count-to="<?= (int) $stats['students'] ?>"><?= $fmt($stats['students']) ?></dd></div>
                <div><span class="sx-stat-ico"><?= icon('list-checks', 'h-5 w-5') ?></span><dt>Exams taken</dt><dd data-count-to="<?= (int) $stats['exams'] ?>"><?= $fmt($stats['exams']) ?></dd></div>
                <div><span class="sx-stat-ico"><?= icon('library', 'h-5 w-5') ?></span><dt>Questions</dt><dd data-count-to="<?= (int) $stats['questions'] ?>"><?= $fmt($stats['questions']) ?></dd></div>
            </dl>
        <?php endif; ?>
        <nav class="sx-tiles" aria-label="Quick links">
            <a href="<?= e(url('/')) ?>" class="sx-tile sx-tile-orange"><?= icon('graduation', 'h-6 w-6') ?><span>Free practice</span></a>
            <a href="<?= e(url('/check-result')) ?>" class="sx-tile sx-tile-blue"><?= icon('chart', 'h-6 w-6') ?><span>Check result</span></a>
            <a href="<?= e(url('/student/login')) ?>" class="sx-tile sx-tile-violet"><?= icon('book', 'h-6 w-6') ?><span>Student portal</span></a>
            <a href="<?= e(url('/get-started')) ?>" class="sx-tile sx-tile-green"><?= icon('layers', 'h-6 w-6') ?><span>Register school</span></a>
        </nav>
    </section>

    <div class="sx-figure" aria-hidden="true" data-sx-parallax>
        <i class="sx-ring"></i><i class="sx-ring sx-ring-2"></i>
        <img class="sx-students" src="<?= $img('students.webp') ?>" alt="" width="862" height="543" fetchpriority="high" decoding="async">
        <span class="sx-float sx-float-a"><img src="<?= $img('result.webp') ?>" alt="" width="34" height="34">Results in minutes</span>
        <span class="sx-float sx-float-b"><img src="<?= $img('bell.webp') ?>" alt="" width="30" height="34">Exam reminders</span>
    </div>

    <main class="sx-card-wrap" id="main">
        <div class="sx-card">
            <div class="sx-card-head">
                <span class="sx-card-cap"><?= $cap ?></span>
                <p class="sx-card-name"><?= e($appName) ?></p>
            </div>
            <?= $content ?>
        </div>
        <p class="sx-foot"><?= icon('lock', 'h-3.5 w-3.5') ?> Secure sign-in &middot; <a href="<?= e(url('/privacy')) ?>">Privacy</a> &middot; <a href="<?= e(url('/terms')) ?>">Terms</a> &middot; &copy; <?= date('Y') ?> <?= e(\ExamCore\Models\PlatformSettings::COMPANY) ?></p>
    </main>
</div>
<script defer src="<?= e(asset('js/signin.js')) ?>"></script>
</body>
</html>
