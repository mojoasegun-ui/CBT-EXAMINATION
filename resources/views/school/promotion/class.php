<?php
declare(strict_types=1);
/** @var array{class: array<string,mixed>, session: array<string,mixed>, students: list<array<string,mixed>>, targets: list<array<string,mixed>>, is_final: bool, next_id: ?int} $roster @var float $pass @var string $csrfToken */
$class = $roster['class'];
$labels = ['promote' => 'Move up', 'repeat' => 'Repeat', 'graduate' => 'Graduate'];
?>
<a href="<?= e(url('/school/promotion')) ?>" class="inline-flex items-center gap-1.5 text-sm font-medium text-muted hover:text-ink"><?= icon('arrow-left', 'h-4 w-4') ?>Promotion</a>
<h1 class="mt-3 font-display text-[30px] font-semibold text-ink"><?= e($class['name']) ?></h1>
<p class="mt-1 max-w-2xl text-sm text-muted">Each student is pre-filled from their exam average this session (<?= e($roster['session']['name']) ?>). Change anyone, then save. Saving only makes drafts; nothing moves yet.</p>

<form method="get" action="<?= e(url('/school/promotion/' . $class['id'])) ?>" class="card mt-5 flex flex-col gap-3 p-4 sm:flex-row sm:items-end">
    <label class="sm:w-56"><span class="label">Pass mark (%)</span><input class="input" type="number" name="pass" min="0" max="100" step="1" value="<?= e((string) (int) $pass) ?>"></label>
    <button class="btn btn-secondary">Refresh suggestions</button>
    <p class="text-xs text-muted sm:ml-2">Students below the pass mark are suggested to repeat. Students with no exam results are suggested to <?= $roster['is_final'] ? 'graduate' : 'move up' ?>. Saved choices are never changed by this.</p>
</form>

<?php if ($roster['students'] === []): ?>
    <div class="card empty mt-6"><p class="font-display text-xl font-semibold text-ink">No active students</p><p class="text-sm text-muted">There is nobody in this class to decide on.</p></div>
<?php else: ?>
    <form method="post" action="<?= e(url('/school/promotion/' . $class['id'])) ?>" class="card mt-6 overflow-hidden" data-submit-once>
        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
        <input type="hidden" name="pass" value="<?= e((string) (int) $pass) ?>">
        <ul class="divide-y divide-line border-t border-line">
            <?php foreach ($roster['students'] as $s): $id = (int) $s['id']; ?>
                <li class="grid gap-3 px-5 py-4 sm:grid-cols-[minmax(0,1.5fr)_7rem_minmax(0,1fr)_minmax(0,1fr)] sm:items-center sm:gap-4">
                    <div class="min-w-0"><p class="font-semibold text-ink"><?= e($s['name']) ?></p><p class="text-xs text-muted"><?= e($s['admission_no']) ?><?= $s['saved'] ? ' · saved' : '' ?><?= $s['applied'] ? ' · applied' : '' ?></p></div>
                    <div class="tabular-nums sm:text-right"><?php if ($s['average'] !== null): ?><span class="font-semibold <?= $s['average'] < $pass ? 'text-red-600' : 'text-ink' ?>"><?= e(number_format((float) $s['average'], 1)) ?>%</span> <span class="text-xs text-muted">· <?= (int) $s['exams'] ?> exam(s)</span><?php else: ?><span class="text-sm text-muted">No results</span><?php endif; ?></div>
                    <label class="block"><span class="label sm:sr-only">Decision</span><select name="d[<?= $id ?>]" class="select w-full py-2 text-sm" aria-label="Decision for <?= e($s['name']) ?>" <?= $s['applied'] ? 'disabled' : '' ?>>
                        <?php foreach ($labels as $value => $label): if ($value === 'graduate' && !$roster['is_final']) { continue; } ?>
                            <option value="<?= e($value) ?>" <?= $s['decision'] === $value ? 'selected' : '' ?>><?= e($label) ?><?= $s['suggested'] === $value ? ' (suggested)' : '' ?></option>
                        <?php endforeach; ?>
                    </select></label>
                    <?php if ($roster['targets'] !== []): ?>
                        <label class="block"><span class="label sm:sr-only">Move to</span><select name="to[<?= $id ?>]" class="select w-full py-2 text-sm" aria-label="New class for <?= e($s['name']) ?>" <?= $s['applied'] ? 'disabled' : '' ?>>
                            <?php foreach ($roster['targets'] as $t): ?><option value="<?= (int) $t['id'] ?>" <?= (int) ($s['to_class_id'] ?? $roster['next_id']) === (int) $t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach; ?>
                        </select></label>
                    <?php else: ?><p class="text-sm text-muted">Final class</p><?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
        <div class="flex flex-col-reverse gap-3 border-t border-line p-5 sm:flex-row sm:justify-end">
            <a href="<?= e(url('/school/promotion')) ?>" class="btn btn-ghost justify-center">Back</a>
            <button class="btn btn-primary justify-center"><span data-label>Save decisions for <?= e($class['name']) ?></span></button>
        </div>
    </form>
<?php endif; ?>
