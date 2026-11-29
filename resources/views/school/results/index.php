<?php
declare(strict_types=1);
/** @var list<array> $terms @var array|null $term @var list<array> $classes @var int $classId @var array|null $sheet @var array $settings */
use ExamCore\Services\ResultService;

$fmt = static fn ($v): string => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 1), '0'), '.');
$q = static fn (array $extra = []) => http_build_query(['term' => $term['id'] ?? null, 'class' => $classId] + $extra);
?>
<div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
    <div><p class="eyebrow">Results</p><h1 class="mt-2 font-display text-[30px] font-semibold text-ink">Term results &amp; report cards</h1>
        <p class="mt-1 text-sm text-muted"><?= ResultService::components($settings) !== [] ? 'Every test fills the column it is tagged with (1st CA, 2nd CA, Exam…); the columns add up to the term score.' : 'Every exam of the term is combined per subject: tests and CA make the CA score, terminal exams make the exam score.' ?></p></div>
    <form method="get" class="flex flex-wrap gap-2">
        <select class="select w-auto" name="term" aria-label="Term" data-submit-on-change><?php foreach ($terms as $t): ?><option value="<?= (int) $t['id'] ?>" <?= (int) ($term['id'] ?? 0) === (int) $t['id'] ? 'selected' : '' ?>><?= e($t['name'] . ' · ' . $t['session_name']) ?></option><?php endforeach; ?></select>
        <select class="select w-auto" name="class" aria-label="Class" data-submit-on-change><?php foreach ($classes as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $classId === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
    </form>
</div>

<?php if ($sheet === null || $term === null): ?>
    <div class="card empty mt-6"><span class="icon-tile h-14 w-14 rounded-3xl"><?= icon('chart', 'h-6 w-6') ?></span><p class="font-display text-xl font-semibold text-ink">Set up a term and classes first</p><p class="text-sm text-muted">Results appear once students have written exams this term.</p></div>
<?php else: ?>
<div class="mt-6 flex flex-wrap gap-2">
    <a class="btn btn-primary" href="<?= e(url('/school/results/report-cards?' . $q())) ?>"><?= icon('file-text') ?>Print all report cards</a>
    <a class="btn btn-secondary" href="<?= e(url('/school/results/export?' . $q())) ?>"><?= icon('download') ?>Broadsheet (Excel)</a>
    <form method="post" action="<?= e(url('/school/results/notify')) ?>" data-confirm="Every student of this class gets “your report card is ready” on their phone and in the app. Send it once the report cards are final." data-confirm-ok="Notify students" data-submit-once>
        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="term" value="<?= (int) $term['id'] ?>"><input type="hidden" name="class" value="<?= $classId ?>">
        <button class="btn btn-secondary"><?= icon('bell') ?><span data-label>Tell students: report card ready</span></button>
    </form>
</div>

<section class="card mt-4 overflow-hidden">
    <div class="card-header"><div><p class="eyebrow">Broadsheet</p><h2 class="card-title mt-1"><?= count($sheet['students']) ?> students · <?= count($sheet['subjects']) ?> subjects</h2></div><span class="text-xs text-muted"><?= ($sheet['components'] ?? []) !== [] ? e(implode(' · ', array_map(static fn ($c) => $c['label'] . ' ' . $c['max'], $sheet['components']))) : 'CA ' . (int) $settings['ca_weight'] . '% · Exam ' . (100 - (int) $settings['ca_weight']) . '%' ?></span></div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="border-y border-line bg-soft/60 text-left text-xs font-semibold uppercase tracking-wider text-subtle">
                <tr><th class="sticky left-0 bg-soft px-5 py-3">Pos.</th><th class="px-3 py-3">Student</th><?php foreach ($sheet['subjects'] as $sub): ?><th class="px-3 py-3 text-right" title="<?= e($sub) ?>"><?= e(mb_strimwidth($sub, 0, 14, '…')) ?></th><?php endforeach; ?><th class="px-3 py-3 text-right">Average</th><th class="px-3 py-3">Grade</th><th class="px-5 py-3 text-right">Report</th></tr>
            </thead>
            <tbody class="divide-y divide-line">
                <?php foreach ($sheet['students'] as $s): ?>
                    <tr>
                        <td class="sticky left-0 bg-card px-5 py-3 font-semibold tabular-nums text-ink"><?= e(ResultService::ordinal($s['position'])) ?></td>
                        <td class="px-3 py-3"><p class="whitespace-nowrap font-medium text-ink"><?= e($s['name']) ?></p><p class="text-xs text-muted"><?= e($s['admission_no']) ?></p></td>
                        <?php foreach ($sheet['subjects'] as $sub): $m = $s['subjects'][$sub]; ?>
                            <td class="px-3 py-3 text-right tabular-nums <?= $m['total'] !== null && !$m['pass'] ? 'text-red-600' : 'text-ink' ?>"><?= $fmt($m['total']) ?><?php if ($m['total'] !== null): ?><span class="ml-1 text-[11px] text-muted"><?= e($m['grade']) ?></span><?php endif; ?></td>
                        <?php endforeach; ?>
                        <td class="px-3 py-3 text-right font-semibold tabular-nums text-ink"><?= $fmt($s['average']) ?><?= $s['average'] !== null ? '%' : '' ?></td>
                        <td class="px-3 py-3"><?= $s['average'] !== null ? '<span class="badge ' . ($s['overall']['pass'] ? 'badge-green' : 'badge-red') . '">' . e($s['overall']['grade']) . '</span>' : '<span class="text-subtle">—</span>' ?></td>
                        <td class="px-5 py-3 text-right"><a class="btn btn-ghost btn-sm" href="<?= e(url('/school/results/students/' . $s['id'] . '?term=' . $term['id'])) ?>">Open</a></td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($sheet['students'] === []): ?><tr><td colspan="99" class="px-5 py-12 text-center text-muted">No active students in this class.</td></tr><?php endif; ?>
            </tbody>
            <?php if ($sheet['subjects']): ?>
            <tfoot class="border-t border-line bg-soft/40 text-xs text-muted"><tr><td class="sticky left-0 bg-soft px-5 py-3" colspan="2">Class average</td><?php foreach ($sheet['subjects'] as $sub): ?><td class="px-3 py-3 text-right tabular-nums"><?= $fmt($sheet['classAvg'][$sub] ?? null) ?></td><?php endforeach; ?><td colspan="3"></td></tr></tfoot>
            <?php endif; ?>
        </table>
    </div>
</section>

<?php
$scheme = ResultService::components($settings);
$rows = $scheme !== [] ? $scheme : [['key' => 'ca1', 'label' => '1st CA', 'max' => 15, 'exam' => false], ['key' => 'ca2', 'label' => '2nd CA', 'max' => 15, 'exam' => false], ['key' => 'exam', 'label' => 'Exam', 'max' => 70, 'exam' => true]];
while (count($rows) < ResultService::MAX_COMPONENTS) {
    $rows[] = ['key' => '', 'label' => '', 'max' => '', 'exam' => false];
}
$presets = [
    '1st CA 15 · 2nd CA 15 · Exam 70' => [['1st CA', 15], ['2nd CA', 15], ['Exam', 70]],
    '1st CA 20 · 2nd CA 20 · Exam 60' => [['1st CA', 20], ['2nd CA', 20], ['Exam', 60]],
    'CA 10 + 10 + 10 · Exam 70' => [['1st CA', 10], ['2nd CA', 10], ['3rd CA', 10], ['Exam', 70]],
    'CA 10 + 10 · Assignment 10 · Exam 70' => [['1st CA', 10], ['2nd CA', 10], ['Assignment', 10], ['Exam', 70]],
];
?>
<form method="post" action="<?= e(url('/school/results/settings')) ?>" class="mt-6 space-y-6" data-submit-once data-scheme-form>
    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="term" value="<?= (int) $term['id'] ?>"><input type="hidden" name="class" value="<?= $classId ?>">

    <section class="card overflow-hidden" id="assessment">
        <div class="card-header"><div><p class="eyebrow">Assessment</p><h2 class="card-title mt-1">How the term score is made</h2></div>
            <span class="badge <?= $scheme !== [] ? 'badge-blue' : 'badge-gray' ?>"><?= $scheme !== [] ? e(implode(' · ', array_map(static fn ($c) => $c['label'] . ' ' . $c['max'], $scheme))) : 'CA ' . (int) $settings['ca_weight'] . ' · Exam ' . (100 - (int) $settings['ca_weight']) ?></span></div>
        <div class="space-y-5 border-t border-line p-5 sm:p-6">
            <div class="grid gap-3 sm:grid-cols-2">
                <label class="ew-card"><input type="radio" name="scheme" value="0" <?= $scheme === [] ? 'checked' : '' ?> data-scheme-mode>
                    <span class="ew-card__icon"><?= icon('chart') ?></span><span><b>Simple: CA + Exam</b><small>All tests make the CA score, terminal exams the exam score.</small></span></label>
                <label class="ew-card"><input type="radio" name="scheme" value="1" <?= $scheme !== [] ? 'checked' : '' ?> data-scheme-mode>
                    <span class="ew-card__icon"><?= icon('list-checks') ?></span><span><b>Our own columns</b><small>1st CA, 2nd CA, Exam… each test fills the column it is tagged with.</small></span></label>
            </div>

            <div data-scheme-simple class="<?= $scheme !== [] ? 'hidden' : '' ?>">
                <?= field('ca_weight', 'CA weight %', (string) $settings['ca_weight'], [], ['type' => 'number', 'hint' => 'exam = 100 − CA', 'attrs' => ' min="0" max="100" inputmode="numeric"', 'class' => 'max-w-xs']) ?>
            </div>

            <div data-scheme-own class="space-y-4 <?= $scheme === [] ? 'hidden' : '' ?>">
                <div><span class="label">Quick start</span>
                    <div class="ew-chips"><?php foreach ($presets as $name => $cols): ?><button type="button" class="ew-pill" data-scheme-preset="<?= e(json_encode($cols)) ?>"><?= e($name) ?></button><?php endforeach; ?></div></div>
                <ol class="scheme-rows" data-scheme-rows>
                    <?php foreach ($rows as $i => $c): ?>
                        <li class="scheme-row <?= $c['label'] === '' ? 'hidden' : '' ?>" data-scheme-row>
                            <input type="hidden" name="components[<?= $i ?>][key]" value="<?= e((string) $c['key']) ?>">
                            <label class="scheme-row__name"><span class="sr-only">Column name</span><input class="input" name="components[<?= $i ?>][label]" value="<?= e((string) $c['label']) ?>" maxlength="24" placeholder="e.g. 1st CA" data-scheme-label></label>
                            <label class="scheme-row__max"><span class="sr-only">Marks</span><input class="input text-center" type="number" min="1" max="100" inputmode="numeric" name="components[<?= $i ?>][max]" value="<?= e((string) $c['max']) ?>" placeholder="10" data-scheme-max><span class="scheme-row__unit">marks</span></label>
                            <label class="scheme-row__exam" title="The terminal exam column"><input type="checkbox" class="checkbox" name="components[<?= $i ?>][exam]" value="1" <?= !empty($c['exam']) ? 'checked' : '' ?>><span>Exam</span></label>
                            <button type="button" class="scheme-row__remove" data-scheme-remove aria-label="Remove this column"><?= icon('trash', 'h-4 w-4') ?></button>
                        </li>
                    <?php endforeach; ?>
                </ol>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <button type="button" class="btn btn-secondary btn-sm" data-scheme-add><?= icon('plus') ?>Add a column</button>
                    <p class="scheme-total" data-scheme-total role="status"></p>
                </div>
                <label class="block max-w-md"><span class="label">When a column has more than one test</span>
                    <select class="select" name="combine"><?php foreach (ResultService::COMBINE as $k => $l): ?><option value="<?= e($k) ?>" <?= ($settings['combine'] ?? 'average') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
                <p class="flex items-start gap-2 rounded-2xl bg-soft p-4 text-sm text-muted"><?= icon('info', 'mt-0.5 h-4 w-4 shrink-0') ?><span>When teachers set a test they choose its column (“This is the 2nd CA”). A test scored 15/20 in a 10-mark column counts 7.5. Untagged tests go to the first CA column; terminal exams to the exam column. Closed terms keep the scheme they were issued with.</span></p>
            </div>
        </div>
    </section>

    <div class="flex justify-end"><button class="btn btn-primary"><?= icon('check') ?><span data-label>Save settings</span></button></div>
</form>
<div class="mt-6 grid gap-3 sm:grid-cols-2">
    <a class="sc-subject" href="<?= e(url('/school/results/design')) ?>"><span class="flex items-center gap-3"><span class="rule-card__icon"><?= icon('palette', 'h-5 w-5') ?></span><span><b>Report card design</b><small class="block">Template, positions, behaviour &amp; skills lists, principal’s name and signature, next term date.</small></span></span></a>
    <a class="sc-subject" href="<?= e(url('/school/class-report?' . $q())) ?>"><span class="flex items-center gap-3"><span class="rule-card__icon"><?= icon('file-text', 'h-5 w-5') ?></span><span><b>Class report entries</b><small class="block">Attendance, ratings and class teacher’s comments for <?= e(($c = array_values(array_filter($classes, static fn ($x) => (int) $x['id'] === $classId))[0] ?? null) ? $c['name'] : 'this class') ?>.</small></span></span></a>
</div>
<script defer src="<?= e(asset('js/assessment.js')) ?>"></script>
<?php endif; ?>
