<?php
declare(strict_types=1);
/** Student sign-in (the staff form is on the page too, for the Teacher/Admin tabs). @var string $schoolCode @var array $errors @var array $old */
$mode = 'student';
$next = null;
ob_start();
require __DIR__ . '/../partials/signin-tabs.php';
$tabsHtml = ob_get_clean();
?>
<h2 class="si-h" data-si-h><?= e($activeTab[4]) ?></h2>
<p class="si-sub" data-si-sub><?= e($activeTab[5]) ?></p>
<?= $tabsHtml ?>
<?php require __DIR__ . '/../partials/signin-forms.php'; ?>
