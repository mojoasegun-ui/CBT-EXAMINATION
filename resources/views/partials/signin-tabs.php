<?php
declare(strict_types=1);
/**
 * Role tabs on the sign-in card: Student, Teacher, Admin. Each is a real link (works without JavaScript); signin.js switches
 * them instantly when both forms are on the page and updates the heading from data-h / data-sub. Teacher and Admin share
 * the staff sign-in (the account's role decides what opens). Parents use the result check (linked under the card).
 * Sets $activeTab = [label, icon, href, panel, heading, subheading] for the page heading. @var string $mode student|staff|parent
 */
$tab = match (true) {
    $mode === 'staff' && ($_GET['as'] ?? '') === 'admin' => 'admin',
    $mode === 'staff' => 'teacher',
    default => $mode,
};
$tabs = [
    'student' => ['Student', 'user', '/student/login', 'student', 'Access your CBT platform', 'Sign in to take exams, practise and see your results.'],
    'teacher' => ['Teacher', 'users', '/login', 'staff', 'Teacher sign in', 'Your classes, exams, scores and report cards.'],
    'admin' => ['Admin', 'shield', '/login?as=admin', 'staff', 'School admin sign in', 'Manage your school, staff, students and results.'],
];
$parentTab = ['Parent', 'user', '/check-result', '', 'Check your child’s result', 'Use the school code, admission number and the result code on the report card.'];
?>
<nav class="si-tabs" aria-label="Choose how you sign in" data-si-tabs>
    <?php foreach ($tabs as $key => [$label, $iconName, $href, $panel, $h, $sub]): ?>
        <a href="<?= e(url($href)) ?>" class="si-tab" data-si-tab="<?= e($key) ?>" data-si-target="<?= e($panel) ?>" data-h="<?= e($h) ?>" data-sub="<?= e($sub) ?>"
           <?= $key === $tab ? 'aria-current="page"' : '' ?>><?= icon($iconName, 'h-[18px] w-[18px]') ?><span><?= e($label) ?></span></a>
    <?php endforeach; ?>
</nav>
<?php $activeTab = $tabs[$tab] ?? $parentTab; ?>
