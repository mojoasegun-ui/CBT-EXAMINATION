<?php
declare(strict_types=1);
/**
 * Aremu CBT public front door: the sign-in pages (student, teacher, admin), parent result check, password reset and school
 * registration all use this shell. Desktop: copy on the left, the 3D students in the centre, the white sign-in card on the
 * right, a statistics bar below. On the main sign-in pages ($homeSections) the product sections follow.
 * Phone: header with menu, badge, headline, description, the illustration, features, the sign-in card, statistics.
 * Figures are real (PlatformStats, cached); everything works without JavaScript; signin.js adds the menu, tabs and counters.
 * @var string $content @var string $appName @var string|null $tagline @var callable|null $platformStats @var bool|null $homeSections
 */
use ExamCore\Models\PlatformSettings;

$home = static fn (string $file): string => e(asset('images/aremu/home/' . $file));
$stats = is_callable($platformStats ?? null) ? ($platformStats)() : null;
$full = !empty($homeSections);
require __DIR__ . '/../partials/front-vars.php';
?>
<!doctype html>
<html lang="en">
<head>
    <?php require __DIR__ . '/../partials/portal/head.php'; ?>
    <link rel="preload" as="image" href="<?= $home('aremu-cbt-students-3d.webp') ?>" media="(min-width: 768px)" fetchpriority="high">
    <link rel="preload" as="image" href="<?= $home('slide-students.webp') ?>" media="(max-width: 767px)" fetchpriority="high">
</head>
<body class="hx-body" data-hx-open="<?= !empty($errors) || !empty($autoOpen) || (is_array($flash ?? null) && ($flash['type'] ?? '') === 'error') ? '1' : '0' ?>">
<?php require __DIR__ . '/../partials/portal/toasts.php'; ?>
<a class="hx-skip" href="#login">Skip to sign in</a>

<?php $navActive = 'home'; require __DIR__ . '/../partials/front-nav.php'; ?>

<main id="main">
    <section class="hx-hero">
        <div class="hx-grid">
            <div class="hx-intro">
                <p class="hx-badge"><?= icon('list-checks', 'h-4 w-4') ?>Computer-Based Testing Platform</p>
                <h1 class="hx-title">Complete <span>CBT Solution</span> for Schools</h1>
                <p class="hx-lead">Create, conduct and manage secure computer-based tests, exams and assessments with real-time results.</p>
                <div class="hx-mobile-cta">
                    <a class="hx-btn hx-btn-orange hx-btn-lg" href="#login" data-hx-open-login><?= icon('arrow-right', 'h-5 w-5') ?>Log In to CBT</a>
                    <a class="hx-btn hx-btn-light hx-btn-lg" href="<?= e(url('/get-started')) ?>"><?= icon('sparkles', 'h-5 w-5') ?>Register your school</a>
                </div>
                <p class="hx-mobile-free"><a href="<?= e(url('/practice')) ?>"><?= icon('book', 'h-4 w-4') ?>Practise JAMB, WAEC and NECO free</a></p>
            </div>

            <div class="hx-visual">
                <!-- Desktop shows the full illustration (hx-slide-d); phones get a full-width banner slider of three images (hx-slide-m) with the headline over it. -->
                <div class="hx-slider" data-hx-slider role="region" aria-roledescription="carousel" aria-label="What <?= e($appName) ?> does">
                    <div class="hx-track" data-hx-track>
                        <figure class="hx-slide hx-slide-d">
                            <picture>
                                <source media="(max-width: 767px)" srcset="data:image/gif;base64,R0lGODlhAQABAAAAACw=" width="1" height="1"><?php /* phones show the banner slides instead: skip the big picture */ ?>
                                <img src="<?= $home('aremu-cbt-students-3d.webp') ?>" width="1500" height="844" alt="Two Aremu CBT students smiling beside a laptop and a CBT examination screen" fetchpriority="high" decoding="async">
                            </picture>
                            <figcaption><b>Everything for school exams</b><span>CBT, practice and results in one place</span></figcaption>
                        </figure>
                        <figure class="hx-slide hx-slide-m" aria-roledescription="slide" aria-label="1 of 3">
                            <img src="<?= $home('slide-students.webp') ?>" width="760" height="646" alt="Two students with an Aremu CBT laptop and tablet" fetchpriority="high" decoding="async">
                            <figcaption><b>Results in minutes</b></figcaption>
                        </figure>
                        <figure class="hx-slide hx-slide-m" aria-roledescription="slide" aria-label="2 of 3">
                            <img src="<?= $home('slide-exam.webp') ?>" width="760" height="569" alt="A CBT examination screen with a countdown timer, question grid and answer options" loading="lazy" decoding="async">
                            <figcaption><b>Real CBT exam experience</b></figcaption>
                        </figure>
                        <figure class="hx-slide hx-slide-m" aria-roledescription="slide" aria-label="3 of 3">
                            <img src="<?= $home('slide-practice.webp') ?>" width="600" height="581" alt="A checklist showing CBT, mock test, practice and results" loading="lazy" decoding="async">
                            <figcaption><b>Free JAMB · WAEC · NECO practice</b></figcaption>
                        </figure>
                    </div>
                    <div class="hx-chips" aria-hidden="true">
                        <span class="hx-chip hx-chip-b"><?= icon('check-circle', 'h-4 w-4') ?>Marked instantly · <b>92%</b></span>
                    </div>
                    <div class="hx-dots" data-hx-dots hidden><?php for ($s = 0; $s < 3; $s++): ?><button type="button" aria-label="Show slide <?= $s + 1 ?>" <?= $s === 0 ? 'aria-current="true"' : '' ?>></button><?php endfor; ?></div>
                </div>
            </div>

            <div class="hx-points">
                <ul class="hx-features">
                    <li><span class="hx-ico hx-ico-orange"><?= icon('calendar', 'h-5 w-5') ?></span><div><b>Conduct CBT exams</b><small>UTME, WAEC, school and custom exams</small></div></li>
                    <li><span class="hx-ico hx-ico-blue"><?= icon('chart', 'h-5 w-5') ?></span><div><b>Instant results &amp; reports</b><small>Auto grading with detailed analytics</small></div></li>
                    <li><span class="hx-ico hx-ico-navy"><?= icon('shield', 'h-5 w-5') ?></span><div><b>Secure &amp; anti-cheating</b><small>Exam integrity and fairness</small></div></li>
                    <li><span class="hx-ico hx-ico-royal"><?= icon('users', 'h-5 w-5') ?></span><div><b>Multi-user access</b><small>For students, teachers and admins</small></div></li>
                </ul>
                <div class="hx-ctas">
                    <a class="hx-btn hx-btn-orange hx-btn-lg" href="<?= e($here('#how')) ?>"><?= icon('arrow-right', 'h-5 w-5') ?>See How It Works</a>
                    <a class="hx-btn hx-btn-light hx-btn-lg" href="<?= e(url('/get-started')) ?>"><?= icon('school', 'h-5 w-5') ?>For Schools</a>
                </div>
            </div>

            <div class="hx-login" id="login" data-hx-login>
                <div class="hx-card sx-card">
                    <button type="button" class="hx-sheet-close" data-hx-close-login aria-label="Close sign in"><?= icon('x', 'h-5 w-5') ?></button>
                    <div class="hx-card-head">
                        <span class="hx-card-cap"><?= $cap ?></span>
                        <p class="hx-card-name"><?= e($nameA) ?><b><?= e($nameB) ?></b></p>
                        <p class="hx-card-by">By <?= e($company) ?></p>
                    </div>
                    <?= $content ?>
                    <p class="hx-card-new">New to <?= e($appName) ?>? <a href="<?= e(url('/get-started')) ?>">Register your school free</a></p>
                </div>
            </div>
        </div>

        <dl class="hx-stats" aria-label="<?= e($appName) ?> in numbers">
            <?php if ($stats !== null && $stats['schools'] > 0): ?>
                <div><span class="hx-stat-ico hx-ico-royal"><?= icon('users', 'h-6 w-6') ?></span><span><dd data-count-to="<?= (int) $stats['students'] ?>"><?= $fmt($stats['students']) ?></dd><dt>Students</dt></span></div>
                <div><span class="hx-stat-ico hx-ico-orange"><?= icon('school', 'h-6 w-6') ?></span><span><dd data-count-to="<?= (int) $stats['schools'] ?>"><?= $fmt($stats['schools']) ?></dd><dt>Schools</dt></span></div>
                <div><span class="hx-stat-ico hx-ico-blue"><?= icon('list-checks', 'h-6 w-6') ?></span><span><dd data-count-to="<?= (int) $stats['exams'] ?>"><?= $fmt($stats['exams']) ?></dd><dt>Exams taken</dt></span></div>
            <?php endif; ?>
            <div><span class="hx-stat-ico hx-ico-navy"><?= icon('shield', 'h-6 w-6') ?></span><span><dd class="hx-stat-word">Secure</dd><dt>Private &amp; isolated per school</dt></span></div>
        </dl>
    </section>

    <?php if ($full): ?>
    <section class="hx-section" id="features" aria-labelledby="why-t">
        <p class="hx-eyebrow">Why choose <?= e($appName) ?></p>
        <h2 id="why-t" class="hx-h2">Everything your school needs to run exams online</h2>
        <div class="hx-cards hx-cards-3">
            <?php foreach ([
                ['sliders', 'Easy exam setup', 'A step-by-step builder: pick classes, subjects and questions, set the time and publish.', 'setup', 'The exam builder, step 1: exam name, kind of exam and classes'],
                ['shield', 'Secure online exams', 'Shuffled questions, one device per student, full-screen mode, camera checks and a live monitor.', 'monitor', 'The live exam monitor: who is writing, submitted, time left and integrity'],
                ['check-circle', 'Automatic grading', 'Objective questions are marked the moment a student submits, with no manual marking.', 'grading', 'Exam results: average, highest, lowest, pass rate and a grade chart'],
                ['chart', 'Detailed performance', 'Positions, class averages, broadsheets and printable report cards for every term.', 'results', 'Term results broadsheet with positions, averages and grades'],
                ['layers', 'Flexible configuration', 'Your own CA and exam columns, grading scale, approvals, reminders and release rules.', 'config', 'School exam rules: approvals, question review and exam reminders'],
                ['library', 'Large question bank', 'Import from Excel, paste from ChatGPT or Word, and reuse questions term after term.', 'bank', 'The question bank with subjects, review status and filters'],
            ] as $i => [$ico, $t, $d, $shot, $alt]): ?>
                <article class="hx-card-feature hx-card-shot" data-hx-reveal>
                    <figure class="hx-shot"><span class="hx-shot-bar" aria-hidden="true"><i></i><i></i><i></i></span><img src="<?= e(asset('images/aremu/screens/app-' . $shot . '.webp')) ?>" width="760" height="481" alt="<?= e($alt) ?>" loading="lazy" decoding="async"></figure>
                    <div class="hx-shot-body"><span class="hx-ico <?= $i % 2 ? 'hx-ico-orange' : 'hx-ico-royal' ?>"><?= icon($ico, 'h-5 w-5') ?></span><h3><?= e($t) ?></h3><p><?= e($d) ?></p></div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="hx-section hx-section-tint" aria-labelledby="cat-t">
        <p class="hx-eyebrow">Examination categories</p>
        <h2 id="cat-t" class="hx-h2">From class tests to national exam practice</h2>
        <div class="hx-cards hx-cards-3">
            <?php foreach ([
                ['JSS examinations', 'Tests, CA and terminal exams for JSS 1–3.', url('/get-started'), 'For schools'],
                ['SSS examinations', 'Science, arts and commercial papers for SSS 1–3.', url('/get-started'), 'For schools'],
                ['UTME practice', 'JAMB-style timed practice with instant scores.', url('/practice'), 'Practise free'],
                ['WAEC practice', 'Past-question practice by subject and year.', url('/practice'), 'Practise free'],
                ['NECO practice', 'NECO-style questions to prepare with confidence.', url('/practice'), 'Practise free'],
                ['Custom school exams', 'Your own papers on the CBT or printed with answer sheets.', url('/get-started'), 'For schools'],
            ] as $i => [$t, $d, $href, $cta]): ?>
                <a class="hx-cat" href="<?= e($href) ?>"><span class="hx-cat-n"><?= sprintf('%02d', $i + 1) ?></span><h3><?= e($t) ?></h3><p><?= e($d) ?></p><span class="hx-cat-cta"><?= e($cta) ?><?= icon('arrow-right', 'h-4 w-4') ?></span></a>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="hx-section" id="how" aria-labelledby="how-t">
        <p class="hx-eyebrow">How it works</p>
        <h2 id="how-t" class="hx-h2">Up and running in five steps</h2>
        <ol class="hx-steps">
            <?php foreach ([
                ['Register your school', 'Free for 30 days. It takes about two minutes.'],
                ['Set up classes and subjects', 'Quick setup creates them for you, or import from Excel.'],
                ['Create exams and add questions', 'Use the builder, the question bank, or your own printed paper.'],
                ['Students sign in and write', 'On any phone or computer, with a live timer and auto-save.'],
                ['View results and reports', 'Scores, positions and report cards, ready to print or share.'],
            ] as $i => [$t, $d]): ?>
                <li><span class="hx-step-n"><?= $i + 1 ?></span><h3><?= e($t) ?></h3><p><?= e($d) ?></p></li>
            <?php endforeach; ?>
        </ol>
    </section>

    <section class="hx-band" aria-labelledby="cta-t">
        <h2 id="cta-t">Ready to transform your school examinations?</h2>
        <p>Start a free 30-day trial. No card needed.</p>
        <div class="hx-ctas hx-ctas-center"><a class="hx-btn hx-btn-orange hx-btn-lg" href="<?= e(url('/get-started')) ?>"><?= icon('sparkles', 'h-5 w-5') ?>Get Started with <?= e($appName) ?></a><a class="hx-btn hx-btn-light hx-btn-lg" href="<?= e(url('/aremu#contact')) ?>">Request a Demo</a></div>
    </section>
    <?php endif; ?>
</main>
<div class="hx-backdrop" data-hx-backdrop hidden></div>
<?php require __DIR__ . '/../partials/front-footer.php'; ?>
<script defer src="<?= e(asset('js/signin.js')) ?>"></script>
</body>
</html>
