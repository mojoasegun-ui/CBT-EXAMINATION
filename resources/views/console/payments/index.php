<?php
declare(strict_types=1);
/** Owner Console > Payments. @var string $tab @var list<array> $payments @var array $revenue @var array $bank */
$naira = static fn (int $kobo): string => '₦' . number_format(intdiv($kobo, 100));
$date = static fn (?string $d): string => $d ? date('j M Y', strtotime($d)) : '—';
$badge = ['pending' => ['badge-amber', 'To confirm'], 'approved' => ['badge-green', 'Confirmed'], 'rejected' => ['badge-red', 'Not received']];
?>
<div class="bl-head">
    <div><p class="eyebrow">Platform</p><h1 class="font-display text-[26px] font-semibold text-ink sm:text-[30px]">Payments</h1>
        <p class="mt-1 text-sm text-muted">Check each transfer in your bank app, then confirm it. The school’s plan starts the moment you confirm.</p></div>
    <a class="btn btn-secondary btn-sm" href="<?= e(url('/console/payments/settings')) ?>"><?= icon('sliders', 'h-4 w-4') ?>Bank details</a>
</div>

<?php if ($bank['number'] === ''): ?>
    <div class="bl-alert bl-alert-amber"><?= icon('alert-circle', 'h-5 w-5') ?><div><b>Add your bank details first.</b> Schools cannot pay until they see where to send the money. <a class="font-semibold underline" href="<?= e(url('/console/payments/settings')) ?>">Add them now</a></div></div>
<?php endif; ?>

<div class="bl-kpis">
    <div class="bl-kpi bl-kpi-orange"><span>To confirm</span><b><?= (int) $revenue['pendingCount'] ?></b><small><?= e($naira((int) $revenue['pending'])) ?> reported</small></div>
    <div class="bl-kpi"><span>This month</span><b><?= e($naira((int) $revenue['month'])) ?></b><small>confirmed</small></div>
    <div class="bl-kpi"><span>This year</span><b><?= e($naira((int) $revenue['year'])) ?></b><small>confirmed</small></div>
    <div class="bl-kpi"><span>All time</span><b><?= e($naira((int) $revenue['total'])) ?></b><small>confirmed</small></div>
</div>

<nav class="re-tabs mt-6" aria-label="Payments">
    <a href="<?= e(url('/console/payments')) ?>" <?= $tab === 'pending' ? 'aria-current="page"' : '' ?>><?= icon('clock', 'h-4 w-4') ?>To confirm</a>
    <a href="<?= e(url('/console/payments?tab=all')) ?>" <?= $tab === 'all' ? 'aria-current="page"' : '' ?>><?= icon('list-checks', 'h-4 w-4') ?>All payments</a>
</nav>

<div class="mt-4 grid gap-3">
    <?php foreach ($payments as $p): [$cls, $label] = $badge[$p['status']]; ?>
        <article class="bl-card bl-pay">
            <div class="bl-pay-top">
                <div class="min-w-0"><p class="text-lg font-bold text-ink"><?= e($naira((int) $p['amount_kobo'])) ?> <span class="text-sm font-medium text-muted">· <?= e((string) $p['plan_name']) ?> · <?= number_format((int) $p['students']) ?> students</span></p>
                    <p class="truncate text-sm font-semibold text-ink"><?= e((string) $p['school_name']) ?></p></div>
                <span class="badge <?= $cls ?>"><?= $label ?></span>
            </div>
            <dl class="bl-pay-meta">
                <div><dt>Reference</dt><dd class="font-mono"><?= e((string) $p['reference']) ?></dd></div>
                <div><dt>Paid by</dt><dd><?= e((string) $p['payer_name']) ?></dd></div>
                <div><dt>Transfer date</dt><dd><?= e($date((string) $p['paid_on'])) ?></dd></div>
                <div><dt>Reported</dt><dd><?= e(time_ago((string) $p['submitted_at'])) ?></dd></div>
            </dl>
            <?php if ($p['note']): ?><p class="text-sm text-muted">“<?= e((string) $p['note']) ?>”</p><?php endif; ?>
            <?php if ($p['status'] === 'rejected' && $p['review_note']): ?><p class="text-sm text-red-600">Reason: <?= e((string) $p['review_note']) ?></p><?php endif; ?>
            <?php if ($p['status'] === 'approved'): ?><p class="text-sm text-emerald-700">Active <?= e($date((string) $p['period_start'])) ?> – <?= e($date((string) $p['period_end'])) ?></p><?php endif; ?>
            <div class="bl-pay-actions">
                <?php if ($p['proof_path']): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('/console/payments/' . (int) $p['id'] . '/proof')) ?>" target="_blank" rel="noopener"><?= icon('eye', 'h-4 w-4') ?>Receipt picture</a><?php endif; ?>
                <?php if ($p['status'] === 'pending'): ?>
                    <form method="post" action="<?= e(url('/console/payments/' . (int) $p['id'] . '/reject')) ?>" class="bl-reject" data-submit-once>
                        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                        <input class="input" name="reason" maxlength="255" required placeholder="Why? e.g. not in our account" aria-label="Reason it was not received">
                        <button class="btn btn-secondary btn-sm">Not received</button>
                    </form>
                    <form method="post" action="<?= e(url('/console/payments/' . (int) $p['id'] . '/approve')) ?>" data-submit-once data-confirm="Only confirm after you have seen <?= e($naira((int) $p['amount_kobo'])) ?> (ref <?= e((string) $p['reference']) ?>) in your bank account." data-confirm-ok="Confirm payment">
                        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                        <button class="btn btn-primary btn-sm"><?= icon('check') ?><span data-label>Confirm payment</span></button>
                    </form>
                <?php endif; ?>
            </div>
        </article>
    <?php endforeach; ?>
    <?php if ($payments === []): ?>
        <div class="card empty"><span class="icon-tile h-14 w-14 rounded-3xl"><?= icon('check-circle', 'h-6 w-6') ?></span><p class="font-display text-xl font-semibold text-ink"><?= $tab === 'pending' ? 'Nothing to confirm' : 'No payments yet' ?></p><p class="text-sm text-muted">You get a notification as soon as a school reports a payment.</p></div>
    <?php endif; ?>
</div>
