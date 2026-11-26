<?php
declare(strict_types=1);
/** @var list<array<string,mixed>> $sessions @var array{session:?array,term:?array} $current @var array $errors */
$nextYear = $sessions === [] ? (int) date('Y') - ((int) date('n') < 8 ? 1 : 0) : (int) substr((string) $sessions[0]['name'], 0, 4) + 1;
?>
<div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
    <div><p class="eyebrow">Academics</p><h1 class="mt-2 font-display text-[30px] font-semibold text-ink">Academic year</h1>
        <p class="mt-1 text-sm text-muted">Sessions and terms. Exams and results are filed under the current term.</p></div>
    <form method="post" action="<?= e(url('/school/academic/sessions')) ?>" class="flex items-end gap-2" data-submit-once>
        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
        <label><span class="label">New session starting</span>
            <select class="select" name="start_year"><?php for ($y = $nextYear - 2; $y <= $nextYear + 1; $y++): ?><option value="<?= $y ?>" <?= $y === $nextYear ? 'selected' : '' ?>><?= $y ?>/<?= $y + 1 ?></option><?php endfor; ?></select></label>
        <button class="btn btn-primary"><?= icon('plus') ?><span data-label>Create</span></button>
    </form>
</div>
<?= field_error($errors, 'start_year') ?>
<?php if ($current['session'] !== null): ?>
    <a href="<?= e(url('/school/academic/rollover')) ?>" class="btn btn-secondary mt-4"><?= icon('calendar') ?><span>End <?= e($current['session']['name']) ?> and start the next year</span></a>
<?php endif; ?>

<?php if ($current['term'] !== null): ?>
    <section class="bg-mesh mt-6 flex flex-col gap-4 overflow-hidden rounded-[28px] border border-line p-6 sm:flex-row sm:items-center">
        <span class="icon-tile h-14 w-14 rounded-3xl"><?= icon('calendar', 'h-6 w-6') ?></span>
        <div><p class="eyebrow">Current term</p><p class="mt-1 font-display text-2xl font-semibold text-ink"><?= e($current['term']['name']) ?> · <?= e($current['term']['session_name']) ?></p>
            <p class="text-sm text-muted"><?= e(local_date(($current['term']['starts_on'] ?? '') . ' 12:00:00', 'j M Y')) ?> – <?= e(local_date(($current['term']['ends_on'] ?? '') . ' 12:00:00', 'j M Y')) ?></p></div>
    </section>
<?php endif; ?>

<div class="mt-6 space-y-6">
    <?php foreach ($sessions as $session): ?>
        <section class="card overflow-hidden">
            <div class="card-header"><div class="flex items-center gap-3"><h2 class="card-title"><?= e($session['name']) ?> session</h2><?php if ($session['is_current']): ?><span class="badge badge-green badge-dot">Current</span><?php endif; ?></div></div>
            <div class="grid gap-px border-t border-line bg-line md:grid-cols-3">
                <?php foreach ($session['terms'] as $term):
                    $closed = ($term['status'] ?? '') === 'closed';
                    $earlier = ($current['term'] ?? null) !== null && [(string) $session['starts_on'], (int) $term['position']] < [(string) ($current['session']['starts_on'] ?? ''), (int) $current['term']['position']];
                    ?>
                    <div class="bg-card p-5 <?= $term['is_current'] ? 'bg-brand/[.03]' : '' ?>">
                        <div class="flex flex-wrap items-center justify-between gap-2"><p class="font-semibold text-ink"><?= e($term['name']) ?></p>
                            <div class="flex flex-wrap items-center gap-1.5">
                                <?php if ($closed): ?><span class="badge badge-gray" title="Results, comments and new exams are locked">Closed</span>
                                <?php elseif ($term['is_current']): ?><span class="badge badge-green badge-dot">Active</span>
                                <?php else: ?><span class="badge badge-blue">Planned</span><?php endif; ?>
                                <?php if ($term['is_current']): ?><span class="badge badge-brand">Current</span><?php endif; ?>
                                <?php if (!empty($term['frozen_at'])): ?><span class="badge badge-gray" title="Grading rules were saved on <?= e(local_date((string) $term['frozen_at'], 'j M Y')) ?>">Rules locked</span><?php endif; ?>
                            </div></div>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <?php if ($term['is_current'] && !$closed): ?>
                                <form method="post" action="<?= e(url('/school/academic/terms/' . $term['id'] . '/close')) ?>" data-confirm="Results, comments and new exams for this term will lock. You can reopen it later if you must." data-confirm-title="Close <?= e($term['name']) ?>?"><input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><button class="btn btn-secondary btn-sm">Close term</button></form>
                            <?php elseif ($term['is_current'] && $closed): ?>
                                <form method="post" action="<?= e(url('/school/academic/terms/' . $term['id'] . '/current')) ?>" data-confirm="This unlocks results and comments for the term. The change is recorded in the audit log." data-confirm-title="Reopen <?= e($term['name']) ?>?"><input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="confirm_reopen" value="1"><button class="btn btn-secondary btn-sm">Reopen term</button></form>
                            <?php else: ?>
                                <form method="post" action="<?= e(url('/school/academic/terms/' . $term['id'] . '/current')) ?>"<?php if ($closed || $earlier): ?> data-confirm="This is an earlier or closed term. Making it current reopens it and the term you are leaving goes back to planned. The change is recorded." data-confirm-title="Go back to <?= e($term['name']) ?>?"<?php endif; ?>><input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><?php if ($closed || $earlier): ?><input type="hidden" name="confirm_reopen" value="1"><?php endif; ?><button class="btn btn-secondary btn-sm"><?= $closed || $earlier ? 'Reopen as current' : 'Start this term' ?></button></form>
                            <?php endif; ?>
                        </div>
                        <form method="post" action="<?= e(url('/school/academic/terms/' . $term['id'])) ?>" class="mt-4 grid grid-cols-2 gap-2" data-submit-once>
                            <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                            <label class="text-xs text-muted">Starts<input class="input mt-1 py-2 text-sm" type="date" name="starts_on" value="<?= e($term['starts_on'] ?? '') ?>" <?= $closed ? 'disabled' : '' ?>></label>
                            <label class="text-xs text-muted">Ends<input class="input mt-1 py-2 text-sm" type="date" name="ends_on" value="<?= e($term['ends_on'] ?? '') ?>" <?= $closed ? 'disabled' : '' ?>></label>
                            <label class="col-span-2 text-xs text-muted">Next term begins<input class="input mt-1 py-2 text-sm" type="date" name="next_term_begins_on" value="<?= e($term['next_term_begins_on'] ?? '') ?>" <?= $closed ? 'disabled' : '' ?>></label>
                            <?php if (!$closed): ?><button class="btn btn-ghost btn-sm col-span-2 justify-self-end"><span data-label>Save dates</span></button><?php endif; ?>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
    <?php if ($sessions !== []): ?>
        <section class="card overflow-hidden" aria-labelledby="holidays-title">
            <div class="card-header"><h2 id="holidays-title" class="card-title">Holidays and breaks</h2></div>
            <form method="post" action="<?= e(url('/school/academic/holidays')) ?>" class="grid gap-3 border-t border-line p-5 sm:grid-cols-[1.4fr_1fr_1fr_auto] sm:items-end" data-submit-once>
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                <label><span class="label">Name</span><input class="input" type="text" name="name" maxlength="80" placeholder="e.g. Mid-term break" required></label>
                <label><span class="label">From</span><input class="input" type="date" name="starts_on" required></label>
                <label><span class="label">To</span><input class="input" type="date" name="ends_on"></label>
                <button class="btn btn-primary"><?= icon('plus') ?><span data-label>Add</span></button>
            </form>
            <?php if ($holidays === []): ?><p class="border-t border-line p-5 text-sm text-muted">No holidays added yet.</p><?php else: ?>
                <ul class="divide-y divide-line border-t border-line">
                    <?php foreach ($holidays as $h): ?>
                        <li class="flex items-center justify-between gap-3 px-5 py-3">
                            <div class="min-w-0"><p class="truncate font-semibold text-ink"><?= e($h['name']) ?></p><p class="text-sm text-muted"><?= e(local_date($h['starts_on'] . ' 12:00:00', 'j M Y')) ?><?= $h['ends_on'] !== $h['starts_on'] ? ' – ' . e(local_date($h['ends_on'] . ' 12:00:00', 'j M Y')) : '' ?></p></div>
                            <form method="post" action="<?= e(url('/school/academic/holidays/' . $h['id'] . '/delete')) ?>" data-confirm="Remove this holiday?" data-confirm-title="Remove holiday"><input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><button class="btn btn-ghost btn-sm text-red-600">Remove</button></form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    <?php endif; ?>
    <?php if ($sessions === []): ?><div class="card empty"><span class="icon-tile h-14 w-14 rounded-3xl"><?= icon('calendar', 'h-6 w-6') ?></span><p class="font-display text-xl font-semibold text-ink">No sessions yet</p><p class="text-sm text-muted">Create your current session above; its three terms are added automatically.</p></div><?php endif; ?>
</div>
