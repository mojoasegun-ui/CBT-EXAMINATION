<?php
declare(strict_types=1);
/** Tabs shared by the school settings pages. @var string $active 'profile'|'rules' */
$tabs = ['profile' => ['Profile & branding', '/school/settings', 'sliders'], 'rules' => ['Exam rules', '/school/settings/rules', 'shield']];
?>
<nav class="tabs mt-5 max-w-full" aria-label="School settings">
    <?php foreach ($tabs as $key => [$label, $href, $ic]): ?>
        <a class="tab inline-flex items-center gap-2" href="<?= e(url($href)) ?>" <?= ($active ?? '') === $key ? 'aria-current="page"' : '' ?>><?= icon($ic, 'h-4 w-4') ?><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>
