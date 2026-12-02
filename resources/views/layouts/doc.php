<?php
declare(strict_types=1);
/** Reading layout for public documents (privacy notice, terms): the shared Aremu CBT header, footer and phone bar. @var string $content @var string $title @var string $appName */
$full = false;
require __DIR__ . '/../partials/front-vars.php';
?>
<!doctype html>
<html lang="en">
<head>
    <?php require __DIR__ . '/../partials/portal/head.php'; ?>
</head>
<body class="hx-body">
<a href="#main" class="hx-skip">Skip to content</a>
<?php $navActive = ''; require __DIR__ . '/../partials/front-nav.php'; ?>
<main id="main" class="hx-doc">
    <article class="legal"><?= $content ?></article>
</main>
<?php require __DIR__ . '/../partials/front-footer.php'; ?>
</body>
</html>
