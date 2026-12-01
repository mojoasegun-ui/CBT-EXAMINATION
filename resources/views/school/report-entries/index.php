<?php
declare(strict_types=1);
/**
 * Class report entries: attendance, behaviour / skills ratings and the class teacher's comments for one class and term.
 *
 * @var list<array> $terms @var array|null $term @var list<array> $classes @var int $classId @var string $tab @var list<array> $students
 * @var array<int, array> $entries @var ?int $opened @var array $traits @var array<int, ?float> $averages @var bool $available @var bool $open
 * @var array $errors @var array $old
 */
use ExamCore\Controllers\School\ReportEntryController;
use ExamCore\Services\ResultService;

$q = static fn (array $extra = []): string => http_build_query(array_merge(['term' => $term['id'] ?? null, 'class' => $classId, 'tab' => $tab], $extra)); // array_merge: a tab passed in $extra must replace the current one
$className = '';
foreach ($classes as $c) {
    if ((int) $c['id'] === $classId) {
        $className = (string) $c['name'];
    }
}
$dis = $open ? '' : 'disabled';
?>
<div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
    <div><p class="eyebrow">Report cards</p><h1 class="mt-2 font-display text-[26px] font-semibold text-ink sm:text-[30px]">Class report entries</h1>
        <p class="mt-1 max-w-2xl text-sm text-muted">What the form teacher adds to each report card: attendance, behaviour and skills ratings, and the class teacher’s comment.</p></div>
    <form method="get" class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap">
        <input type="hidden" name="tab" value="<?= e($tab) ?>">
        <select class="select col-span-2 sm:w-auto" name="term" aria-label="Term" data-submit-on-change><?php foreach ($terms as $t): ?><option value="<?= (int) $t['id'] ?>" <?= (int) ($term['id'] ?? 0) === (int) $t['id'] ? 'selected' : '' ?>><?= e($t['name'] . ' · ' . $t['session_name']) ?></option><?php endforeach; ?></select>
        <select class="select col-span-2 sm:w-auto" name="class" aria-label="Class" data-submit-on-change><?php foreach ($classes as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $classId === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select>
    </form>
</div>

<?php if (!$available): ?>
    <div class="card empty mt-6"><span class="icon-tile h-14 w-14 rounded-3xl"><?= icon('database', 'h-6 w-6') ?></span><p class="font-display text-xl font-semibold text-ink">One quick update needed</p><p class="text-sm text-muted">This page needs a database update. The platform owner can apply it under System → Apply database updates.</p></div>
<?php elseif ($term === null || $classes === []): ?>
    <div class="card empty mt-6"><span class="icon-tile h-14 w-14 rounded-3xl"><?= icon('file-text', 'h-6 w-6') ?></span><p class="font-display text-xl font-semibold text-ink">No class to fill in</p>
        <p class="text-sm text-muted"><?= $term === null ? 'An administrator must set up the academic year first.' : 'Only form teachers fill in report cards. An administrator makes you the form teacher of a class under Classes.' ?></p></div>
<?php else: ?>
    <nav class="re-tabs mt-6" aria-label="What to fill in">
        <?php foreach (ReportEntryController::TABS as $k => $label): ?>
            <a href="<?= e(url('/school/class-report?' . $q(['tab' => $k]))) ?>" <?= $tab === $k ? 'aria-current="page"' : '' ?>><?= icon(['attendance' => 'calendar', 'affective' => 'users', 'psychomotor' => 'sparkles', 'comments' => 'file-text'][$k], 'h-4 w-4') ?><?= e($label) ?></a>
        <?php endforeach; ?>
    </nav>
    <?php if (!$open): ?><p class="mt-4 flex items-center gap-2 rounded-2xl bg-soft p-4 text-sm text-muted"><?= icon('lock', 'h-4 w-4') ?>This term is closed, so its report cards are read only.</p><?php endif; ?>
    <?php if ($errors !== []): ?>
        <div class="mt-4 rounded-2xl bg-red-50 p-4 text-sm text-red-800 dark:bg-red-950/30 dark:text-red-200" role="alert">
            <ul class="list-disc space-y-0.5 pl-5"><?php foreach (array_slice($errors, 0, 8) as $msg): ?><li><?= e((string) $msg) ?></li><?php endforeach; ?><?= count($errors) > 8 ? '<li>…and ' . (count($errors) - 8) . ' more</li>' : '' ?></ul>
        </div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('/school/class-report')) ?>" class="mt-4" data-report-entries data-submit-once novalidate>
        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="term" value="<?= (int) $term['id'] ?>"><input type="hidden" name="class" value="<?= $classId ?>"><input type="hidden" name="tab" value="<?= e($tab) ?>">

        <?php if ($students === []): ?>
            <div class="card empty"><p class="text-sm text-muted">No active students in <?= e($className) ?>.</p></div>
        <?php elseif ($tab === 'attendance'): $openedVal = (string) ($old['opened'] ?? ($opened ?? '')); ?>
            <section class="card card-body">
                <label class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between"><span><b class="text-ink">Times the school opened this term</b><small class="block text-muted">Mornings and afternoons count separately if your register does.</small></span>
                    <input class="sc-input re-opened <?= isset($errors['opened']) ? 'is-bad' : '' ?>" name="opened" value="<?= e($openedVal) ?>" inputmode="numeric" autocomplete="off" data-re-opened aria-label="Times the school opened" <?= $dis ?>></label>
            </section>
            <section class="card mt-4 overflow-hidden"><div class="sc-wrap"><table class="sc-table">
                <thead><tr><th class="sc-sticky" scope="col">Student</th><th scope="col" class="sc-num">Present</th><th scope="col" class="sc-num">Absent</th></tr></thead>
                <tbody>
                    <?php foreach ($students as $i => $s): $sid = (int) $s['id']; $val = (string) ($old['present'][$sid] ?? ($entries[$sid]['present'] ?? '')); ?>
                        <tr data-sc-row>
                            <th scope="row" class="sc-sticky"><span class="sc-who"><span class="sc-n"><?= $i + 1 ?></span><span class="min-w-0"><b><?= e($s['name']) ?></b><small><?= e($s['admission_no']) ?></small></span></span></th>
                            <td class="sc-num"><input class="sc-input <?= isset($errors['p' . $sid]) ? 'is-bad' : '' ?>" name="present[<?= $sid ?>]" value="<?= e($val) ?>" inputmode="numeric" autocomplete="off" data-re-cell data-re-present aria-label="<?= e($s['name']) ?> · days present" <?= $dis ?>></td>
                            <td class="sc-num"><b class="sc-total" data-re-absent>—</b></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table></div></section>
        <?php elseif ($tab === 'comments'): ?>
            <div class="grid gap-3">
                <?php foreach ($students as $i => $s): $sid = (int) $s['id']; $avg = $averages[$sid] ?? null; ?>
                    <label class="re-comment">
                        <span class="flex items-center justify-between gap-3"><span class="sc-who"><span class="sc-n"><?= $i + 1 ?></span><span class="min-w-0"><b class="block truncate text-ink"><?= e($s['name']) ?></b><small class="text-muted"><?= e($s['admission_no']) ?></small></span></span>
                            <span class="badge <?= $avg === null ? 'badge-gray' : 'badge-blue' ?>"><?= $avg === null ? 'No scores yet' : 'Average ' . rtrim(rtrim(number_format($avg, 1), '0'), '.') . '%' ?></span></span>
                        <textarea class="textarea mt-2" name="comment[<?= $sid ?>]" rows="2" maxlength="400" placeholder="<?= e(ResultService::autoComment($avg)) ?>" <?= $dis ?>><?= e((string) ($entries[$sid]['teacher_comment'] ?? '')) ?></textarea>
                    </label>
                <?php endforeach; ?>
            </div>
            <p class="mt-3 text-xs text-muted">Leave a box empty to print the automatic comment shown in grey (it follows the student’s average).</p>
        <?php else: $list = $traits[$tab]; ?>
            <?php if ($list === []): ?>
                <div class="card empty"><p class="text-sm text-muted">The <?= e(strtolower(ReportEntryController::TABS[$tab])) ?> list is empty. An administrator adds items under Results → Report card design.</p></div>
            <?php else: ?>
                <p class="mb-3 text-sm text-muted">Type 1–5 in each box; the cursor moves on by itself. <b class="text-ink">5</b> Excellent · <b class="text-ink">4</b> Very good · <b class="text-ink">3</b> Good · <b class="text-ink">2</b> Fair · <b class="text-ink">1</b> Poor</p>
                <section class="card overflow-hidden"><div class="sc-wrap"><table class="sc-table">
                    <thead><tr><th class="sc-sticky" scope="col">Student</th><?php foreach ($list as $t): ?><th scope="col" class="sc-num re-trait" title="<?= e($t['label']) ?>"><span><?= e($t['label']) ?></span></th><?php endforeach; ?></tr></thead>
                    <tbody>
                        <?php foreach ($students as $i => $s): $sid = (int) $s['id']; ?>
                            <tr data-sc-row>
                                <th scope="row" class="sc-sticky"><span class="sc-who"><span class="sc-n"><?= $i + 1 ?></span><span class="min-w-0"><b><?= e($s['name']) ?></b><small><?= e($s['admission_no']) ?></small></span></span></th>
                                <?php foreach ($list as $t): $f = 'r' . $sid . '_' . $t['key']; $val = (string) ($old['rating'][$sid][$t['key']] ?? ($entries[$sid]['ratings'][$t['key']] ?? '')); ?>
                                    <td class="sc-num"><input class="sc-input re-rate <?= isset($errors[$f]) ? 'is-bad' : '' ?>" name="rating[<?= $sid ?>][<?= e($t['key']) ?>]" value="<?= e($val) ?>" maxlength="1" inputmode="numeric" autocomplete="off" data-re-cell data-re-rate aria-label="<?= e($s['name'] . ' · ' . $t['label']) ?>" <?= $dis ?>></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table></div></section>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($open && $students !== []): ?>
            <div class="ak-save mt-4">
                <p class="ak-save__note" data-re-summary><?= e(ReportEntryController::TABS[$tab]) ?> · <?= e($className) ?></p>
                <button class="btn btn-primary btn-lg"><?= icon('check') ?><span data-label>Save <?= e(strtolower(ReportEntryController::TABS[$tab])) ?></span></button>
            </div>
        <?php endif; ?>
    </form>
    <script defer src="<?= e(asset('js/report-entries.js')) ?>"></script>
<?php endif; ?>
