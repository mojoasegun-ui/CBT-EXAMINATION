<?php
declare(strict_types=1);
/**
 * Answer-key paper test, all on one page: details, the answer key for each paper version (tap A–D or type them), results.
 * The "type quickly" box is the real field (works without JavaScript); the tap grid keeps it in sync.
 *
 * @var array|null $exam @var array<string,mixed> $values @var int $scanned @var list<array> $classOptions @var list<string> $subjectNames
 * @var array<string,string> $types @var array<string,string> $release @var int $max @var array $errors @var array $old
 */
$val = static fn (string $k) => $old[$k] ?? $values[$k];
$count = max(1, min($max, (int) $val('question_count')));
$versions = max(1, min(4, (int) $val('versions')));
$keys = is_array($old['key'] ?? null) ? $old['key'] : $values['keys'];
$chosen = array_map('intval', (array) $val('classes'));
$locked = $scanned > 0;
$action = $exam === null ? url('/school/exams/quick-paper') : url('/school/exams/' . $exam['id'] . '/answer-key');
$letters = ['A', 'B', 'C', 'D'];
?>
<a href="<?= e(url($exam === null ? '/school/exams' : '/school/exams/' . $exam['id'] . '/paper')) ?>" class="inline-flex items-center gap-1.5 text-sm font-medium text-muted hover:text-ink"><?= icon('arrow-left', 'h-4 w-4') ?><?= $exam === null ? 'Exams' : 'Back to the test' ?></a>
<h1 class="mt-3 font-display text-[26px] font-semibold text-ink sm:text-[30px]"><?= $exam === null ? 'Quick paper test' : 'Answer key' ?></h1>
<p class="mt-1 max-w-2xl text-sm text-muted">Give the class <b class="text-ink">your own printed question paper</b> (e.g. past questions). Type only the correct answers here; students shade the answer sheet and you scan it with a phone to mark it.</p>

<?php if ($locked): ?>
    <p class="mt-4 flex items-start gap-2 rounded-2xl bg-amber-50 p-4 text-sm text-amber-900 dark:bg-amber-950/30 dark:text-amber-200"><?= icon('info', 'mt-0.5 h-4 w-4 shrink-0') ?>
        <span><b><?= $scanned ?> sheet<?= $scanned === 1 ? ' has' : 's have' ?> been scanned.</b> You can still correct answers: every scanned sheet is re-marked automatically. The subject and number of questions are now fixed.</span></p>
<?php endif; ?>

<form method="post" action="<?= e($action) ?>" class="mt-5 space-y-5 pb-28" data-answer-key data-submit-once novalidate>
    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

    <!-- 1 · The test -->
    <section class="card card-body space-y-5">
        <h2 class="ew-title"><span>1</span>The test</h2>
        <?= field('title', 'Test name', (string) $val('title'), $errors, ['required' => true, 'placeholder' => 'e.g. JSS 2 Mathematics Past Questions', 'hint' => 'students see this on their result']) ?>
        <div class="grid gap-4 sm:grid-cols-2">
            <label class="block"><span class="label">Subject</span>
                <select class="select" name="subject" <?= $locked ? 'disabled' : '' ?> required>
                    <option value="">Choose a subject</option>
                    <?php foreach ($subjectNames as $name): ?><option value="<?= e($name) ?>" <?= (string) $val('subject') === $name ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?>
                </select>
                <?php if ($locked): ?><input type="hidden" name="subject" value="<?= e((string) $val('subject')) ?>"><?php endif; ?>
                <?= field_error($errors, 'subject') ?></label>
            <label class="block"><span class="label">Date of the test</span><input class="input" type="date" name="date" value="<?= e((string) $val('date')) ?>" required><?= field_error($errors, 'date') ?></label>
        </div>
        <fieldset>
            <legend class="label">Kind of test</legend>
            <div class="ew-chips">
                <?php foreach ($types as $k => $label): if ($k === 'practice') { continue; } ?>
                    <label class="ew-chip"><input type="radio" name="type" value="<?= e($k) ?>" <?= (string) $val('type') === $k ? 'checked' : '' ?>><span><?= e($label) ?></span></label>
                <?php endforeach; ?>
            </div>
        </fieldset>
        <?php if (!empty($assessmentColumns)): $tag = (string) $val('component'); ?>
            <fieldset>
                <legend class="label">Which assessment is this? <span class="label-hint">· its score goes into this report card column</span></legend>
                <div class="ew-chips">
                    <label class="ew-chip"><input type="radio" name="component" value="" <?= $tag === '' ? 'checked' : '' ?>><span>Decide from the kind of test</span></label>
                    <?php foreach ($assessmentColumns as $col): ?>
                        <label class="ew-chip"><input type="radio" name="component" value="<?= e($col['key']) ?>" <?= $tag === $col['key'] ? 'checked' : '' ?>><span><?= e($col['label']) ?> · <?= (int) $col['max'] ?></span></label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
        <?php endif; ?>
        <fieldset>
            <legend class="label">Which classes?</legend>
            <?= field_error($errors, 'classes') ?>
            <?php if ($classOptions === []): ?>
                <p class="rounded-2xl bg-amber-50 p-4 text-sm text-amber-900 dark:bg-amber-950/30 dark:text-amber-200">You have no classes yet. An admin must create classes (and assign you as a subject teacher) first.</p>
            <?php else: ?>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4">
                    <?php foreach ($classOptions as $c): ?>
                        <label class="ew-class"><input type="checkbox" class="checkbox" name="classes[]" value="<?= (int) $c['id'] ?>" <?= in_array((int) $c['id'], $chosen, true) ? 'checked' : '' ?>>
                            <span class="min-w-0"><span class="block truncate font-semibold text-ink"><?= e($c['name']) ?></span><span class="block text-xs text-muted"><?= (int) ($c['student_count'] ?? 0) ?> students</span></span></label>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </fieldset>
    </section>

    <!-- 2 · Answer key -->
    <section class="card card-body space-y-5">
        <h2 class="ew-title"><span>2</span>The correct answers</h2>
        <div class="grid gap-5 sm:grid-cols-2">
            <div><span class="label">How many questions?</span>
                <div class="ew-stepper"><button type="button" data-ak-dec aria-label="Fewer" <?= $locked ? 'disabled' : '' ?>>−</button><input class="input" type="number" min="1" max="<?= $max ?>" inputmode="numeric" name="question_count" value="<?= $count ?>" data-ak-count aria-label="Number of questions" <?= $locked ? 'readonly' : '' ?>><button type="button" data-ak-inc aria-label="More" <?= $locked ? 'disabled' : '' ?>>+</button></div>
                <?= field_error($errors, 'question_count') ?></div>
            <fieldset><legend class="label">How many versions of your paper?</legend>
                <div class="ew-chips">
                    <?php foreach ([1 => 'One paper', 2 => 'A and B', 3 => 'A, B, C', 4 => 'A to D'] as $n => $label): ?>
                        <label class="ew-chip"><input type="radio" name="versions" value="<?= $n ?>" <?= $versions === $n ? 'checked' : '' ?> data-ak-versions><span><?= e($label) ?></span></label>
                    <?php endforeach; ?>
                </div>
                <p class="mt-1 text-xs text-muted">Printed different versions so neighbours can’t copy? Give each its own key.</p></fieldset>
        </div>

        <?php foreach (array_slice($letters, 0, 4) as $i => $v): $key = strtoupper((string) ($keys[$v] ?? '')); ?>
            <div class="ak-version <?= $i >= $versions ? 'hidden' : '' ?>" data-ak-version="<?= $v ?>">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="font-display text-lg font-semibold text-ink">Paper <?= $v ?></p>
                    <span class="ak-progress" data-ak-progress></span>
                </div>
                <label class="mt-2 block"><span class="label">Type the answers quickly <span class="label-hint">· e.g. BDACA… (numbers and spaces are ignored)</span></span>
                    <input class="input ak-quick" type="text" name="key[<?= $v ?>]" value="<?= e($key) ?>" autocomplete="off" autocapitalize="characters" spellcheck="false" inputmode="text" data-ak-quick
                           placeholder="ABCDABCD…" aria-describedby="ak-help-<?= $v ?>"></label>
                <?= field_error($errors, 'key_' . $v) ?>
                <p id="ak-help-<?= $v ?>" class="mt-1 text-xs text-muted">Or tap the letters below.</p>
                <ol class="ak-grid" data-ak-grid aria-label="Answers for Paper <?= $v ?>"></ol>
            </div>
        <?php endforeach; ?>
    </section>

    <!-- 3 · Results -->
    <section class="card card-body space-y-5">
        <h2 class="ew-title"><span>3</span>Marks and results</h2>
        <fieldset><legend class="label">When do students see their score?</legend>
            <div class="grid gap-2">
                <?php foreach ($release as $k => $label): ?>
                    <label class="ew-toggle"><input type="radio" class="radio" name="result_release" value="<?= e($k) ?>" <?= (string) $val('result_release') === $k ? 'checked' : '' ?>><span><b><?= e($label) ?></b></span></label>
                <?php endforeach; ?>
            </div></fieldset>
        <div class="grid gap-4 sm:grid-cols-2">
            <?= field('theory_max', 'Theory (written) marks', (string) $val('theory_max'), $errors, ['type' => 'number', 'hint' => '0 = objective only · you type theory scores after marking', 'attrs' => ' min="0" max="100" inputmode="numeric"']) ?>
            <?= field('pass_mark', 'Pass mark (%)', (string) $val('pass_mark'), [], ['type' => 'number', 'attrs' => ' min="0" max="100" inputmode="numeric"']) ?>
        </div>
    </section>

    <div class="ak-save">
        <p class="ak-save__note" data-ak-summary></p>
        <button class="btn btn-primary btn-lg"><?= icon('check') ?><span data-label><?= $exam === null ? 'Save and print answer sheets' : 'Save answer key' ?></span></button>
    </div>
</form>
<script defer src="<?= e(asset('js/answer-key.js')) ?>"></script>
