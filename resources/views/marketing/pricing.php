<?php
declare(strict_types=1);
/**
 * Public pricing page. Plans come from Owner Console > Plans (price per student per term, student limit, features);
 * the parent-fee option shows the default split. Term/Year toggle and the cost calculator are in pricing.js; without
 * JavaScript the page shows per-term prices.
 * @var string $appName @var string $tagline @var list<array<string,mixed>> $plans @var array<string,string> $featureNames
 * @var int $parentFee @var int $schoolShare @var string $cspNonce
 */
$full = false;
require __DIR__ . '/../partials/front-vars.php';
$naira = static fn (int $kobo): string => '₦' . number_format(intdiv($kobo, 100));
$paid = array_values(array_filter($plans, static fn (array $p): bool => (int) $p['price_per_student_kobo'] > 0));
$popular = $paid[count($paid) - 1]['code'] ?? '';   // the fuller paid plan is highlighted
$platformShare = $parentFee - $schoolShare;
$planCopy = [
    'trial' => ['Try everything with a small group of students.', 'Start free'],
    'basic' => ['CBT exams, question bank, results and report cards.', 'Choose Basic'],
    'pro' => ['Everything a busy exam season needs, with anti-cheating.', 'Choose Pro'],
    'enterprise' => ['For large schools and groups of schools.', 'Talk to us'],
];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Pricing · <?= e($appName) ?> · CBT and results for schools</title>
    <meta name="description" content="<?= e($appName) ?> pricing: free trial, then a small fee per student per term for CBT exams, results and report cards. Or let parents pay online and your school earns from every student.">
    <meta name="theme-color" content="#062B83">
    <link rel="canonical" href="<?= e(url('/pricing')) ?>">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= e(asset('icons/favicon-32.png')) ?>">
    <link rel="apple-touch-icon" href="<?= e(asset('icons/apple-touch-icon.png')) ?>">
    <link rel="preload" href="<?= e(asset('fonts/inter-var.woff2')) ?>" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="<?= e(asset('css/portal.css')) ?>">
    <script nonce="<?= e($cspNonce) ?>">document.documentElement.classList.add('js');document.documentElement.dataset.theme='light';</script>
</head>
<body class="hx-body pr-body">
<?php $navActive = 'pricing'; require __DIR__ . '/../partials/front-nav.php'; ?>

<main id="main">
    <section class="pr-hero">
        <p class="hx-badge"><?= icon('sparkles', 'h-4 w-4') ?>Simple, per-student pricing</p>
        <h1 class="pr-title">Pay only for the students <span>who use it</span></h1>
        <p class="pr-lead">Start free for 30 days. Then a small fee per student per term, with no setup cost and no contract. Or let parents pay online and your school earns from every student.</p>
        <div class="pr-toggle" role="radiogroup" aria-label="Show prices per" data-pr-toggle>
            <button type="button" role="radio" aria-checked="true" data-pr-period="term">Per term</button>
            <button type="button" role="radio" aria-checked="false" data-pr-period="year">Per year <small>3 terms</small></button>
        </div>
    </section>

    <section class="pr-plans" aria-label="Plans">
        <?php foreach ($plans as $p):
            $code = (string) $p['code'];
            $price = (int) $p['price_per_student_kobo'];
            [$blurb, $cta] = $planCopy[$code] ?? [(string) ($p['description'] ?? ''), 'Choose ' . $p['name']];
            $isPopular = $code === $popular;
            $href = $code === 'enterprise' ? url('/aremu#contact') : url('/get-started');
            $limit = $p['max_students'] !== null ? 'Up to ' . number_format((int) $p['max_students']) . ' students' : 'Unlimited students'; ?>
            <article class="pr-card <?= $isPopular ? 'is-popular' : '' ?>">
                <?php if ($isPopular): ?><span class="pr-ribbon">Most popular</span><?php endif; ?>
                <h2><?= e((string) $p['name']) ?></h2>
                <p class="pr-blurb"><?= e($blurb) ?></p>
                <div class="pr-price">
                    <?php if ($price > 0): ?>
                        <b data-pr-amount data-term="<?= intdiv($price, 100) ?>"><?= e($naira($price)) ?></b><span data-pr-unit>per student / term</span>
                    <?php elseif ($code === 'enterprise'): ?>
                        <b>Custom</b><span>volume pricing</span>
                    <?php else: ?>
                        <b>Free</b><span>for 30 days</span>
                    <?php endif; ?>
                </div>
                <p class="pr-limit"><?= icon('users', 'h-4 w-4') ?><?= e($limit) ?></p>
                <a class="hx-btn <?= $isPopular ? 'hx-btn-orange' : 'hx-btn-light' ?> pr-cta" href="<?= e($href) ?>"><?= e($cta) ?><?= icon('arrow-right', 'h-4 w-4') ?></a>
                <ul class="pr-features">
                    <li><?= icon('check', 'h-4 w-4') ?>CBT exams, paper tests with phone scanning</li>
                    <li><?= icon('check', 'h-4 w-4') ?>Results, positions and report cards</li>
                    <?php foreach ($featureNames as $key => $label): if (!in_array($key, $p['features'], true)) { continue; } ?>
                        <li><?= icon('check', 'h-4 w-4') ?><?= e($label) ?></li>
                    <?php endforeach; ?>
                </ul>
            </article>
        <?php endforeach; ?>
    </section>

    <?php if ($paid !== []): ?>
    <section class="pr-calc" aria-labelledby="calc-t" data-pr-calc>
        <div>
            <p class="hx-eyebrow">Cost calculator</p>
            <h2 id="calc-t" class="pr-h2">What would my school pay?</h2>
            <label class="pr-range"><span>Number of students <b data-pr-count>300</b></span>
                <input type="range" min="20" max="3000" step="10" value="300" data-pr-students aria-label="Number of students"></label>
        </div>
        <div class="pr-calc-out">
            <?php foreach ($paid as $p): ?>
                <div><span><?= e((string) $p['name']) ?></span><b data-pr-total data-rate="<?= intdiv((int) $p['price_per_student_kobo'], 100) ?>" data-max="<?= $p['max_students'] !== null ? (int) $p['max_students'] : 0 ?>">₦—</b><small data-pr-total-unit>per term</small></div>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

    <section class="pr-parents" aria-labelledby="par-t">
        <div class="pr-parents-copy">
            <p class="hx-eyebrow">Or let parents pay</p>
            <h2 id="par-t" class="pr-h2">Your school earns from every student</h2>
            <p>Parents pay a small CBT fee online each term. The payment is split automatically: your school’s share goes straight to your bank account. You collect nothing by hand and pay nothing upfront.</p>
            <span class="pr-soon"><?= icon('clock', 'h-4 w-4') ?>Online payments are launching soon</span>
        </div>
        <div class="pr-flow" aria-label="How a parent payment is split">
            <div class="pr-flow-pay"><span>Parent pays</span><b><?= e($naira($parentFee)) ?></b><small>per student per term</small></div>
            <div class="pr-flow-arrow" aria-hidden="true"><?= icon('arrow-right', 'h-5 w-5') ?></div>
            <div class="pr-flow-split">
                <div class="is-school"><span>Your school</span><b><?= e($naira($schoolShare)) ?></b><small>straight to your bank</small></div>
                <div><span><?= e($appName) ?></span><b><?= e($naira($platformShare)) ?></b><small>hosting, support &amp; updates</small></div>
            </div>
        </div>
    </section>

    <section class="hx-section" aria-labelledby="faq-t">
        <p class="hx-eyebrow">Questions</p>
        <h2 id="faq-t" class="hx-h2">Pricing questions</h2>
        <div class="pr-faq">
            <?php foreach ([
                ['Who counts as a student?', 'Only active students in your school on the platform. Students who leave or graduate stop counting.'],
                ['What happens after the 30-day trial?', 'Choose a plan and pay for the term. Your classes, questions and results stay exactly as they are.'],
                ['Is there a setup fee or contract?', 'No. You pay per term and can stop at the end of any term.'],
                ['Can parents pay instead of the school?', 'Yes. With the parent option, each parent pays online and the school’s share goes straight to the school’s bank account.'],
                ['Is our data private?', 'Yes. Every school’s students, questions and results are kept separate and are never shared with other schools.'],
                ['Do students need computers?', 'No. Students can write on phones, tablets or computers, or on paper with answer sheets scanned by a teacher’s phone.'],
            ] as [$q, $a]): ?>
                <details class="pr-q"><summary><?= e($q) ?><?= icon('plus', 'h-5 w-5') ?></summary><p><?= e($a) ?></p></details>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="hx-band" aria-labelledby="cta-t">
        <h2 id="cta-t">Start your free 30-day trial today</h2>
        <p>Set up your school in about two minutes. No card needed.</p>
        <div class="hx-ctas hx-ctas-center"><a class="hx-btn hx-btn-orange hx-btn-lg" href="<?= e(url('/get-started')) ?>"><?= icon('sparkles', 'h-5 w-5') ?>Get Started Free</a><a class="hx-btn hx-btn-light hx-btn-lg" href="<?= e(url('/aremu#contact')) ?>">Request a Demo</a></div>
    </section>
</main>

<?php require __DIR__ . '/../partials/front-footer.php'; ?>
<script defer src="<?= e(asset('js/signin.js')) ?>"></script>
<script defer src="<?= e(asset('js/pricing.js')) ?>"></script>
</body>
</html>
