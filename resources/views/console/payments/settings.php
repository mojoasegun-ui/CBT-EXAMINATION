<?php
declare(strict_types=1);
/** Owner Console > Payments > Bank details. @var array $bank @var array $errors @var array $old */
$v = static fn (string $k): string => (string) ($old[$k] ?? $bank[$k] ?? '');
?>
<a href="<?= e(url('/console/payments')) ?>" class="inline-flex items-center gap-1.5 text-sm font-medium text-muted hover:text-ink"><?= icon('arrow-left', 'h-4 w-4') ?>Payments</a>
<h1 class="mt-3 font-display text-[26px] font-semibold text-ink sm:text-[30px]">Bank details</h1>
<p class="mt-1 max-w-2xl text-sm text-muted">Schools see these on their billing page and transfer to this account. Use an account you can check easily, so you can confirm payments quickly.</p>
<form method="post" action="<?= e(url('/console/payments/settings')) ?>" class="card card-body mt-6 max-w-2xl space-y-4" data-submit-once>
    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
    <div class="grid gap-4 sm:grid-cols-2">
        <?= field('bank', 'Bank', $v('bank'), $errors, ['placeholder' => 'e.g. OPay', 'attrs' => ' maxlength="60"']) ?>
        <?= field('number', 'Account number', $v('number'), $errors, ['placeholder' => '10 digits', 'attrs' => ' inputmode="numeric" maxlength="14"']) ?>
    </div>
    <?= field('name', 'Account name', $v('name'), $errors, ['placeholder' => 'Exactly as the bank shows it', 'attrs' => ' maxlength="100"']) ?>
    <?= field('note', 'Note for schools (optional)', $v('note'), $errors, ['placeholder' => 'e.g. Payments are confirmed within 24 hours on working days', 'attrs' => ' maxlength="200"']) ?>
    <div class="flex justify-end"><button class="btn btn-primary"><?= icon('check') ?><span data-label>Save bank details</span></button></div>
</form>
