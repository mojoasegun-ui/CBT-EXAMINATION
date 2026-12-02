<?php
declare(strict_types=1);
/**
 * Aremu CBT public form pages: register a school, confirm by email, forgot / reset password, check a result.
 * Same header, footer and phone bar as the home page, but the form is on screen straight away (no hero, no slide-up sheet).
 * Desktop: a side panel with the benefits on the left, the form card on the right. Phone: short heading, then the card.
 * The controller passes 'side' (register | recover | result) to choose the wording.
 * @var string $content @var string $appName @var string|null $side
 */
$full = false;
require __DIR__ . '/../partials/front-vars.php';
$sides = [
    'register' => ['Start free', 'Set up your school in about two minutes', ['Free for 30 days, no card needed', 'Add classes, teachers and students, or import from Excel', 'Run CBT exams and print report cards', 'Your data is private to your school']],
    'recover' => ['Account help', 'Get back into your account', ['We email a one-time link', 'The link works once and expires in one hour', 'Students: ask your teacher to reset your password']],
    'result' => ['Parents and guardians', 'Check your child’s result', ['Use the school code and admission number', 'Needs the result code printed on the report card', 'No account or password needed']],
];
$info = $sides[$side ?? 'register'] ?? $sides['register'];
?>
<!doctype html>
<html lang="en">
<head>
    <?php require __DIR__ . '/../partials/portal/head.php'; ?>
</head>
<body class="hx-body hx-formpage">
<?php require __DIR__ . '/../partials/portal/toasts.php'; ?>
<a class="hx-skip" href="#form">Skip to the form</a>

<?php $navActive = ($side ?? 'register') === 'register' ? 'register' : ''; require __DIR__ . '/../partials/front-nav.php'; ?>

<main id="main" class="hx-form-main">
    <div class="hx-form-grid">
        <aside class="hx-form-side">
            <p class="hx-eyebrow"><?= e($info[0]) ?></p>
            <h1><?= e($info[1]) ?></h1>
            <ul>
                <?php foreach ($info[2] as $point): ?><li><?= icon('check-circle', 'h-5 w-5') ?><span><?= e($point) ?></span></li><?php endforeach; ?>
            </ul>
        </aside>
        <section class="hx-form-card" id="form" aria-label="<?= e((string) ($title ?? 'Form')) ?>">
            <div class="hx-card sx-card">
                <div class="hx-card-head">
                    <span class="hx-card-cap"><?= $cap ?></span>
                    <p class="hx-card-name"><?= e($nameA) ?><b><?= e($nameB) ?></b></p>
                </div>
                <?= $content ?>
            </div>
        </section>
    </div>
</main>

<?php require __DIR__ . '/../partials/front-footer.php'; ?>
</body>
</html>
