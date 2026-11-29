<?php
declare(strict_types=1);
/**
 * Score sheet: pick term, class and subject, then type the marks (CBT columns arrive filled and locked). Excel template/import.
 *
 * @var list<array> $terms @var array|null $term @var list<array> $classes @var int $classId @var list<string> $subjects @var string $subject
 * @var array|null $grid @var array<string, array{0:int,1:int}> $progress @var bool $available @var bool $open @var array $errors @var array $old
 */
$fmt = static fn (?float $v): string => $v === null ? '' : rtrim(rtrim(number_format($v, 1, '.', ''), '0'), '.');
$q = static fn (array $extra = []): string => http_build_query(['term' => $term['id'] ?? null, 'class' => $classId] + $extra);
$className = '';
foreach ($classes as $c) {
    if ((int) $c['id'] === $classId) {
        $className = (string) $c['name'];
    }
}
$oldScores = is_array($old['scores'] ?? null) ? $old['scores'] : [];
?>
<div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
    <div><p class="eyebrow">Assessment</p><h1 class="mt-2 font-display text-[26px] font-semibold text-ink sm:text-[30px]">Score sheet</h1>
        <p class="mt-1 max-w-2xl text-sm text-muted">Type the marks of tests written on paper, projects or assignments. Tests taken on the CBT (or scanned) fill their column by themselves <span class="whitespace-nowrap">(<?= icon('lock', 'inline h-3.5 w-3.5 -mt-0.5') ?> locked)</span>.</p></div>
    <form method="get" class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap">
        <select class="select col-span-2 sm:w-auto" name="term" aria-label="Term" data-submit-on-change><?php foreach ($terms as $t): ?><option value="<?= (int) $t['id'] ?>" <?= (int) ($term['id'] ?? 0) === (int) $t['id'] ? 'selected' : '' ?>><?= e($t['name'] . ' · ' . $t['session_name']) ?></option><?php endforeach; ?></select>
        <select class="select sm:w-auto" name="class" aria-label="Class" data-submit-on-change><?php foreach ($classes as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $classId === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
        <select class="select sm:w-auto" name="subject" aria-label="Subject" data-submit-on-change>
            <option value="">All subjects</option>
            <?php foreach ($subjects as $s): ?><option value="<?= e($s) ?>" <?= $subject === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
        </select>
    </form>
</div>

<?php if (!$available): ?>
    <div class="card empty mt-6"><span class="icon-tile h-14 w-14 rounded-3xl"><?= icon('database', 'h-6 w-6') ?></span><p class="font-display text-xl font-semibold text-ink">One quick update needed</p><p class="text-sm text-muted">The score sheet needs a database update. The platform owner can apply it under System → Apply database updates.</p></div>
<?php elseif ($term === null || $classes === []): ?>
    <div class="card empty mt-6"><span class="icon-tile h-14 w-14 rounded-3xl"><?= icon('list-checks', 'h-6 w-6') ?></span><p class="font-display text-xl font-semibold text-ink">No class to show yet</p>
        <p class="text-sm text-muted"><?= $term === null ? 'An administrator must set up the academic year first.' : 'You are not a subject teacher or form teacher of any class yet. An administrator assigns this under Classes.' ?></p></div>
<?php elseif ($grid === null): ?>
    <p class="mt-6 text-sm font-semibold text-ink"><?= e($className) ?> · choose a subject</p>
    <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        <?php foreach ($subjects as $s): [$filled, $cells] = $progress[$s] ?? [0, 0]; $pct = $cells > 0 ? (int) round($filled * 100 / $cells) : 0; ?>
            <a class="sc-subject" href="<?= e(url('/school/scores?' . $q(['subject' => $s]))) ?>">
                <span class="flex items-center justify-between gap-3"><b class="truncate"><?= e($s) ?></b><span class="sc-subject__pct <?= $pct === 100 ? 'is-done' : '' ?>"><?= $pct ?>%</span></span>
                <span class="sc-bar" aria-hidden="true"><i data-sc-width="<?= $pct ?>"></i></span>
                <small><?= $cells === 0 ? 'No students in this class' : $filled . ' of ' . $cells . ' scores in' ?></small>
            </a>
        <?php endforeach; ?>
        <?php if ($subjects === []): ?><p class="text-sm text-muted">No subjects yet. An administrator adds them under Subjects.</p><?php endif; ?>
    </div>
<?php else: $cols = $grid['columns']; ?>
    <div class="mt-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <p class="flex flex-wrap items-center gap-2 text-sm"><b class="text-ink"><?= e($subject) ?> · <?= e($className) ?></b>
            <span class="badge badge-blue"><?= e(implode(' · ', array_map(static fn ($c) => $c['label'] . ' ' . $c['max'], $cols))) ?></span>
            <?php if (!$open): ?><span class="badge badge-gray"><?= icon('lock', 'h-3.5 w-3.5') ?>Term closed · read only</span><?php endif; ?></p>
        <div class="flex flex-wrap gap-2">
            <a class="btn btn-secondary btn-sm" href="<?= e(url('/school/scores/template?' . $q(['subject' => $subject]))) ?>"><?= icon('download', 'h-4 w-4') ?>Excel sheet</a>
            <?php if ($open): ?><button type="button" class="btn btn-secondary btn-sm" data-sc-import-toggle aria-expanded="false" aria-controls="sc-import"><?= icon('upload', 'h-4 w-4') ?>Import from Excel</button><?php endif; ?>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('/school/scores?' . $q())) ?>"><?= icon('arrow-left', 'h-4 w-4') ?>Subjects</a>
        </div>
    </div>

    <?php if ($open): ?>
        <form id="sc-import" method="post" action="<?= e(url('/school/scores/import')) ?>" enctype="multipart/form-data" class="sc-import hidden" data-submit-once>
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="term" value="<?= (int) $term['id'] ?>"><input type="hidden" name="class" value="<?= $classId ?>"><input type="hidden" name="subject" value="<?= e($subject) ?>">
            <ol class="sc-import__steps">
                <li><b>Download the Excel sheet</b> above: it lists every student of <?= e($className) ?>.</li>
                <li><b>Fill in the marks</b> (leave a cell empty to keep what is saved). CBT columns are skipped.</li>
                <li><b>Upload it here.</b> Students are matched by admission number.</li>
            </ol>
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                <input class="input sm:max-w-sm" type="file" name="file" accept=".xlsx,.csv" required aria-label="Excel or CSV file">
                <button class="btn btn-primary"><?= icon('upload', 'h-4 w-4') ?><span data-label>Import scores</span></button>
            </div>
        </form>
    <?php endif; ?>

    <?php if ($errors !== []): ?>
        <div class="mt-4 rounded-2xl bg-red-50 p-4 text-sm text-red-800 dark:bg-red-950/30 dark:text-red-200" role="alert">
            <p class="flex items-center gap-2 font-semibold"><?= icon('alert-circle', 'h-4 w-4') ?>Please fix these scores:</p>
            <ul class="mt-2 list-disc space-y-0.5 pl-6"><?php foreach (array_slice($errors, 0, 8) as $msg): ?><li><?= e((string) $msg) ?></li><?php endforeach; ?><?= count($errors) > 8 ? '<li>…and ' . (count($errors) - 8) . ' more</li>' : '' ?></ul>
        </div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('/school/scores')) ?>" class="mt-4 pb-28" data-score-sheet data-scheme="<?= $grid['scheme'] ? '1' : '0' ?>" data-submit-once novalidate>
        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="term" value="<?= (int) $term['id'] ?>"><input type="hidden" name="class" value="<?= $classId ?>"><input type="hidden" name="subject" value="<?= e($subject) ?>">
        <section class="card overflow-hidden">
            <div class="sc-wrap">
                <table class="sc-table">
                    <thead><tr>
                        <th class="sc-sticky" scope="col">Student</th>
                        <?php foreach ($cols as $c): ?><th scope="col" class="sc-num"><?= e($c['label']) ?><small><?= (int) $c['max'] ?></small></th><?php endforeach; ?>
                        <th scope="col" class="sc-num">Total<small>100</small></th>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($grid['students'] as $i => $s): ?>
                            <tr data-sc-row>
                                <th scope="row" class="sc-sticky"><span class="sc-who"><span class="sc-n"><?= $i + 1 ?></span><span class="min-w-0"><b><?= e($s['name']) ?></b><small><?= e($s['admission_no']) ?></small></span></span></th>
                                <?php foreach ($cols as $c): $cell = $s['cells'][$c['key']]; $field = 's' . $s['id'] . '_' . $c['key']; ?>
                                    <td class="sc-num">
                                        <?php if ($cell['locked']): ?>
                                            <span class="sc-locked" data-sc-value="<?= e($fmt($cell['value'])) ?>" data-sc-max="<?= (int) $c['max'] ?>" title="From <?= (int) $cell['tests'] ?> CBT test<?= $cell['tests'] === 1 ? '' : 's' ?>"><?= icon('lock', 'h-3 w-3') ?><?= e($fmt($cell['value'])) ?></span>
                                        <?php else: $val = (string) ($oldScores[$s['id']][$c['key']] ?? $fmt($cell['value'])); ?>
                                            <input class="sc-input <?= isset($errors[$field]) ? 'is-bad' : '' ?>" name="scores[<?= (int) $s['id'] ?>][<?= e($c['key']) ?>]" value="<?= e($val) ?>" data-sc-max="<?= (int) $c['max'] ?>" data-sc-saved="<?= e($fmt($cell['value'])) ?>"
                                                   inputmode="decimal" autocomplete="off" aria-label="<?= e($s['name'] . ' · ' . $c['label'] . ' out of ' . $c['max']) ?>" <?= isset($errors[$field]) ? 'aria-invalid="true" title="' . e((string) $errors[$field]) . '"' : '' ?> <?= $open ? '' : 'disabled' ?>>
                                        <?php endif; ?>
                                    </td>
                                <?php endforeach; ?>
                                <td class="sc-num"><b class="sc-total" data-sc-total><?= e($fmt($s['total'])) ?: '—' ?></b></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if ($grid['students'] === []): ?><tr><td colspan="99" class="px-5 py-12 text-center text-muted">No active students in this class.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
        <p class="mt-3 text-xs text-muted">Tip: press <kbd>Enter</kbd> to go down to the next student. You can also copy a column of marks from Excel and paste it into the first box.</p>
        <?php if ($open && $grid['students'] !== []): ?>
            <div class="ak-save">
                <p class="ak-save__note" data-sc-summary>All scores are saved.</p>
                <button class="btn btn-primary btn-lg"><?= icon('check') ?><span data-label>Save scores</span></button>
            </div>
        <?php endif; ?>
    </form>
    <script defer src="<?= e(asset('js/scores.js')) ?>"></script>
<?php endif; ?>
<?php if ($grid === null && $progress !== []): ?><script defer src="<?= e(asset('js/scores.js')) ?>"></script><?php endif; ?>
