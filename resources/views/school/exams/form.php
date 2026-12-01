<?php
declare(strict_types=1);
/**
 * Create / edit exam as a 4-step wizard: 1 What & who · 2 Questions · 3 When · 4 Check & publish.
 * Field names are unchanged, so ExamController::persist() validates exactly as before. Without JavaScript all steps show at once.
 *
 * @var array<string,mixed> $exam @var list<array> $classOptions @var list<string> $subjectNames @var array<string,int> $bankHealth
 * @var array<string,array<string,int>> $topicCounts @var bool $platformBank @var array $errors @var array $old
 */
use ExamCore\Models\SchoolExam;

$v = static fn (string $k, string $d = '') => $old[$k] ?? ($exam[$k] ?? $d);
$on = static fn (string $k): string => (!empty($old) ? isset($old[$k]) : !empty($exam['settings'][$k])) ? 'checked' : '';
$sv = static fn (string $k) => $old[$k] ?? $exam['settings'][$k];
$papers = array_values($old['papers'] ?? $exam['papers']);
while (count($papers) < 4) {
    $papers[] = ['subject' => '', 'mode' => 'random', 'question_count' => 20, 'topics' => [], 'difficulty' => ''];
}
$chosenClasses = array_map('intval', (array) ($old['classes'] ?? $exam['class_ids']));
$action = $exam['id'] ? url('/school/exams/' . $exam['id']) : url('/school/exams');

// Friendly timing (date, start time, late-start allowance) derived from the stored window.
$startsAt = (string) $v('starts_at');
$endsAt = (string) $v('ends_at');
$duration = (int) $v('duration_minutes', '40');
$startTs = strtotime($startsAt) ?: strtotime('tomorrow 09:00');
$endTs = strtotime($endsAt) ?: $startTs + 7200;
$late = max(0, (int) round(($endTs - $startTs) / 60) - $duration);
$lateOptions = [0 => 'Exactly on time (no late start)', 10 => 'Up to 10 minutes late', 15 => 'Up to 15 minutes late', 30 => 'Up to 30 minutes late', 60 => 'Up to 1 hour late', 120 => 'Up to 2 hours late', 480 => 'Any time that day (8 hours)'];
if (!isset($lateOptions[$late])) {
    $lateOptions[$late] = 'Up to ' . $late . ' minutes late';
    ksort($lateOptions);
}
$delivery = (string) $sv('delivery');
$stepOf = static function (array $errors): int {
    foreach ([1 => ['title', 'classes', 'type'], 2 => ['papers'], 3 => ['starts_at', 'ends_at', 'duration_minutes']] as $step => $keys) {
        if (array_intersect_key($errors, array_flip($keys)) !== []) {
            return $step;
        }
    }
    return $errors !== [] ? 4 : 1;
};
$steps = [1 => 'What & who', 2 => 'Questions', 3 => 'When', 4 => 'Check & publish'];
?>
<a href="<?= e(url($exam['id'] ? '/school/exams/' . $exam['id'] : '/school/exams')) ?>" class="inline-flex items-center gap-1.5 text-sm font-medium text-muted hover:text-ink"><?= icon('arrow-left', 'h-4 w-4') ?><?= $exam['id'] ? 'Back to exam' : 'Exams' ?></a>
<h1 class="mt-3 font-display text-[26px] font-semibold text-ink sm:text-[30px]"><?= $exam['id'] ? 'Edit exam' : 'Create an exam' ?></h1>
<p class="mt-1 text-sm text-muted">Four short steps. Nothing is shown to students until you publish.</p>

<ol class="ew-steps mt-5" data-ew-steps aria-label="Steps">
    <?php foreach ($steps as $n => $label): ?>
        <li><button type="button" class="ew-step" data-ew-goto="<?= $n ?>"><span class="ew-step__num"><?= $n ?></span><span class="ew-step__label"><?= e($label) ?></span></button></li>
    <?php endforeach; ?>
</ol>

<form method="post" action="<?= e($action) ?>" class="mt-5 pb-28" data-exam-wizard data-start-step="<?= $stepOf($errors) ?>" data-submit-once novalidate
      data-topics="<?= e(json_encode($topicCounts, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '{}') ?>"
      data-bank="<?= e(json_encode($bankHealth, JSON_UNESCAPED_UNICODE) ?: '{}') ?>"
      data-waiting="<?= e(json_encode($bankWaiting ?? [], JSON_UNESCAPED_UNICODE) ?: '{}') ?>"
      data-bank-url="<?= e(url('/school/bank/create')) ?>" data-platform-url="<?= $platformBank ? e(url('/school/bank/platform')) : '' ?>">
    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

    <!-- STEP 1 · What & who -->
    <section class="ew-panel card card-body space-y-6" data-ew-step="1" aria-labelledby="ew-h1">
        <h2 id="ew-h1" class="ew-title"><span>1</span>What is the exam, and who is writing it?</h2>
        <?= field('title', 'Exam name', (string) $v('title'), $errors, ['required' => true, 'placeholder' => 'e.g. SS 2 First Term Mathematics Test', 'hint' => 'students see this name']) ?>

        <fieldset>
            <legend class="label">Kind of exam</legend>
            <div class="ew-chips">
                <?php foreach (SchoolExam::TYPES as $key => $label): ?>
                    <label class="ew-chip"><input type="radio" name="type" value="<?= e($key) ?>" <?= (string) $v('type', 'test') === $key ? 'checked' : '' ?>><span><?= e($label) ?></span></label>
                <?php endforeach; ?>
            </div>
        </fieldset>

        <?php if (!empty($assessmentColumns)): $tag = (string) ($old['component'] ?? $exam['settings']['component'] ?? ''); ?>
            <fieldset>
                <legend class="label">Which assessment is this? <span class="label-hint">· its score goes into this column of the report card</span></legend>
                <div class="ew-chips">
                    <label class="ew-chip"><input type="radio" name="component" value="" <?= $tag === '' ? 'checked' : '' ?>><span>Decide from the kind of exam</span></label>
                    <?php foreach ($assessmentColumns as $col): ?>
                        <label class="ew-chip"><input type="radio" name="component" value="<?= e($col['key']) ?>" <?= $tag === $col['key'] ? 'checked' : '' ?>><span><?= e($col['label']) ?> · <?= (int) $col['max'] ?> marks</span></label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
        <?php endif; ?>

        <fieldset>
            <legend class="label flex w-full items-center justify-between gap-3">Which classes? <button type="button" class="text-sm font-semibold text-brand" data-ew-all-classes>Select all</button></legend>
            <?= field_error($errors, 'classes') ?>
            <?php if ($classOptions === []): ?>
                <p class="rounded-2xl bg-amber-50 p-4 text-sm text-amber-900 dark:bg-amber-950/30 dark:text-amber-200">You have no classes yet. An admin must create classes (and assign you as a subject teacher) before you can set an exam.</p>
            <?php else: ?>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4">
                    <?php foreach ($classOptions as $c): ?>
                        <label class="ew-class"><input type="checkbox" class="checkbox" name="classes[]" value="<?= (int) $c['id'] ?>" data-ew-class data-count="<?= (int) ($c['student_count'] ?? 0) ?>" <?= in_array((int) $c['id'], $chosenClasses, true) ? 'checked' : '' ?>>
                            <span class="min-w-0"><span class="block truncate font-semibold text-ink"><?= e($c['name']) ?></span><span class="block text-xs text-muted"><?= (int) ($c['student_count'] ?? 0) ?> students</span></span></label>
                    <?php endforeach; ?>
                </div>
                <p class="mt-2 text-xs text-muted" data-ew-class-total></p>
            <?php endif; ?>
        </fieldset>

        <?php if (!empty($departmentOptions)): $chosenDepts = array_map('intval', (array) ($old['departments'] ?? ($exam['settings']['departments'] ?? []))); ?>
            <fieldset data-ew-depts>
                <legend class="label">Which students? <span class="label-hint">· e.g. only the Science students of SS 3</span></legend>
                <div class="ew-chips">
                    <label class="ew-chip"><input type="checkbox" data-ew-dept-all <?= $chosenDepts === [] ? 'checked' : '' ?>><span>Everyone in the chosen classes</span></label>
                    <?php foreach ($departmentOptions as $d): ?>
                        <label class="ew-chip"><input type="checkbox" name="departments[]" value="<?= (int) $d['id'] ?>" data-ew-dept <?= in_array((int) $d['id'], $chosenDepts, true) ? 'checked' : '' ?>><span><?= e($d['name']) ?> only<?= isset($d['student_count']) ? ' · ' . (int) $d['student_count'] : '' ?></span></label>
                    <?php endforeach; ?>
                </div>
                <p class="mt-1 text-xs text-muted">Pick a department to set a different paper for Science, Commercial or Art students on the same day. A student without a department follows their class’s department.</p>
            </fieldset>
        <?php endif; ?>

        <fieldset>
            <legend class="label">How will students write it?</legend>
            <div class="grid gap-3 sm:grid-cols-2">
                <label class="ew-card"><input type="radio" name="delivery" value="cbt" <?= $delivery !== 'paper' ? 'checked' : '' ?> data-ew-delivery>
                    <span class="ew-card__icon"><?= icon('server') ?></span><span><b>On a computer or phone</b><small>Computer-based test (CBT). Marked automatically.</small></span></label>
                <label class="ew-card"><input type="radio" name="delivery" value="paper" <?= $delivery === 'paper' ? 'checked' : '' ?> data-ew-delivery>
                    <span class="ew-card__icon"><?= icon('file-text') ?></span><span><b>On paper</b><small>Print the paper and shading sheets; scan the sheets with a phone to mark them.</small></span></label>
            </div>
        </fieldset>
    </section>

    <!-- STEP 2 · Questions -->
    <section class="ew-panel space-y-4" data-ew-step="2" aria-labelledby="ew-h2">
        <div class="card card-body">
            <h2 id="ew-h2" class="ew-title"><span>2</span>Which questions?</h2>
            <p class="mt-2 text-sm text-muted">Questions come from your school’s <a class="font-semibold text-brand underline" href="<?= e(url('/school/bank')) ?>" target="_blank" rel="noopener">question bank</a>. Only <b class="text-ink">published</b> questions can be used.</p>
            <?= field_error($errors, 'papers') ?>
            <?php if ($subjectNames === []): ?><p class="mt-3 rounded-2xl bg-amber-50 p-4 text-sm text-amber-900 dark:bg-amber-950/30 dark:text-amber-200">No subjects are set up yet. An admin adds them under Academic → Subjects.</p><?php endif; ?>
        </div>
        <?php foreach ($papers as $i => $paper):
            $topicsValue = is_array($paper['topics'] ?? null) ? implode(', ', $paper['topics']) : (string) ($paper['topics'] ?? '');
            $used = ($paper['subject'] ?? '') !== '';
            $mode = ($paper['mode'] ?? '') === 'fixed' ? 'fixed' : 'random'; ?>
            <div class="card card-body space-y-5 <?= $i > 0 && !$used ? 'hidden' : '' ?>" data-ew-paper="<?= $i ?>">
                <div class="flex items-center justify-between gap-3">
                    <p class="font-display text-lg font-semibold text-ink"><?= $i === 0 ? 'Subject' : 'Subject ' . ($i + 1) ?></p>
                    <?php if ($i > 0): ?><button type="button" class="btn btn-ghost btn-sm text-red-600" data-ew-remove-paper><?= icon('trash', 'h-4 w-4') ?>Remove</button><?php endif; ?>
                </div>
                <label class="block"><span class="label">Subject</span>
                    <select class="select" name="papers[<?= $i ?>][subject]" data-ew-subject>
                        <option value=""><?= $i === 0 ? 'Choose a subject' : 'None' ?></option>
                        <?php foreach ($subjectNames as $name): $key = \ExamCore\Controllers\School\ExamController::subjectKey($name); $n = (int) ($bankHealth[$key] ?? 0); $w = (int) (($bankWaiting ?? [])[$key] ?? 0); ?><option value="<?= e($name) ?>" <?= ($paper['subject'] ?? '') === $name ? 'selected' : '' ?>><?= e($name) ?> · <?= $n ?> ready<?= $w > 0 ? ' · ' . $w . ' waiting for review' : '' ?></option><?php endforeach; ?>
                    </select></label>

                <fieldset>
                    <legend class="label">How should the questions be chosen?</legend>
                    <div class="grid gap-2 sm:grid-cols-2">
                        <label class="ew-card ew-card--sm"><input type="radio" name="papers[<?= $i ?>][mode]" value="random" <?= $mode === 'random' ? 'checked' : '' ?> data-ew-mode>
                            <span><b>Pick for me (random)</b><small>Every student gets a different mix from the bank, so copying is hard.</small></span></label>
                        <label class="ew-card ew-card--sm"><input type="radio" name="papers[<?= $i ?>][mode]" value="fixed" <?= $mode === 'fixed' ? 'checked' : '' ?> data-ew-mode>
                            <span><b>I’ll choose them myself</b><small>Everyone gets the same questions. You tick them right after saving.</small></span></label>
                    </div>
                </fieldset>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div><span class="label">How many questions?</span>
                        <div class="ew-stepper"><button type="button" data-ew-dec aria-label="Fewer">−</button><input class="input" type="number" min="1" max="200" inputmode="numeric" name="papers[<?= $i ?>][question_count]" value="<?= (int) ($paper['question_count'] ?? 20) ?>" data-ew-count aria-label="Number of questions"><button type="button" data-ew-inc aria-label="More">+</button></div></div>
                    <fieldset><legend class="label">Difficulty</legend>
                        <div class="ew-chips">
                            <?php foreach (['' => 'Mixed'] + \ExamCore\Models\BankQuestion::DIFFICULTIES as $k => $l): ?>
                                <label class="ew-chip"><input type="radio" name="papers[<?= $i ?>][difficulty]" value="<?= e($k) ?>" <?= (string) ($paper['difficulty'] ?? '') === (string) $k ? 'checked' : '' ?> data-ew-diff><span><?= e($l) ?></span></label>
                            <?php endforeach; ?>
                        </div></fieldset>
                </div>

                <div data-ew-topics-wrap>
                    <span class="label">Only some topics? <span class="label-hint">· optional, leave empty for all topics</span></span>
                    <div class="ew-chips" data-ew-topics></div>
                    <input type="hidden" name="papers[<?= $i ?>][topics]" value="<?= e($topicsValue) ?>" data-ew-topics-value>
                </div>
                <div class="ew-bank" data-ew-bank role="status"></div>
            </div>
        <?php endforeach; ?>
        <button type="button" class="btn btn-secondary w-full sm:w-auto" data-ew-add-paper><?= icon('plus') ?>Add another subject<span class="hidden font-normal text-muted sm:inline">(e.g. JAMB-style mock, up to 4)</span></button>
    </section>

    <!-- STEP 3 · When -->
    <section class="ew-panel card card-body space-y-6" data-ew-step="3" aria-labelledby="ew-h3">
        <h2 id="ew-h3" class="ew-title"><span>3</span>When is the exam?</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            <label><span class="label">Date</span><input class="input" type="date" value="<?= e(date('Y-m-d', $startTs)) ?>" data-ew-date></label>
            <label><span class="label">Start time</span><input class="input" type="time" value="<?= e(date('H:i', $startTs)) ?>" data-ew-time></label>
        </div>
        <div>
            <span class="label">How long do students have?</span>
            <div class="flex flex-wrap items-center gap-2">
                <?php foreach ([20, 30, 40, 60, 90, 120] as $m): ?><button type="button" class="ew-pill" data-ew-minutes="<?= $m ?>"><?= $m < 60 || $m % 60 ? $m . ' min' : ($m / 60) . ' hour' . ($m > 60 ? 's' : '') ?></button><?php endforeach; ?>
                <label class="flex items-center gap-2 text-sm text-muted"><input class="input w-24" type="number" min="5" max="360" inputmode="numeric" name="duration_minutes" value="<?= $duration ?>" data-ew-duration aria-label="Minutes">minutes</label>
            </div>
            <?= field_error($errors, 'duration_minutes') ?>
        </div>
        <label class="block"><span class="label">Can students start late?</span>
            <select class="select" data-ew-late>
                <?php foreach ($lateOptions as $m => $label): ?><option value="<?= (int) $m ?>" <?= $m === $late ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
            </select></label>
        <p class="ew-summary" data-ew-when role="status"></p>
        <?= field_error($errors, 'ends_at') . field_error($errors, 'starts_at') ?>
        <details class="text-sm">
            <summary class="cursor-pointer font-semibold text-brand">Set the exact opening and closing time instead</summary>
            <div class="mt-3 grid gap-4 sm:grid-cols-2">
                <?= field('starts_at', 'Opens', $startsAt, [], ['type' => 'datetime-local', 'hint' => 'first moment a student can start', 'attrs' => ' data-ew-starts']) ?>
                <?= field('ends_at', 'Closes', $endsAt, [], ['type' => 'datetime-local', 'hint' => 'everyone must have finished', 'attrs' => ' data-ew-ends']) ?>
            </div>
        </details>
        <?= field('instructions', 'Instructions for students', (string) $v('instructions'), $errors, ['type' => 'textarea', 'hint' => 'shown before they start']) ?>
    </section>

    <!-- STEP 4 · Check & publish -->
    <section class="ew-panel space-y-4" data-ew-step="4" aria-labelledby="ew-h4">
        <div class="card card-body">
            <h2 id="ew-h4" class="ew-title"><span>4</span>Check and publish</h2>
            <dl class="ew-review mt-4" data-ew-review></dl>
        </div>

        <div class="card overflow-hidden">
            <p class="px-5 pt-5 font-semibold text-ink">More settings <span class="font-normal text-muted">· optional, the defaults suit most exams</span></p>
            <details class="ew-more">
                <summary><?= icon('sliders', 'h-4 w-4') ?>During the exam<span data-ew-sum="during"></span></summary>
                <div class="space-y-3">
                    <?php foreach (['shuffle_questions' => ['Shuffle the question order', 'Neighbours see different questions first.'], 'shuffle_options' => ['Shuffle options A–D', 'The right answer is not always the same letter.'], 'allow_back' => ['Allow going back', 'Students can return to earlier questions.'], 'calculator' => ['Show an on-screen calculator', 'Useful for Maths, Physics, Accounts.']] as $key => [$label, $help]): ?>
                        <label class="ew-toggle"><input type="checkbox" class="checkbox" name="<?= $key ?>" value="1" <?= $on($key) ?>><span><b><?= e($label) ?></b><small><?= e($help) ?></small></span></label>
                    <?php endforeach; ?>
                </div>
            </details>
            <details class="ew-more">
                <summary><?= icon('chart', 'h-4 w-4') ?>Results<span data-ew-sum="results"></span></summary>
                <div class="space-y-4">
                    <fieldset><legend class="label">When do students see their score?</legend>
                        <div class="grid gap-2">
                            <?php foreach (['instant' => 'Right after they submit', 'after_window' => 'When the exam closes for everyone (recommended)', 'manual' => 'Only when I release them'] as $k => $l): ?>
                                <label class="ew-toggle"><input type="radio" class="radio" name="result_release" value="<?= $k ?>" <?= (string) $sv('result_release') === $k ? 'checked' : '' ?>><span><b><?= e($l) ?></b></span></label>
                            <?php endforeach; ?>
                        </div></fieldset>
                    <label class="ew-toggle"><input type="checkbox" class="checkbox" name="show_review" value="1" <?= $on('show_review') ?>><span><b>Let students review their answers</b><small>They see which ones were right, with explanations, after results are out.</small></span></label>
                    <?= field('pass_mark', 'Pass mark (%)', (string) $sv('pass_mark'), [], ['type' => 'number', 'attrs' => ' min="0" max="100" inputmode="numeric"', 'class' => 'max-w-[12rem]']) ?>
                </div>
            </details>
            <details class="ew-more">
                <summary><?= icon('shield', 'h-4 w-4') ?>Exam security<span data-ew-sum="security"></span></summary>
                <div class="space-y-4">
                    <?= field('access_code', 'Access code', (string) $sv('access_code'), [], ['hint' => 'optional · students type it to start; give it out in the hall', 'placeholder' => 'e.g. MATHS7', 'class' => 'max-w-sm']) ?>
                    <?= field('proctoring', 'Camera check', (string) $sv('proctoring'), [], ['type' => 'select', 'options' => SchoolExam::PROCTORING, 'attrs' => ' data-ew-proctor']) ?>
                    <div class="grid grid-cols-2 gap-3" data-ew-proctor-extra>
                        <?= field('snapshot_minutes', 'Photo every (minutes)', (string) $sv('snapshot_minutes'), [], ['type' => 'number', 'attrs' => ' min="1" max="30"']) ?>
                        <?= field('invigilator_pin', 'Invigilator PIN', (string) $sv('invigilator_pin'), [], ['hint' => '4–8 digits', 'attrs' => ' inputmode="numeric" autocomplete="off" maxlength="8"']) ?>
                    </div>
                    <?= field('max_warnings', 'Submit automatically after this many warnings', (string) $sv('max_warnings'), [], ['type' => 'number', 'hint' => 'leaving the exam page counts as a warning · 0 = never', 'attrs' => ' min="0" max="50"', 'class' => 'max-w-sm']) ?>
                    <?php foreach (['single_device' => ['One device only', 'Blocks signing in on a second phone during the exam.'], 'require_fullscreen' => ['Require full screen', 'On computers, the exam fills the screen.'], 'ask_seat' => ['Ask for a seat or computer number', 'Helps invigilators find a student quickly.']] as $key => [$label, $help]): ?>
                        <label class="ew-toggle"><input type="checkbox" class="checkbox" name="<?= $key ?>" value="1" <?= $on($key) ?>><span><b><?= e($label) ?></b><small><?= e($help) ?></small></span></label>
                    <?php endforeach; ?>
                </div>
            </details>
            <details class="ew-more" data-ew-paper-only <?= isset($errors['theory_max']) ? 'open' : '' ?>>
                <summary><?= icon('file-text', 'h-4 w-4') ?>Paper exam options<span data-ew-sum="paper"></span></summary>
                <div class="space-y-4">
                    <?= field('versions', 'Paper versions', (string) $sv('versions'), [], ['type' => 'select', 'options' => ['1' => 'One version (A)', '2' => 'Two versions (A and B)', '3' => 'Three versions (A, B, C)', '4' => 'Four versions (A–D)'], 'hint' => 'same questions, different order, so neighbours cannot copy']) ?>
                    <?= field('theory_max', 'Theory (written) marks', (string) $sv('theory_max'), $errors, ['type' => 'number', 'hint' => '0 = objective questions only', 'attrs' => ' min="0" max="100"', 'class' => 'max-w-sm']) ?>
                    <?= field('theory', 'Theory questions', (string) $sv('theory'), [], ['type' => 'textarea', 'hint' => 'one question per paragraph, with a blank line between questions', 'attrs' => ' rows="4"']) ?>
                </div>
            </details>
        </div>
        <?php if (!empty($needsApproval)): ?><p class="flex items-start gap-2 rounded-2xl bg-amber-50 p-4 text-sm text-amber-900 dark:bg-amber-950/30 dark:text-amber-200"><?= icon('info', 'h-4 w-4 mt-0.5 shrink-0') ?><span>Your school asks an administrator to approve exams. <b>Send for approval</b> notifies them; students see the exam once it is approved.</span></p><?php endif; ?>
        <p class="flex items-start gap-2 rounded-2xl bg-soft p-4 text-sm text-muted"><?= icon('info', 'h-4 w-4 mt-0.5 shrink-0') ?><span><b class="text-ink">Publish now</b> makes the exam visible to the chosen classes (they get a notification). <b class="text-ink">Save as draft</b> keeps it hidden so you can finish later. You can unpublish any time before it starts.</span></p>
    </section>

    <!-- Sticky step navigation -->
    <div class="ew-nav" data-ew-nav>
        <button type="button" class="btn btn-secondary" data-ew-back><?= icon('arrow-left', 'h-4 w-4') ?>Back</button>
        <p class="ew-nav__where" data-ew-where></p>
        <button type="button" class="btn btn-primary" data-ew-next>Next<?= icon('arrow-right', 'h-4 w-4') ?></button>
        <div class="ew-nav__final" data-ew-final>
            <button class="btn btn-secondary" name="publish_now" value="0"><span data-label>Save as draft</span></button>
            <button class="btn btn-primary" name="publish_now" value="1"><?= icon('check') ?><span data-label><?= !empty($needsApproval) ? 'Send for approval' : 'Publish now' ?></span></button>
        </div>
    </div>
</form>
<script defer src="<?= e(asset('js/exam-wizard.js')) ?>"></script>
