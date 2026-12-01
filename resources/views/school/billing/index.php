<?php
declare(strict_types=1);
/**
 * Plan & billing (school admin). Where the plan stands, choose a plan, transfer to the platform's account with the
 * reference, then "I have paid" (with an optional receipt picture). Payment history with receipts.
 * @var array $school @var array $state @var int $students @var int $billable @var list<array> $plans @var array|null $chosen
 * @var array{0:string,1:string} $period @var string $reference @var array $bank @var array|null $pending @var list<array> $history
 * @var int $minStudents @var array $errors @var array $old
 */
$naira = static fn (int $kobo): string => '₦' . number_format(intdiv($kobo, 100));
$date = static fn (?string $d): string => $d ? date('j M Y', strtotime($d)) : '—';
$due = $chosen !== null ? (int) $chosen['price_per_student_kobo'] * $billable : 0;
$bankReady = $bank['number'] !== '' && $bank['name'] !== '';
$tone = ['trial' => 'bl-tone-blue', 'active' => 'bl-tone-green', 'managed' => 'bl-tone-green', 'due' => 'bl-tone-amber', 'locked' => 'bl-tone-red'][$state['state']] ?? 'bl-tone-blue';
$statusBadge = ['pending' => ['badge-amber', 'Waiting for confirmation'], 'approved' => ['badge-green', 'Confirmed'], 'rejected' => ['badge-red', 'Not received']];
$o = static fn (string $k, string $d = ''): string => (string) ($old[$k] ?? $d);
?>
<div class="bl-head">
    <div><p class="eyebrow">School</p><h1 class="font-display text-[26px] font-semibold text-ink sm:text-[30px]">Plan &amp; billing</h1>
        <p class="mt-1 text-sm text-muted">Your plan, what to pay, and your payment history.</p></div>
    <a class="btn btn-ghost btn-sm" href="<?= e(url('/pricing')) ?>" target="_blank" rel="noopener"><?= icon('external', 'h-4 w-4') ?>Compare plans</a>
</div>

<?php if ($state['state'] === 'locked'): ?>
    <div class="bl-alert bl-alert-red" role="alert"><?= icon('alert-circle', 'h-5 w-5') ?><div><b>Your school is paused.</b> Students and teachers cannot sign in until your payment is confirmed. Pay below; access comes back as soon as we confirm it, usually within a few hours.</div></div>
<?php elseif ($state['state'] === 'due'): ?>
    <div class="bl-alert bl-alert-amber" role="status"><?= icon('clock', 'h-5 w-5') ?><div><b>Payment due.</b> Your plan ended on <?= e($date($state['ends'])) ?>. Everything keeps working until <b><?= e($date($state['graceEnds'])) ?></b>; pay before then to avoid a pause.</div></div>
<?php endif; ?>

<section class="bl-status <?= $tone ?>">
    <div class="bl-status-main">
        <span class="bl-status-label"><?= e($state['label']) ?></span>
        <h2><?= e((string) ($school['plan_name'] ?? 'No plan')) ?></h2>
        <p><?php if ($state['state'] === 'trial'): ?>Free until <b><?= e($date($state['ends'])) ?></b><?php elseif (in_array($state['state'], ['active'], true)): ?>Paid until <b><?= e($date($state['ends'])) ?></b><?php elseif ($state['state'] === 'managed'): ?>Managed by <?= e($appName) ?><?php else: ?>Ended <?= e($date($state['ends'])) ?><?php endif; ?></p>
    </div>
    <div class="bl-status-stats">
        <?php if ($state['days'] !== null && $state['days'] >= 0): ?><div><b><?= (int) $state['days'] ?></b><span>day<?= $state['days'] === 1 ? '' : 's' ?> left</span></div><?php endif; ?>
        <div><b><?= number_format($students) ?></b><span>active students</span></div>
    </div>
</section>

<?php if ($pending !== null): ?>
    <section class="bl-card bl-pending">
        <span class="bl-pulse" aria-hidden="true"></span>
        <div><p class="font-semibold text-ink">Payment waiting for confirmation</p>
            <p class="text-sm text-muted"><?= e($naira((int) $pending['amount_kobo'])) ?> for the <?= e((string) $pending['plan_name']) ?> plan · ref <b class="font-mono"><?= e((string) $pending['reference']) ?></b> · reported <?= e(time_ago((string) $pending['submitted_at'])) ?>. You will get a notification as soon as it is confirmed.</p></div>
    </section>
<?php elseif ($plans !== []): ?>
    <section class="bl-card">
        <h2 class="bl-step"><span>1</span>Choose your plan</h2>
        <div class="bl-plans">
            <?php foreach ($plans as $p): $on = $chosen !== null && (int) $p['id'] === (int) $chosen['id']; $total = (int) $p['price_per_student_kobo'] * $billable; $over = $p['max_students'] !== null && $students > (int) $p['max_students']; ?>
                <a class="bl-plan <?= $on ? 'is-on' : '' ?> <?= $over ? 'is-over' : '' ?>" href="<?= e(url('/school/billing?plan=' . (int) $p['id'])) ?>" <?= $on ? 'aria-current="true"' : '' ?>>
                    <span class="bl-plan-name"><?= e((string) $p['name']) ?><?php if ($on): ?><?= icon('check-circle', 'h-5 w-5') ?><?php endif; ?></span>
                    <span class="bl-plan-rate"><?= e($naira((int) $p['price_per_student_kobo'])) ?> <small>per student / term</small></span>
                    <span class="bl-plan-total"><?= e($naira($total)) ?> <small>this term</small></span>
                    <?php if ($over): ?><span class="bl-plan-warn">Up to <?= number_format((int) $p['max_students']) ?> students</span><?php endif; ?>
                </a>
            <?php endforeach; ?>
        </div>
        <p class="mt-3 text-xs text-muted"><?= number_format($billable) ?> students × the plan price<?= $students < $minStudents ? ' (minimum ' . $minStudents . ' students)' : '' ?>. Covers <?= e($date($period[0])) ?> to <?= e($date($period[1])) ?>.</p>
    </section>

    <section class="bl-card">
        <h2 class="bl-step"><span>2</span>Make a bank transfer</h2>
        <?php if (!$bankReady): ?>
            <p class="rounded-2xl bg-amber-50 p-4 text-sm text-amber-900 dark:bg-amber-950/30 dark:text-amber-200">Payment details are being set up. Please contact <?= e($appName) ?> support to pay.</p>
        <?php else: ?>
            <div class="bl-transfer">
                <div class="bl-amount"><span>Amount to pay</span><b><?= e($naira($due)) ?></b></div>
                <dl class="bl-bank">
                    <div><dt>Bank</dt><dd><?= e($bank['bank']) ?></dd></div>
                    <div><dt>Account number</dt><dd class="font-mono"><?= e($bank['number']) ?><button type="button" class="bl-copy" data-copy="<?= e($bank['number']) ?>" aria-label="Copy account number"><?= icon('copy', 'h-4 w-4') ?></button></dd></div>
                    <div><dt>Account name</dt><dd><?= e($bank['name']) ?></dd></div>
                    <div class="bl-ref"><dt>Write this in the transfer narration</dt><dd class="font-mono"><?= e($reference) ?><button type="button" class="bl-copy" data-copy="<?= e($reference) ?>" aria-label="Copy reference"><?= icon('copy', 'h-4 w-4') ?></button></dd></div>
                </dl>
                <?php if ($bank['note'] !== ''): ?><p class="mt-2 text-xs text-muted"><?= e($bank['note']) ?></p><?php endif; ?>
            </div>
        <?php endif; ?>
    </section>

    <?php if ($bankReady && $chosen !== null): ?>
    <form method="post" action="<?= e(url('/school/billing/pay')) ?>" enctype="multipart/form-data" class="bl-card" data-submit-once>
        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
        <input type="hidden" name="plan_id" value="<?= (int) $chosen['id'] ?>">
        <input type="hidden" name="reference" value="<?= e($reference) ?>">
        <h2 class="bl-step"><span>3</span>Tell us you have paid</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            <?= field('amount', 'Amount you transferred (₦)', $o('amount', (string) intdiv($due, 100)), $errors, ['attrs' => ' inputmode="numeric"']) ?>
            <?= field('paid_on', 'Date of the transfer', $o('paid_on', date('Y-m-d')), $errors, ['type' => 'date']) ?>
            <?= field('payer_name', 'Name on the account it came from', $o('payer_name', (string) ($user['name'] ?? '')), $errors, ['attrs' => ' maxlength="120"']) ?>
            <label class="block"><span class="label">Receipt picture <span class="label-hint">· optional, speeds things up</span></span>
                <input class="input" type="file" name="proof" accept="image/png,image/jpeg,image/webp"><?= field_error($errors, 'proof') ?></label>
        </div>
        <?= field('note', 'Note (optional)', $o('note'), $errors, ['attrs' => ' maxlength="255"', 'placeholder' => 'e.g. Paid by our bursar']) ?>
        <div class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <p class="text-xs text-muted">Your plan starts as soon as we confirm the money in our account.</p>
            <button class="btn btn-primary btn-lg"><?= icon('check') ?><span data-label>I have paid</span></button>
        </div>
    </form>
    <?php endif; ?>
<?php endif; ?>

<section class="bl-card">
    <h2 class="bl-step bl-step-plain">Payment history</h2>
    <?php if ($history === []): ?>
        <p class="text-sm text-muted">No payments yet.</p>
    <?php else: ?>
        <ul class="bl-history">
            <?php foreach ($history as $h): [$cls, $label] = $statusBadge[$h['status']]; ?>
                <li>
                    <div class="min-w-0"><p class="font-semibold text-ink"><?= e($naira((int) $h['amount_kobo'])) ?> · <?= e((string) $h['plan_name']) ?></p>
                        <p class="truncate text-xs text-muted"><?= e($date((string) $h['paid_on'])) ?> · <span class="font-mono"><?= e((string) $h['reference']) ?></span><?= $h['status'] === 'approved' && $h['period_end'] ? ' · until ' . e($date((string) $h['period_end'])) : '' ?></p>
                        <?php if ($h['status'] === 'rejected' && $h['review_note']): ?><p class="mt-1 text-xs text-red-600"><?= e((string) $h['review_note']) ?></p><?php endif; ?></div>
                    <div class="flex shrink-0 items-center gap-2"><span class="badge <?= $cls ?>"><?= $label ?></span><a class="btn btn-ghost btn-sm" href="<?= e(url('/school/billing/payments/' . (int) $h['id'])) ?>"><?= $h['status'] === 'approved' ? 'Receipt' : 'View' ?></a></div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
