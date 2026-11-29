<?php
declare(strict_types=1);
/**
 * @var array<string,mixed>|null $question @var list<string> $subjectList @var list<array> $passages @var string $area @var bool $canReview
 * @var array $errors @var array $old
 */
use ExamCore\Models\BankQuestion as B;

$isEdit = $question !== null;
$canEdit ??= true;
$v = static fn (string $k, string $d = ''): string => (string) ($old[$k] ?? ($question[$k] ?? $d));
$base = '/' . $area . '/bank';
$answer = strtolower($v('correct_option', 'A'));
$ro = $canEdit ? '' : ' disabled';
$badge = ['draft' => 'badge-gray', 'review' => 'badge-amber', 'published' => 'badge-green', 'archived' => 'badge-gray'];
?>
<a href="<?= e(url($base)) ?>" class="inline-flex items-center gap-1.5 text-sm font-medium text-muted hover:text-ink"><?= icon('arrow-left', 'h-4 w-4') ?>Question bank</a>
<div class="mt-3 flex flex-wrap items-center gap-3">
    <h1 class="font-display text-[30px] font-semibold text-ink"><?= $isEdit ? 'Question #' . (int) $question['id'] : 'New question' ?></h1>
    <?php if ($isEdit): ?><span class="badge badge-dot <?= $badge[$question['status']] ?>"><?= e(B::STATUSES[$question['status']]) ?></span><?php endif; ?>
</div>
<?php if ($isEdit && $question['status'] === 'draft' && $question['review_note']): ?>
    <p class="mt-3 flex gap-2 rounded-2xl border border-amber-200 bg-amber-50/70 p-3 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-200"><?= icon('alert', 'h-4 w-4 shrink-0') ?>Reviewer’s note: <?= e($question['review_note']) ?></p>
<?php endif; ?>

<?php if ($canEdit && !$isEdit): ?>
    <details class="card mt-6 overflow-hidden" data-paste-box>
        <summary class="flex cursor-pointer items-center gap-3 px-5 py-4 font-semibold text-ink"><?= icon('sparkles', 'h-5 w-5 text-brand') ?>Paste a whole question<span class="ml-auto text-xs font-normal text-muted">fastest way · optional</span></summary>
        <div class="space-y-3 border-t border-line p-5">
            <p class="text-sm text-muted">Copy a question from Word, WhatsApp or a past paper and paste it below. We fill the form for you. Check it, then save.</p>
            <textarea class="textarea min-h-36 font-mono text-sm" data-paste-input aria-label="Paste a question" placeholder="Which of these is a noble gas?&#10;A. Oxygen&#10;B. Neon&#10;C. Nitrogen&#10;D. Hydrogen&#10;Answer: B&#10;Explanation: Neon is in group 0."></textarea>
            <div class="flex flex-wrap items-center gap-3"><button type="button" class="btn btn-primary" data-paste-fill><?= icon('check') ?>Fill the form</button><p class="text-sm" data-paste-status role="status"></p></div>
        </div>
    </details>
<?php endif; ?>

<form method="post" action="<?= e(url($isEdit ? $base . '/' . $question['id'] : $base)) ?>" enctype="multipart/form-data" class="mt-6 grid gap-6 pb-32 lg:grid-cols-3 lg:pb-0" data-submit-once data-question-form <?= $isEdit ? '' : 'data-draft="question-new"' ?> novalidate>
    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
    <div class="min-w-0 space-y-6 lg:col-span-2">
        <section class="card card-body">
            <label class="label" for="f-body"><span class="mr-2 inline-grid h-6 w-6 place-items-center rounded-full bg-brand text-xs font-bold text-white">1</span>Question</label>
            <textarea class="textarea min-h-32 text-[15px] leading-7 <?= isset($errors['body']) ? 'input-error' : '' ?>" id="f-body" name="body" required <?= $ro ?> data-preview-source="body" placeholder="Type the question. Tip: x^2 for powers, H_2O for small numbers, **word** for bold."><?= e($v('body')) ?></textarea>
            <?= field_error($errors, 'body') ?>
        </section>

        <section class="card card-body">
            <fieldset>
                <legend class="label"><span class="mr-2 inline-grid h-6 w-6 place-items-center rounded-full bg-brand text-xs font-bold text-white">2</span>Answer options</legend>
                <p class="mb-3 text-sm text-muted">Type each option, then <b class="text-ink">tap the letter of the correct answer</b>. It turns green.</p>
                <div class="space-y-2.5">
                    <?php foreach (['a', 'b', 'c', 'd', 'e'] as $letter): $L = strtoupper($letter); $hideE = $letter === 'e' && $v('option_e') === '' && $answer !== 'e'; ?>
                        <div class="qf-option flex items-center gap-2.5 rounded-2xl border border-line p-1.5 pr-3 transition has-[:checked]:border-emerald-400 has-[:checked]:bg-emerald-50/60 dark:has-[:checked]:bg-emerald-950/30 <?= $hideE ? 'hidden' : '' ?>" <?= $letter === 'e' ? 'data-option-e' : '' ?>>
                            <label class="relative shrink-0 cursor-pointer" title="Mark <?= $L ?> as the correct answer">
                                <input type="radio" name="correct_option" value="<?= $L ?>" class="peer sr-only" <?= $answer === $letter ? 'checked' : '' ?> <?= $ro ?>>
                                <span class="grid h-11 w-11 place-items-center rounded-xl border-2 border-line bg-soft text-base font-bold text-muted transition peer-checked:border-emerald-500 peer-checked:bg-emerald-500 peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-brand/40"><?= $L ?></span>
                                <span class="sr-only">Option <?= $L ?> is correct</span>
                            </label>
                            <input class="input min-w-0 flex-1 border-0 bg-transparent px-1 shadow-none focus:ring-0" name="option_<?= $letter ?>" value="<?= e($v('option_' . $letter)) ?>" <?= $ro ?> placeholder="<?= $letter <= 'd' ? 'Option ' . $L : 'Option E (optional)' ?>" aria-label="Option <?= $L ?>" data-preview-source="option_<?= $letter ?>">
                            <span class="qf-correct shrink-0 rounded-full bg-emerald-600 px-2 py-0.5 text-[11px] font-bold uppercase tracking-wide text-white">Correct</span>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php if ($canEdit && $v('option_e') === '' && $answer !== 'e'): ?><button type="button" class="btn btn-ghost btn-sm mt-2" data-add-e><?= icon('plus', 'h-4 w-4') ?>Add option E</button><?php endif; ?>
                <?= field_error($errors, 'option_a') . field_error($errors, 'option_b') . field_error($errors, 'option_c') . field_error($errors, 'option_d') . field_error($errors, 'option_e') . field_error($errors, 'correct_option') ?>
            </fieldset>
        </section>

        <section class="card card-body space-y-5">
            <?= field('explanation', 'Explanation (optional)', $v('explanation'), $errors, ['type' => 'textarea', 'hint' => 'why the answer is right · students see it after results', 'attrs' => $ro]) ?>
            <details <?= ($isEdit && ($question['image_path'] || $question['passage_id'])) || isset($errors['passage_id']) ? 'open' : '' ?>>
                <summary class="cursor-pointer text-sm font-semibold text-brand">Add an image, diagram or reading passage</summary>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div>
                        <p class="label">Image or diagram <span class="label-hint">· optional</span></p>
                        <?php if ($isEdit && $question['image_path']): ?>
                            <img src="<?= e(url('/' . $question['image_path'])) ?>" alt="Question image" class="mb-2 max-h-40 rounded-2xl border border-line bg-white object-contain p-1">
                            <label class="mb-2 flex items-center gap-2 text-xs text-muted"><input type="checkbox" class="checkbox" name="remove_image" value="1" <?= $ro ?>>Remove image</label>
                        <?php endif; ?>
                        <input type="file" name="image" accept="image/png,image/jpeg,image/webp" class="block w-full text-sm text-muted file:mr-3 file:rounded-full file:border-0 file:bg-soft file:px-4 file:py-2 file:text-sm file:font-semibold file:text-ink" <?= $ro ?>>
                    </div>
                    <?= field('passage_id', 'Linked passage', $v('passage_id'), $errors, ['type' => 'select', 'empty' => 'None', 'options' => array_column($passages, 'title', 'id'), 'hint' => 'for comprehension', 'attrs' => $ro]) ?>
                </div>
            </details>
        </section>

        <section class="card overflow-hidden">
            <div class="card-header"><div><p class="eyebrow">Live preview</p><h2 class="card-title mt-1">How students will see it</h2></div></div>
            <div class="px-6 pb-6">
                <p class="text-[17px] leading-8 text-ink" data-preview="body"><?= rich_text($v('body')) ?: '<span class="text-subtle">Your question appears here…</span>' ?></p>
                <ol class="mt-4 grid gap-2">
                    <?php foreach (['a', 'b', 'c', 'd', 'e'] as $letter): ?>
                        <li class="flex items-center gap-3 rounded-2xl border border-line px-4 py-3 text-[15px] <?= $v('option_' . $letter) === '' ? 'hidden' : '' ?>" data-preview-row="option_<?= $letter ?>">
                            <span class="grid h-7 w-7 place-items-center rounded-lg bg-soft text-xs font-bold text-muted"><?= strtoupper($letter) ?></span><span data-preview="option_<?= $letter ?>"><?= rich_text($v('option_' . $letter)) ?></span></li>
                    <?php endforeach; ?>
                </ol>
            </div>
        </section>
    </div>

    <aside class="min-w-0 space-y-6 lg:sticky lg:top-28 lg:self-start">
        <section class="card card-body space-y-4">
            <p class="label"><span class="mr-2 inline-grid h-6 w-6 place-items-center rounded-full bg-brand text-xs font-bold text-white">3</span>Where it belongs</p>
            <?= field('subject', 'Subject', $v('subject', (string) ($_GET['subject'] ?? '')), $errors, ['type' => 'select', 'empty' => 'Choose', 'options' => array_combine($subjectList, $subjectList), 'required' => true, 'attrs' => $ro]) ?>
            <?= field('topic', 'Topic', $v('topic', (string) ($_GET['topic'] ?? '')), $errors, ['placeholder' => 'e.g. Quadratic equations', 'hint' => 'lets you pick by topic in exams', 'attrs' => $ro]) ?>
            <div class="grid grid-cols-2 gap-3">
                <?= field('difficulty', 'Difficulty', $v('difficulty', 'medium'), $errors, ['type' => 'select', 'options' => B::DIFFICULTIES, 'attrs' => $ro]) ?>
                <?= field('marks', 'Marks', $v('marks', '1'), $errors, ['type' => 'number', 'attrs' => ' step="0.5" min="0.5" max="100"' . $ro]) ?>
            </div>
        </section>
        <?php if ($area === 'console'):
            $cur = $v('exam_body');
            $bodies = ['' => 'No · bank only', 'WAEC' => 'WAEC', 'NECO' => 'NECO', 'JAMB' => 'JAMB'];
            if ($cur !== '' && !isset($bodies[$cur])) {
                $bodies[$cur] = B::BODIES[$cur] ?? $cur;
            } ?>
            <section class="card card-body space-y-3">
                <p class="label flex items-center gap-2"><?= icon('globe', 'h-4 w-4 text-brand') ?>Public practice</p>
                <p class="text-xs text-muted">Pick a board and year and this question goes live on the public WAEC · NECO · JAMB practice page as soon as it is published.</p>
                <div class="grid grid-cols-2 gap-3">
                    <?= field('exam_body', 'Board', $cur, $errors, ['type' => 'select', 'options' => $bodies, 'attrs' => $ro]) ?>
                    <?= field('year', 'Year', $v('year'), $errors, ['type' => 'number', 'placeholder' => (string) date('Y'), 'attrs' => ' min="1990" max="2100"' . $ro]) ?>
                </div>
            </section>
        <?php endif; ?>
        <details class="card card-body">
            <summary class="cursor-pointer text-sm font-semibold text-ink">More details <span class="font-normal text-muted">· optional</span></summary>
            <div class="mt-4 grid grid-cols-2 gap-3">
                <?= field('level', 'Level', $v('level', 'any'), $errors, ['type' => 'select', 'options' => B::LEVELS, 'attrs' => $ro]) ?>
                <?= field('source', 'Source', $v('source', 'teacher'), $errors, ['type' => 'select', 'options' => B::SOURCES, 'attrs' => $ro]) ?>
                <?php if ($area !== 'console'): ?>
                    <?= field('exam_body', 'Exam style', $v('exam_body'), $errors, ['type' => 'select', 'options' => B::BODIES, 'attrs' => $ro]) ?>
                    <?= field('year', 'Year', $v('year'), $errors, ['type' => 'number', 'hint' => 'past papers', 'attrs' => ' min="1970"' . $ro]) ?>
                <?php endif; ?>
            </div>
        </details>
        <?php if (isset($errors['body']) && str_contains((string) $errors['body'], 'already exists')): ?>
            <label class="flex items-center gap-2 text-sm text-ink"><input type="checkbox" class="checkbox" name="allow_duplicate" value="1">Save anyway (intentional duplicate)</label>
        <?php endif; ?>
        <?php if ($canEdit): ?>
            <div class="fixed inset-x-0 bottom-0 z-30 space-y-2 border-t border-line bg-card/95 p-3 shadow-lift backdrop-blur lg:static lg:z-auto lg:border-0 lg:bg-transparent lg:p-0 lg:shadow-none lg:backdrop-blur-none">
                <?php if ($isEdit): ?>
                    <button class="btn btn-primary btn-lg w-full"><?= icon('check') ?><span data-label>Save changes</span></button>
                <?php else: ?>
                    <div class="flex gap-2 lg:flex-col">
                        <button name="intent" value="submit" class="btn btn-primary btn-lg flex-1 lg:w-full"><?= icon('check') ?><span data-label><?= !empty($canPublish) ? 'Save and publish' : 'Save and send for review' ?></span></button>
                        <button name="intent" value="draft" class="btn btn-secondary lg:w-full">Draft</button>
                    </div>
                    <label class="flex items-center justify-center gap-2 text-xs text-muted"><input type="checkbox" class="checkbox" name="after" value="another" checked>Start another question after saving</label>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <p class="rounded-2xl bg-soft p-4 text-sm text-muted">Published questions can only be changed by a reviewer, so results stay fair.</p>
        <?php endif; ?>
    </aside>
</form>
<script defer src="<?= e(asset('js/question-form.js')) ?>"></script>

<?php if ($isEdit): ?>
    <section class="card mt-6 card-body">
        <p class="eyebrow">Workflow</p>
        <div class="mt-4 flex flex-wrap items-start gap-2">
            <?php
            $actions = [];
            if ($question['status'] === 'draft' && $canEdit) { $actions[] = ['submit', $canReview ? 'Send to review queue' : (!empty($canPublish) ? 'Publish' : 'Send for review'), !empty($canPublish) && !$canReview ? 'btn-primary' : 'btn-secondary']; }
            if ($canReview && in_array($question['status'], ['draft', 'review'], true)) { $actions[] = ['approve', 'Approve & publish', 'btn-primary']; }
            if ($canReview && $question['status'] !== 'archived') { $actions[] = ['archive', 'Archive', 'btn-ghost']; }
            if ($canReview && $question['status'] === 'archived') { $actions[] = ['restore', 'Restore as draft', 'btn-secondary']; }
            foreach ($actions as [$action, $label, $class]): ?>
                <form method="post" action="<?= e(url($base . '/' . $question['id'] . '/status')) ?>"><input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="<?= $action ?>"><button class="btn <?= $class ?>"><?= e($label) ?></button></form>
            <?php endforeach; ?>
            <?php if ($canReview && in_array($question['status'], ['review', 'published'], true)): ?>
                <form method="post" action="<?= e(url($base . '/' . $question['id'] . '/status')) ?>" class="flex flex-1 gap-2 sm:min-w-[22rem]"><input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="reject">
                    <input class="input flex-1 py-2" name="note" maxlength="255" placeholder="What should the author fix?" required aria-label="Note to the author"><button class="btn btn-danger-soft">Send back</button></form>
            <?php endif; ?>
            <?php if ($question['status'] !== 'published' && $canEdit): ?>
                <form method="post" action="<?= e(url($base . '/' . $question['id'] . '/delete')) ?>" class="ml-auto" data-confirm="This question will be removed permanently." data-confirm-title="Delete question #<?= (int) $question['id'] ?>?" data-confirm-ok="Delete"><input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><button class="btn btn-ghost text-red-600"><?= icon('trash') ?>Delete</button></form>
            <?php endif; ?>
        </div>
        <p class="mt-4 text-xs text-muted">Written by <?= e($question['author_name'] ?? '—') ?> · updated <?= e(time_ago((string) $question['updated_at'])) ?><?= $question['reviewer_name'] ? ' · reviewed by ' . e($question['reviewer_name']) : '' ?></p>
    </section>
<?php endif; ?>
