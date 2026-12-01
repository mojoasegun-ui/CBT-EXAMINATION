<?php
declare(strict_types=1);
/**
 * Aremu Technology public home page (the company behind Aremu CBT). @var string $appName @var string $contact
 * Everything here is real: only live modules are marked Live, and no customer numbers are claimed.
 */
$img = static fn (string $f): string => asset('images/aremu/' . $f);
$paths = [
    'bolt' => '<path d="M13 2 4 14h7l-1 8 10-13h-7l1-7Z"/>',
    'lock' => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4M12 15v2"/>',
    'cloud' => '<path d="M7 18a4 4 0 0 1-.6-7.96A6 6 0 0 1 18 9.5a4.25 4.25 0 0 1-.5 8.5H7Z"/>',
    'headset' => '<path d="M4 14v-2a8 8 0 0 1 16 0v2"/><rect x="2" y="14" width="5" height="6" rx="2"/><rect x="17" y="14" width="5" height="6" rx="2"/><path d="M20 20c0 1-2 2-5 2"/>',
    'chart' => '<path d="M4 20V4m0 16h17M8 16v-4m4 4V8m4 8v-6"/>',
    'school' => '<path d="m3 9 9-6 9 6M5 10h14M6 20v-8m4 8v-8m4 8v-8m4 8v-8M3 21h18"/>',
    'clipboard' => '<rect x="5" y="4" width="14" height="18" rx="2"/><path d="M9 4V2h6v2M8 11l2 2 4-4M8 17h8"/>',
    'check' => '<path d="m4 12 5 5L20 6"/>',
    'arrow' => '<path d="M5 12h14m-6-6 6 6-6 6"/>',
    'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0M16 4.5a3.5 3.5 0 0 1 0 7M18 14.5a6.5 6.5 0 0 1 3.5 5.5"/>',
    'book' => '<path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v17H6.5A2.5 2.5 0 0 0 4 22V5.5ZM8 7h8M8 11h6"/>',
    'cal' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4M16 3v4M3 10h18M8 14h2m4 0h2m-8 3h2"/>',
    'coins' => '<ellipse cx="12" cy="6" rx="8" ry="3"/><path d="M4 6v6c0 1.7 3.6 3 8 3s8-1.3 8-3V6M4 12v6c0 1.7 3.6 3 8 3s8-1.3 8-3v-6"/>',
    'bell' => '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10.3 21a2 2 0 0 0 3.4 0"/>',
    'history' => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8m0-5v5h5M12 7v5l3 2"/>',
    'heart' => '<path d="M20.5 8.5c0 5-8.5 11-8.5 11s-8.5-6-8.5-11a4.5 4.5 0 0 1 8.5-2 4.5 4.5 0 0 1 8.5 2Z"/>',
    'phone' => '<rect x="7" y="2" width="10" height="20" rx="2.5"/><path d="M11 18h2"/>',
    'chev' => '<path d="m6 9 6 6 6-6"/>',
    'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
    'close' => '<path d="M6 6 18 18M18 6 6 18"/>',
    'play' => '<path d="m8 5 11 7-11 7V5Z" fill="currentColor"/>',
    'user' => '<path d="M20 21a8 8 0 0 0-16 0"/><circle cx="12" cy="7" r="4"/>',
    'cap' => '<path d="m22 10-10-5-10 5 10 5 10-5ZM6 12v5c3 3 9 3 12 0v-5"/>',
];
$i = static fn (string $n, string $c = 'h-6 w-6'): string => '<svg class="' . $c . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$n] ?? '') . '</svg>';
$brand = 'Aremu Technology';
$mark = e(asset('images/aremu/logo/aremu-cbt-mark.svg'));
$live = is_callable($platformStats ?? null) ? ($platformStats)() : null; // real numbers only
$tag = 'Innovative Learning. Greater Future.';
?>
<!doctype html>
<html lang="en" class="am-page">
<head>
    <?php require __DIR__ . '/../partials/pwa-tags.php'; ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, minimum-scale=1">
    <meta name="theme-color" content="#0a1f5c">
    <meta name="description" content="<?= e($brand) ?> brings school management and Aremu CBT together: results, report cards, exams, announcements and more for Nigerian schools.">
    <title><?= e($brand) ?> | School management and CBT for Nigerian schools</title>
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <script defer src="<?= e(asset('js/aremu.js')) ?>"></script>
</head>
<body class="bg-white text-ink antialiased">
<a href="#main" class="skip-link">Skip to content</a>

<header class="am-header" data-am-header>
    <div class="mx-auto flex h-[68px] max-w-7xl items-center justify-between gap-3 px-4 sm:px-6 lg:px-8">
        <a href="#top" class="flex min-w-0 items-center gap-3" aria-label="<?= e($brand) ?> home">
            <span class="am-logo-tile"><img src="<?= $mark ?>" width="40" height="40" alt=""></span>
            <span class="min-w-0 leading-none"><span class="block font-display text-[19px] font-extrabold tracking-tight text-white">Aremu <span class="text-orange-400">Technology</span></span><span class="mt-1 block text-[11px] font-semibold uppercase tracking-[.18em] text-blue-200">Makers of Aremu CBT</span></span>
        </a>

        <nav class="hidden items-center gap-1 lg:flex" aria-label="Main">
            <a href="#top" class="am-link is-active">Home</a>
            <div class="am-dd" data-am-dd>
                <button type="button" class="am-link" aria-expanded="false" aria-haspopup="true" data-am-dd-btn>Our Products <?= $i('chev', 'h-4 w-4') ?></button>
                <div class="am-dd-menu" role="menu">
                    <a role="menuitem" href="#products">School Management System</a>
                    <a role="menuitem" href="<?= e(url('/')) ?>">Aremu CBT (free practice)</a>
                    <a role="menuitem" href="#modules">All modules</a>
                </div>
            </div>
            <a href="#pricing" class="am-link">Pricing</a>
            <a href="#about" class="am-link">About Us</a>
            <div class="am-dd" data-am-dd>
                <button type="button" class="am-link" aria-expanded="false" aria-haspopup="true" data-am-dd-btn>Support <?= $i('chev', 'h-4 w-4') ?></button>
                <div class="am-dd-menu" role="menu">
                    <a role="menuitem" href="#how">How it works</a>
                    <a role="menuitem" href="#faq">Questions and answers</a>
                    <a role="menuitem" href="#contact">Talk to us</a>
                </div>
            </div>
        </nav>

        <div class="flex items-center gap-2">
            <div class="am-dd hidden sm:block" data-am-dd>
                <button type="button" class="am-btn-ghost" aria-expanded="false" aria-haspopup="true" data-am-dd-btn>Login <?= $i('chev', 'h-4 w-4') ?></button>
                <div class="am-dd-menu am-dd-right" role="menu">
                    <a role="menuitem" href="<?= e(url('/student/login')) ?>">Student</a>
                    <a role="menuitem" href="<?= e(url('/login')) ?>">Teacher or school admin</a>
                    <a role="menuitem" href="<?= e(url('/check-result')) ?>">Parent: check a result</a>
                </div>
            </div>
            <a href="<?= e(url('/get-started')) ?>" class="am-btn-solid hidden sm:inline-flex">Get Started</a>
            <button type="button" class="am-burger lg:hidden" aria-label="Open menu" aria-expanded="false" aria-controls="am-menu" data-am-burger><?= $i('menu', 'h-6 w-6') ?></button>
        </div>
    </div>

    <div id="am-menu" class="am-menu hidden" data-am-menu>
        <a href="#top" data-am-close>Home</a>
        <a href="#products" data-am-close>Our products</a>
        <a href="#modules" data-am-close>Modules</a>
        <a href="#how" data-am-close>How it works</a>
        <a href="#pricing" data-am-close>Pricing</a>
        <a href="#about" data-am-close>About us</a>
        <a href="#faq" data-am-close>Questions</a>
        <p class="am-menu-label">Sign in</p>
        <a href="<?= e(url('/student/login')) ?>">Student</a>
        <a href="<?= e(url('/login')) ?>">Teacher or school admin</a>
        <a href="<?= e(url('/check-result')) ?>">Parent: check a result</a>
        <a href="<?= e(url('/get-started')) ?>" class="am-btn-solid mt-3 w-full justify-center">Get Started</a>
    </div>
</header>

<main id="main">
    <!-- HERO -->
    <section id="top" class="am-hero" aria-labelledby="hero-title">
        <div class="am-hero-glow" aria-hidden="true"></div>
        <div class="am-hero-grid" aria-hidden="true"></div>
        <div class="mx-auto grid max-w-7xl items-center gap-6 px-4 pb-24 pt-10 sm:px-6 lg:grid-cols-[1.05fr_.95fr] lg:px-8 lg:pb-32 lg:pt-14">
            <div class="relative z-10 am-reveal">
                <p class="am-pill"><span class="grid h-5 w-5 place-items-center rounded-md bg-amber-400 text-blue-950"><?= $i('cap', 'h-3.5 w-3.5') ?></span> Complete educational technology platform</p>
                <h1 id="hero-title" class="mt-5 font-display text-[2.4rem] font-extrabold leading-[1.05] text-white sm:text-6xl lg:text-[4rem]">Smart Education for a Greater Future</h1>
                <p class="mt-5 max-w-xl text-base leading-7 text-blue-100 sm:text-lg"><?= e($brand) ?> gives your school one platform: school management and Aremu CBT working together, so results, exams, announcements and records live in one place.</p>
                <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                    <a href="<?= e(url('/get-started')) ?>" class="am-btn-solid am-btn-lg">Get Started Free <?= $i('arrow', 'h-5 w-5') ?></a>
                    <a href="#products" class="am-btn-outline am-btn-lg"><?= $i('play', 'h-4 w-4') ?> Learn More</a>
                </div>
                <dl class="mt-10 grid max-w-xl grid-cols-3 gap-3 border-t border-white/15 pt-6">
                    <?php if ($live !== null && (int) $live['schools'] > 0): ?>
                    <div><dt class="sr-only">Schools</dt><dd class="font-display text-2xl font-extrabold text-white sm:text-3xl"><?= number_format((int) $live['schools']) ?></dd><dd class="text-xs text-blue-200 sm:text-sm">Schools on Aremu CBT</dd></div>
                    <div><dt class="sr-only">Students</dt><dd class="font-display text-2xl font-extrabold text-white sm:text-3xl"><?= number_format((int) $live['students']) ?></dd><dd class="text-xs text-blue-200 sm:text-sm">Students</dd></div>
                    <div><dt class="sr-only">Exams taken</dt><dd class="font-display text-2xl font-extrabold text-white sm:text-3xl"><?= number_format((int) $live['exams']) ?></dd><dd class="text-xs text-blue-200 sm:text-sm">Exams taken</dd></div>
                    <?php else: ?>
                    <div><dt class="sr-only">Exam boards</dt><dd class="font-display text-2xl font-extrabold text-white sm:text-3xl">JAMB</dd><dd class="text-xs text-blue-200 sm:text-sm">WAEC and NECO practice</dd></div>
                    <div><dt class="sr-only">Devices</dt><dd class="font-display text-2xl font-extrabold text-white sm:text-3xl">Any</dd><dd class="text-xs text-blue-200 sm:text-sm">Phone or computer</dd></div>
                    <div><dt class="sr-only">Setup</dt><dd class="font-display text-2xl font-extrabold text-white sm:text-3xl">2 min</dd><dd class="text-xs text-blue-200 sm:text-sm">To register a school</dd></div>
                    <?php endif; ?>
                </dl>
            </div>
            <div class="am-hero-art am-reveal" aria-hidden="true">
                <img src="<?= e($img('hero-students.webp')) ?>" width="1100" height="733" alt="" class="am-hero-photo" fetchpriority="high">
                <p class="am-hand">Learn.<br>Take exams.<br>Achieve more.</p>
                <img src="<?= e($img('result-icon.webp')) ?>" width="120" height="110" alt="" class="am-float am-float-a" loading="lazy">
            </div>
        </div>
        <svg class="am-wave" viewBox="0 0 1440 90" preserveAspectRatio="none" aria-hidden="true"><path d="M0 40c240 60 480 60 720 20S1200 0 1440 40v50H0Z" fill="#fff"/></svg>
    </section>

    <!-- PRODUCTS -->
    <section id="products" class="relative z-10 mx-auto -mt-6 max-w-7xl px-4 pb-6 sm:px-6 lg:px-8" aria-label="Our products">
        <div class="grid gap-5 lg:grid-cols-2">
            <article class="am-card am-reveal">
                <div class="flex items-center gap-3">
                    <span class="am-ico bg-blue-600 text-white"><?= $i('school', 'h-7 w-7') ?></span>
                    <h2 class="font-display text-xl font-extrabold text-ink sm:text-2xl">School Management System</h2>
                </div>
                <div class="mt-4 grid items-center gap-4 sm:grid-cols-[1fr_.9fr]">
                    <div>
                        <p class="text-[15px] leading-7 text-slate-600">Run your school with ease. Handle students, teachers, classes, terms and results in one place, with every school's records kept separate.</p>
                        <ul class="mt-4 space-y-2 text-sm font-semibold text-slate-700">
                            <li class="am-tick"><?= $i('check', 'h-4 w-4') ?> Student and staff management</li>
                            <li class="am-tick"><?= $i('check', 'h-4 w-4') ?> Academic records and report cards</li>
                            <li class="am-tick"><?= $i('check', 'h-4 w-4') ?> Reports and analytics</li>
                        </ul>
                        <a href="#modules" class="am-more">Explore the modules <?= $i('arrow', 'h-4 w-4') ?></a>
                    </div>
                    <img src="<?= e($img('dashboard.webp')) ?>" width="1100" height="733" alt="A school dashboard with students, exams and pass-rate charts" class="am-shot" loading="lazy">
                </div>
            </article>

            <article class="am-card am-reveal">
                <div class="flex items-center gap-3">
                    <span class="am-ico bg-violet-600 text-white"><?= $i('clipboard', 'h-7 w-7') ?></span>
                    <h2 class="font-display text-xl font-extrabold text-ink sm:text-2xl">Aremu CBT</h2>
                </div>
                <div class="mt-4 grid items-center gap-4 sm:grid-cols-[1fr_.9fr]">
                    <div>
                        <p class="text-[15px] leading-7 text-slate-600">Conduct secure online exams with confidence. Students practise JAMB, WAEC and NECO style questions, and schools run their own timed exams.</p>
                        <ul class="mt-4 space-y-2 text-sm font-semibold text-slate-700">
                            <li class="am-tick"><?= $i('check', 'h-4 w-4') ?> Online exams, timed like the real CBT</li>
                            <li class="am-tick"><?= $i('check', 'h-4 w-4') ?> Instant marking and explanations</li>
                            <li class="am-tick"><?= $i('check', 'h-4 w-4') ?> Detailed result reports</li>
                        </ul>
                        <a href="<?= e(url('/')) ?>" class="am-more">Try the CBT free <?= $i('arrow', 'h-4 w-4') ?></a>
                    </div>
                    <img src="<?= e($img('student-preview.webp')) ?>" width="1100" height="619" alt="The student dashboard with a Start CBT Exam panel" class="am-shot" loading="lazy">
                </div>
            </article>
        </div>
    </section>

    <!-- FEATURE STRIP -->
    <section class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8" aria-label="Why it works well">
        <ul class="grid grid-cols-2 gap-3 md:grid-cols-3 lg:grid-cols-5">
            <?php foreach ([['bolt', 'Fast on any phone', 'Light pages that load quickly, even on weak networks.'], ['lock', 'Your data, our priority', 'Every school is kept apart, and we test it.'], ['cloud', 'Cloud ready', 'Open it from any device, anywhere.'], ['headset', 'Friendly support', 'Real people to help you get started.'], ['chart', 'Grows with you', 'From one class to a whole school.']] as [$ic, $t, $d]): ?>
                <li class="am-feature am-reveal"><span class="am-ico-sm"><?= $i($ic, 'h-6 w-6') ?></span><span><strong class="block text-sm text-ink"><?= e($t) ?></strong><span class="text-xs leading-5 text-slate-500"><?= e($d) ?></span></span></li>
            <?php endforeach; ?>
        </ul>
    </section>

    <!-- HOW IT WORKS -->
    <section id="how" class="am-section" aria-labelledby="how-title">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto max-w-2xl text-center am-reveal">
                <p class="am-eyebrow">Simple by design</p>
                <h2 id="how-title" class="mt-2 font-display text-3xl font-extrabold text-ink sm:text-4xl">From sign-up to your first exam</h2>
                <p class="mt-3 text-slate-600">Four steps. No installation, no server to manage.</p>
            </div>
            <ol class="am-steps mt-10 grid gap-5 md:grid-cols-2 lg:grid-cols-4">
                <?php foreach ([['school', 'Register your school', 'Create your school account with your name and email. Verify it and you become the school admin.'], ['cal', 'Set up your school', 'Add your classes, session and terms, upload your logo and choose your hero image.'], ['users', 'Invite everyone', 'Add teachers and students, and link parents to their children.'], ['clipboard', 'Run exams, share results', 'Set exams, mark instantly, publish results and print report cards.']] as $n => [$ic, $t, $d]): ?>
                    <li class="am-step am-reveal"><span class="am-step-n"><?= $n + 1 ?></span><span class="am-ico bg-blue-50 text-blue-700"><?= $i($ic, 'h-7 w-7') ?></span><h3 class="mt-4 font-display text-lg font-extrabold text-ink"><?= e($t) ?></h3><p class="mt-2 text-sm leading-6 text-slate-600"><?= e($d) ?></p></li>
                <?php endforeach; ?>
            </ol>
        </div>
    </section>

    <!-- MODULES -->
    <section id="modules" class="am-section am-section-tint" aria-labelledby="mod-title">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto max-w-2xl text-center am-reveal">
                <p class="am-eyebrow">Everything in one place</p>
                <h2 id="mod-title" class="mt-2 font-display text-3xl font-extrabold text-ink sm:text-4xl">The modules your school needs</h2>
                <p class="mt-3 text-slate-600">Start with what you need and switch on more as your school grows.</p>
            </div>
            <ul class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <?php foreach ([
                    ['users', 'Students and staff', 'Admissions, class lists, teacher accounts and subject assignments.', true],
                    ['clipboard', 'Results and report cards', 'Enter scores, apply your grading and print report cards.', true],
                    ['cap', 'CBT exams', 'Timed online exams for your school, marked instantly.', true],
                    ['book', 'Question bank', 'Reusable questions by subject and topic, plus ready-made practice.', true],
                    ['bell', 'Announcements and alerts', 'Tell students and staff what matters, with phone notifications.', true],
                    ['history', 'Records and history', 'Look up any student in any past session and term.', true],
                    ['heart', 'Parent portal', 'A parent dashboard for results, attendance, fees and notices.', false],
                    ['cal', 'Attendance', 'Daily attendance with reports by class and term.', false],
                    ['coins', 'Fees and payments', 'Fee schedules, receipts and online payment.', false],
                ] as [$ic, $t, $d, $live]): ?>
                    <li class="am-mod am-reveal">
                        <span class="am-ico-sm"><?= $i($ic, 'h-6 w-6') ?></span>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2"><h3 class="font-display text-base font-extrabold text-ink"><?= e($t) ?></h3><span class="<?= $live ? 'am-badge am-badge-live' : 'am-badge am-badge-soon' ?>"><?= $live ? 'Live' : 'Coming soon' ?></span></div>
                            <p class="mt-1 text-sm leading-6 text-slate-600"><?= e($d) ?></p>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </section>

    <!-- YOUR SCHOOL, YOUR LOOK -->
    <section id="about" class="am-section" aria-labelledby="look-title">
        <div class="mx-auto grid max-w-7xl items-center gap-10 px-4 sm:px-6 lg:grid-cols-2 lg:px-8">
            <div class="am-reveal">
                <p class="am-eyebrow">One platform, your own school portal</p>
                <h2 id="look-title" class="mt-2 font-display text-3xl font-extrabold text-ink sm:text-4xl">Every school gets a portal that feels like its own</h2>
                <p class="mt-4 leading-7 text-slate-600">Students and parents sign in to a page with your school's name, logo and photo. Behind it, one platform keeps every school's records completely separate, so you never see another school's data and they never see yours.</p>
                <ul class="mt-6 space-y-3">
                    <?php foreach (['Your school name, logo and hero image on the sign-in page and home page', 'Your school colours on printed report cards and documents', 'Separate sign-in for students, teachers, admins and parents', 'Built for phones first, and it can be installed like an app'] as $line): ?>
                        <li class="am-tick text-[15px] text-slate-700"><?= $i('check', 'h-5 w-5') ?> <?= e($line) ?></li>
                    <?php endforeach; ?>
                </ul>
                <div class="mt-7 flex flex-wrap gap-3"><a href="#pricing" class="am-btn-solid am-btn-lg">See plans</a><a href="<?= e(url('/privacy')) ?>" class="am-btn-line am-btn-lg">How we protect data</a></div>
            </div>
            <div class="am-reveal"><img src="<?= e($img('login-preview.webp')) ?>" width="1000" height="667" alt="A school sign-in page with the school's own name, logo and photo" class="am-shot am-shot-lg" loading="lazy"></div>
        </div>
    </section>

    <!-- PRICING -->
    <section id="pricing" class="am-section am-section-tint" aria-labelledby="price-title">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="mx-auto max-w-2xl text-center am-reveal">
                <p class="am-eyebrow">Pricing</p>
                <h2 id="price-title" class="mt-2 font-display text-3xl font-extrabold text-ink sm:text-4xl">Start free, pay when you grow</h2>
                <p class="mt-3 text-slate-600">Plans are being finalised. Tell us about your school and we will recommend the right one.</p>
            </div>
            <div class="mt-10 grid gap-5 lg:grid-cols-3">
                <?php foreach ([
                    ['Starter', 'Free', 'to try us out', ['Aremu CBT practice for students', 'One school portal with your name and logo', 'Student and teacher accounts', 'Results and basic report cards'], 'Start free', url('/get-started'), false],
                    ['School', 'Talk to us', 'for a working school', ['Everything in Starter', 'Your school exams and question bank', 'Records and history by session and term', 'Announcements with phone alerts', 'Parent portal, attendance and fees as they launch'], 'Choose School', url('/get-started'), true],
                    ['Group', 'Talk to us', 'for several campuses', ['Everything in School', 'More than one campus under one owner', 'Priority support', 'Help moving your existing records'], 'Talk to us', '#contact', false],
                ] as [$name, $price, $for, $list, $cta, $href, $hot]): ?>
                    <article class="am-plan <?= $hot ? 'is-hot' : '' ?> am-reveal">
                        <?php if ($hot): ?><span class="am-plan-flag">Most schools choose this</span><?php endif; ?>
                        <h3 class="font-display text-xl font-extrabold"><?= e($name) ?></h3>
                        <p class="mt-3 font-display text-3xl font-extrabold"><?= e($price) ?></p>
                        <p class="text-sm opacity-80"><?= e($for) ?></p>
                        <ul class="mt-5 space-y-2.5 text-sm">
                            <?php foreach ($list as $line): ?><li class="am-tick"><?= $i('check', 'h-4 w-4') ?> <?= e($line) ?></li><?php endforeach; ?>
                        </ul>
                        <a href="<?= e($href) ?>" class="<?= $hot ? 'am-btn-amber' : 'am-btn-solid' ?> mt-6 w-full justify-center"><?= e($cta) ?></a>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- FAQ -->
    <section id="faq" class="am-section" aria-labelledby="faq-title">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            <div class="text-center am-reveal"><p class="am-eyebrow">Questions</p><h2 id="faq-title" class="mt-2 font-display text-3xl font-extrabold text-ink sm:text-4xl">Questions schools ask us</h2></div>
            <div class="mt-8 space-y-3">
                <?php foreach ([
                    ['Is my school\'s data separate from other schools?', 'Yes. Every school\'s records are kept apart, and we run an automated check that signs in as one school and tries to reach another school\'s records on every page. It must find nothing before a change goes live.'],
                    ['Do students need a lot of mobile data?', 'The pages are light and built for phones. During an exam, answers are saved on the device first and sent when the network allows, so a dropped signal does not lose work. Download-for-offline practice is on our roadmap.'],
                    ['Can parents see their child\'s results?', 'Parents can check a result today using the school\'s result slip. A full parent dashboard with results, attendance, fees and notices is being built.'],
                    ['Can we use our school colours?', 'Your school name, logo and hero image appear on your portal. Your school colours appear on printed report cards and documents.'],
                    ['Which exams can students practise?', 'JAMB, WAEC and NECO style practice series, plus your school\'s own exams. The practice questions are written for the exam syllabus.'],
                    ['Is it really free to start?', 'The Starter plan is free so you can try the platform with your students before you decide.'],
                ] as [$q, $a]): ?>
                    <details class="am-faq am-reveal"><summary><span><?= e($q) ?></span><?= $i('chev', 'h-5 w-5 am-faq-ico') ?></summary><p><?= e($a) ?></p></details>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- WHY / CTA -->
    <section id="contact" class="am-cta" aria-labelledby="why-title">
        <div class="mx-auto grid max-w-7xl items-center gap-8 px-4 py-16 sm:px-6 lg:grid-cols-2 lg:px-8">
            <div class="relative z-10 am-reveal">
                <h2 id="why-title" class="font-display text-3xl font-extrabold text-white sm:text-4xl">Why choose <?= e($brand) ?>?</h2>
                <p class="mt-3 max-w-lg text-blue-100">We combine innovation, reliability and fair pricing to give your school the best learning technology.</p>
                <ul class="mt-6 space-y-3 text-white">
                    <?php foreach (['Made for Nigerian schools and exams: JAMB, WAEC, NECO and your own', 'Easy to use on any phone', 'Every school\'s data kept separate and tested', 'Plans that start free'] as $line): ?>
                        <li class="am-tick am-tick-light"><?= $i('check', 'h-5 w-5') ?> <?= e($line) ?></li>
                    <?php endforeach; ?>
                </ul>
                <div class="mt-8 flex flex-wrap items-center gap-3">
                    <?php if ($contact !== ''): ?><a href="mailto:<?= e($contact) ?>" class="am-btn-amber am-btn-lg">Partner with us <?= $i('arrow', 'h-5 w-5') ?></a><?php else: ?><a href="<?= e(url('/')) ?>" class="am-btn-amber am-btn-lg">Try the CBT free <?= $i('arrow', 'h-5 w-5') ?></a><?php endif; ?>
                    <a href="<?= e(url('/login')) ?>" class="am-btn-outline am-btn-lg">School sign in</a>
                </div>
                <?php if ($contact !== ''): ?><p class="mt-4 text-sm text-blue-200">Or write to <a class="font-semibold text-white underline" href="mailto:<?= e($contact) ?>"><?= e($contact) ?></a></p><?php endif; ?>
            </div>
            <div class="relative am-reveal" aria-hidden="true"><img src="<?= e($img('book-glow.webp')) ?>" width="900" height="600" alt="" class="am-cta-art" loading="lazy"><p class="am-hand am-hand-r">Building a smarter<br>education ecosystem</p></div>
        </div>
    </section>
</main>

<footer class="am-footer">
    <div class="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
        <div class="grid gap-8 md:grid-cols-[1.4fr_1fr_1fr_1fr]">
            <div>
                <p class="flex items-center gap-3 font-display text-lg font-extrabold uppercase text-white"><span class="am-logo-tile"><img src="<?= $mark ?>" width="36" height="36" alt="" loading="lazy"></span><?= e($brand) ?></p>
                <p class="mt-3 max-w-xs text-sm leading-6 text-blue-200"><?= e($tag) ?></p>
            </div>
            <div><h3>Products</h3><ul><li><a href="#products">School Management</a></li><li><a href="<?= e(url('/')) ?>">Aremu CBT</a></li><li><a href="#modules">Modules</a></li></ul></div>
            <div><h3>Company</h3><ul><li><a href="#about">About us</a></li><li><a href="#pricing">Pricing</a></li><li><a href="#faq">Questions</a></li></ul></div>
            <div><h3>Sign in</h3><ul><li><a href="<?= e(url('/student/login')) ?>">Student</a></li><li><a href="<?= e(url('/login')) ?>">Teacher or admin</a></li><li><a href="<?= e(url('/check-result')) ?>">Check a result</a></li></ul></div>
        </div>
        <div class="mt-10 flex flex-col gap-2 border-t border-white/15 pt-6 text-sm text-blue-200 sm:flex-row sm:justify-between">
            <p>&copy; <?= date('Y') ?> <?= e($brand) ?>. All rights reserved.</p>
            <p><a class="hover:text-white" href="<?= e(url('/privacy')) ?>">Privacy</a> &middot; <a class="hover:text-white" href="<?= e(url('/terms')) ?>">Terms</a></p>
        </div>
    </div>
</footer>
</body>
</html>
