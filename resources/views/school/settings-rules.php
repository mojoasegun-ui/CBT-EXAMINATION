<?php
declare(strict_types=1);
/**
 * School settings > Exam rules: who must approve teachers' exams and questions, plus what is waiting right now.
 *
 * @var array{exam_approval: bool, question_review: bool} $rules @var list<array<string,mixed>> $pendingExams @var int $pendingQuestions
 */
$switch = static function (string $name, bool $on, string $icon, string $title, string $onText, string $offText): string {
    return '<label class="rule-card" data-rule>'
        . '<span class="rule-card__icon">' . icon($icon, 'h-6 w-6') . '</span>'
        . '<span class="rule-card__body"><b>' . e($title) . '</b>'
        . '<small class="rule-card__state" data-on="' . e($onText) . '" data-off="' . e($offText) . '">' . e($on ? $onText : $offText) . '</small></span>'
        . '<input type="checkbox" class="sr-only" name="' . e($name) . '" value="1" ' . ($on ? 'checked' : '') . ' role="switch">'
        . '<span class="rule-switch" aria-hidden="true"><span></span></span></label>';
};
?>
<div><p class="eyebrow">School</p><h1 class="mt-2 font-display text-[30px] font-semibold text-ink">Exam rules</h1>
    <p class="mt-1 max-w-2xl text-sm text-muted">Decide what teachers can do on their own. Turn approvals off when you are away, so tests are never held up; turn them on when you want to check everything first.</p></div>
<?php $active = 'rules'; require __DIR__ . '/../partials/school/settings-tabs.php'; ?>

<div class="mt-6 grid gap-6 lg:grid-cols-3">
    <form method="post" action="<?= e(url('/school/settings/rules')) ?>" class="card card-body space-y-4 lg:col-span-2" data-submit-once data-stagger>
        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
        <?= $switch('exam_approval', $rules['exam_approval'], 'shield', 'Teachers’ exams need my approval',
            'On: a teacher’s Publish sends you a request. Students see the exam only after you approve it.',
            'Off: teachers publish their own exams straight away.') ?>
        <?= $switch('question_review', $rules['question_review'], 'list-checks', 'Teachers’ questions need review',
            'On: questions teachers write or import wait for you (or a reviewer) before they can be used in exams.',
            'Off: teachers’ questions are published straight away and can be used at once. You can still archive any question later.') ?>
        <?= $switch('reminders', $rules['reminders'], 'bell', 'Exam reminders on students’ phones',
            'On: students get “you have Mathematics tomorrow at 10:00” the evening before, and “starts in 30 minutes” for CBT exams. The teacher is reminded too.',
            'Off: no automatic reminders. Announcements and results alerts still work.') ?>
        <p class="flex items-start gap-2 rounded-2xl bg-soft p-4 text-sm text-muted"><?= icon('info', 'mt-0.5 h-4 w-4 shrink-0') ?>
            <span>Administrators never need approval. Quick paper tests (your own printed paper) are written in class, so they are ready as soon as a teacher saves them. You get a phone notification for every request.</span></p>
        <div class="flex justify-end"><button class="btn btn-primary btn-lg"><?= icon('check') ?><span data-label>Save exam rules</span></button></div>
    </form>

    <aside class="card self-start" data-stagger>
        <div class="card-header"><div><p class="eyebrow">Right now</p><h2 class="card-title mt-1">Waiting for you</h2></div>
            <span class="badge <?= ($pendingExams || $pendingQuestions) ? 'badge-amber' : 'badge-green' ?>"><?= count($pendingExams) + $pendingQuestions ?></span></div>
        <div class="space-y-2 px-4 pb-4">
            <?php if ($pendingExams === [] && $pendingQuestions === 0): ?>
                <p class="flex items-center gap-3 rounded-2xl bg-soft px-4 py-4 text-sm text-muted"><?= icon('check-circle', 'h-5 w-5 text-emerald-500') ?>Nothing waiting. All caught up.</p>
            <?php endif; ?>
            <?php foreach ($pendingExams as $x): ?>
                <a class="rule-pending" href="<?= e(url('/school/exams/' . $x['id'])) ?>">
                    <span class="icon-tile h-10 w-10"><?= icon('calendar', 'h-5 w-5') ?></span>
                    <span class="min-w-0 flex-1"><b class="block truncate text-ink"><?= e((string) $x['title']) ?></b>
                        <small class="text-muted"><?= e((string) ($x['requester'] ?? 'A teacher')) ?> · <?= e(time_ago((string) $x['approval_requested_at'])) ?></small></span>
                    <?= icon('arrow-right', 'h-4 w-4 text-muted') ?></a>
            <?php endforeach; ?>
            <?php if ($pendingQuestions > 0): ?>
                <a class="rule-pending" href="<?= e(url('/school/bank?status=review')) ?>">
                    <span class="icon-tile h-10 w-10"><?= icon('list-checks', 'h-5 w-5') ?></span>
                    <span class="min-w-0 flex-1"><b class="block text-ink"><?= $pendingQuestions ?> question<?= $pendingQuestions === 1 ? '' : 's' ?> to review</b><small class="text-muted">In the question bank</small></span>
                    <?= icon('arrow-right', 'h-4 w-4 text-muted') ?></a>
            <?php endif; ?>
        </div>
    </aside>
</div>
<script nonce="<?= e($cspNonce) ?>">
// The text under each switch follows it, so the admin always reads what the current choice means.
document.querySelectorAll("[data-rule]").forEach((card) => {
    const box = card.querySelector("input"), state = card.querySelector(".rule-card__state");
    box.addEventListener("change", () => { state.textContent = box.checked ? state.dataset.on : state.dataset.off; });
});
</script>
