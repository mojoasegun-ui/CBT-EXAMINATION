<?php
declare(strict_types=1);
/** @var array{current: ?array, next_name: string, next_exists: bool, dates: array<int, array{0: string, 1: string}>, checks: list<array{status: string, label: string, detail: string}>, blocked: bool} $plan @var string $csrfToken */
$badge = ['ok' => ['badge-green', 'All good'], 'info' => ['badge-blue', 'Note'], 'warn' => ['badge-amber', 'Check'], 'block' => ['badge-red', 'Needs a decision']];
?>
<div>
    <a href="<?= e(url('/school/academic')) ?>" class="text-sm font-semibold text-muted hover:text-ink">&larr; Academic year</a>
    <p class="eyebrow mt-3">Academics</p>
    <h1 class="mt-2 font-display text-[30px] font-semibold text-ink">End the school year</h1>
    <p class="mt-1 text-sm text-muted">Close the year, keep it as history, and start the next one in one step.</p>
</div>

<?php if ($plan['current'] === null): ?>
    <div class="card empty mt-6"><p class="font-display text-xl font-semibold text-ink">No current session</p><p class="text-sm text-muted">Create and start a session under Academic year first.</p></div>
<?php else: ?>
    <section class="bg-mesh mt-6 flex flex-col gap-3 overflow-hidden rounded-[28px] border border-line p-6 sm:flex-row sm:items-center sm:justify-between">
        <div><p class="eyebrow">Closing</p><p class="mt-1 font-display text-2xl font-semibold text-ink"><?= e($plan['current']['name']) ?></p></div>
        <span class="hidden text-2xl text-muted sm:block" aria-hidden="true">&rarr;</span>
        <div><p class="eyebrow">Starting</p><p class="mt-1 font-display text-2xl font-semibold text-ink"><?= e($plan['next_name']) ?></p></div>
    </section>

    <section class="card mt-6 overflow-hidden" aria-labelledby="checks-title">
        <div class="card-header"><h2 id="checks-title" class="card-title">Before you continue</h2></div>
        <ul class="divide-y divide-line border-t border-line">
            <?php foreach ($plan['checks'] as $check): [$cls, $word] = $badge[$check['status']] ?? $badge['info']; ?>
                <li class="flex flex-col gap-1 px-5 py-4 sm:flex-row sm:items-start sm:gap-4">
                    <span class="badge <?= e($cls) ?> shrink-0 self-start"><?= e($word) ?></span>
                    <div class="min-w-0"><p class="font-semibold text-ink"><?= e($check['label']) ?></p><p class="text-sm text-muted"><?= e($check['detail']) ?></p></div>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>

    <form method="post" action="<?= e(url('/school/academic/rollover')) ?>" class="card mt-6 overflow-hidden" data-submit-once
          data-confirm="<?= e($plan['current']['name']) ?> will be closed and kept as history, and <?= e($plan['next_name']) ?> will start. This cannot be undone from here." data-confirm-title="End <?= e($plan['current']['name']) ?>?">
        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
        <div class="card-header"><h2 class="card-title"><?= e($plan['next_name']) ?> term dates</h2></div>
        <div class="space-y-4 border-t border-line p-5">
            <?php if ($plan['next_exists']): ?><p class="text-sm text-muted">This session already exists, so its current dates are used. Change them on the Academic year page.</p><?php endif; ?>
            <?php foreach ([1 => 'First Term', 2 => 'Second Term', 3 => 'Third Term'] as $position => $name): ?>
                <div class="grid gap-3 sm:grid-cols-[10rem_1fr_1fr] sm:items-end">
                    <p class="font-semibold text-ink"><?= e($name) ?></p>
                    <label class="text-xs text-muted">Starts<input class="input mt-1 py-2 text-sm" type="date" name="start_<?= $position ?>" value="<?= e($plan['dates'][$position][0] ?? '') ?>" <?= $plan['next_exists'] ? 'disabled' : 'required' ?>></label>
                    <label class="text-xs text-muted">Ends<input class="input mt-1 py-2 text-sm" type="date" name="end_<?= $position ?>" value="<?= e($plan['dates'][$position][1] ?? '') ?>" <?= $plan['next_exists'] ? 'disabled' : 'required' ?>></label>
                </div>
            <?php endforeach; ?>
            <?php if ($plan['blocked']): ?>
                <label class="flex items-start gap-3 rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
                    <input type="checkbox" name="force" value="1" class="mt-1 h-4 w-4">
                    <span>I understand. Continue anyway and record every student without an outcome as repeating their class.</span>
                </label>
            <?php endif; ?>
        </div>
        <div class="flex flex-col-reverse gap-3 border-t border-line p-5 sm:flex-row sm:justify-end">
            <a href="<?= e(url('/school/academic')) ?>" class="btn btn-ghost justify-center">Cancel</a>
            <button class="btn btn-primary justify-center"><span data-label>End <?= e($plan['current']['name']) ?> and start <?= e($plan['next_name']) ?></span></button>
        </div>
    </form>
<?php endif; ?>
