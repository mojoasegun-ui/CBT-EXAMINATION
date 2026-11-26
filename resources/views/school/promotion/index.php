<?php
declare(strict_types=1);
/** @var array{session: ?array, classes: list<array<string,mixed>>, totals: array<string,int>, undecided: int} $overview @var string $csrfToken */
$session = $overview['session'];
$totals = $overview['totals'];
$state = ['empty' => ['badge-gray', 'No students'], 'todo' => ['badge-gray', 'Not started'], 'partial' => ['badge-amber', 'In progress'], 'ready' => ['badge-blue', 'Ready to apply'], 'applied' => ['badge-green', 'Applied']];
?>
<div>
    <p class="eyebrow">Academics</p>
    <h1 class="mt-2 font-display text-[30px] font-semibold text-ink">Promotion</h1>
    <p class="mt-1 max-w-2xl text-sm text-muted">Decide what happens to every student for <?= $session !== null ? e($session['name']) : 'the session' ?>: move up, repeat or graduate. Your choices are saved as drafts. Nothing moves until you apply them.</p>
</div>

<?php if ($session === null): ?>
    <div class="card empty mt-6"><p class="font-display text-xl font-semibold text-ink">No current session</p><p class="text-sm text-muted">Create and start a session under Academic year first.</p></div>
<?php else: ?>
    <section class="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Totals">
        <?php foreach ([['Move up', $totals['promote'], 'text-emerald-600'], ['Repeat', $totals['repeat'], 'text-amber-600'], ['Graduate', $totals['graduate'], 'text-blue-700'], ['Not decided', $overview['undecided'], 'text-muted']] as [$label, $n, $cls]): ?>
            <div class="card p-4"><p class="text-xs font-semibold uppercase tracking-wide text-muted"><?= e($label) ?></p><p class="mt-1 font-display text-3xl font-semibold <?= e($cls) ?>"><?= (int) $n ?></p></div>
        <?php endforeach; ?>
    </section>

    <section class="card mt-6 overflow-hidden" aria-labelledby="classes-title">
        <div class="card-header"><h2 id="classes-title" class="card-title">Classes</h2></div>
        <?php if ($overview['classes'] === []): ?><p class="border-t border-line p-5 text-sm text-muted">Add classes first.</p><?php else: ?>
            <ul class="divide-y divide-line border-t border-line">
                <?php foreach ($overview['classes'] as $c): [$cls, $word] = $state[$c['state']]; $total = max((int) $c['student_count'], (int) $c['decided']); ?>
                    <li class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:gap-5">
                        <div class="min-w-0 sm:w-48"><p class="font-semibold text-ink"><?= e($c['name']) ?></p><p class="text-sm text-muted"><?= (int) $c['student_count'] ?> student(s)</p></div>
                        <div class="min-w-0 flex-1"><progress class="h-2 w-full accent-blue-600" value="<?= (int) $c['decided'] ?>" max="<?= max(1, $total) ?>" aria-label="Decided in <?= e($c['name']) ?>"></progress>
                            <p class="mt-1 text-xs text-muted"><?= (int) $c['decided'] ?> of <?= $total ?> decided</p></div>
                        <div class="flex items-center justify-between gap-3 sm:justify-end"><span class="badge <?= e($cls) ?>"><?= e($word) ?></span>
                            <?php if ($c['state'] !== 'empty'): ?><a class="btn btn-secondary btn-sm" href="<?= e(url('/school/promotion/' . $c['id'])) ?>"><?= $c['state'] === 'todo' ? 'Decide' : 'Review' ?></a><?php endif; ?></div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="card mt-6 p-5">
        <h2 class="card-title">Apply the decisions</h2>
        <p class="mt-1 text-sm text-muted"><?= (int) $totals['pending'] ?> saved decision(s) are waiting. Applying moves students into their new classes and records each outcome in their history, all at once.<?php if ($overview['undecided'] > 0): ?> <strong><?= (int) $overview['undecided'] ?> student(s) have no decision yet</strong> and will stay where they are.<?php endif; ?></p>
        <form method="post" action="<?= e(url('/school/promotion/apply')) ?>" class="mt-4" data-submit-once
              data-confirm="<?= (int) $totals['pending'] ?> student(s) will be moved now. You can undo this until the school year is ended." data-confirm-title="Apply the promotion?">
            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
            <button class="btn btn-primary" <?= $totals['pending'] === 0 ? 'disabled' : '' ?>><span data-label>Apply <?= (int) $totals['pending'] ?> decision(s)</span></button>
        </form>
    </section>

    <?php if ($totals['applied'] > 0): ?>
        <section class="card mt-6 p-5">
            <h2 class="card-title">Applied</h2>
            <p class="mt-1 text-sm text-muted"><?= (int) $totals['applied'] ?> promotion(s) are applied for <?= e($session['name']) ?>. If you made a mistake you can reverse them while the year is still open.</p>
            <form method="post" action="<?= e(url('/school/promotion/undo')) ?>" class="mt-4" data-submit-once
                  data-confirm="Every applied student goes back to their old class and the decisions become drafts again." data-confirm-title="Undo the applied promotion?">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                <button class="btn btn-secondary"><span data-label>Undo applied promotion</span></button>
            </form>
        </section>
    <?php endif; ?>

    <p class="mt-6 text-sm text-muted">When everyone is decided and applied, <a class="font-semibold text-brand underline" href="<?= e(url('/school/academic/rollover')) ?>">end the school year</a> to start the next one.</p>
<?php endif; ?>
