<?php
declare(strict_types=1);
/** Printable receipt (confirmed) or payment slip (waiting / not received). @var array $pay @var array $school */
use ExamCore\Models\PlatformSettings;

$naira = static fn (int $kobo): string => '₦' . number_format(intdiv($kobo, 100));
$date = static fn (?string $d): string => $d ? date('j M Y', strtotime($d)) : '—';
$confirmed = $pay['status'] === 'approved';
?>
<article class="a4 bl-receipt">
    <header class="flex items-start justify-between gap-4 border-b-2 border-slate-800 pb-4">
        <div><p class="text-2xl font-extrabold text-slate-900"><?= e($appName) ?></p><p class="text-sm text-slate-600">By <?= e(PlatformSettings::COMPANY) ?></p></div>
        <div class="text-right"><p class="text-xl font-bold uppercase tracking-wide <?= $confirmed ? 'text-emerald-700' : 'text-amber-700' ?>"><?= $confirmed ? 'Receipt' : ($pay['status'] === 'rejected' ? 'Not received' : 'Awaiting confirmation') ?></p>
            <p class="font-mono text-sm text-slate-700"><?= e((string) $pay['reference']) ?></p></div>
    </header>
    <dl class="mt-6 grid grid-cols-2 gap-x-8 gap-y-3 text-sm">
        <div><dt class="rc-label">Received from</dt><dd class="font-semibold"><?= e((string) $school['name']) ?></dd></div>
        <div><dt class="rc-label">Paid by</dt><dd><?= e((string) $pay['payer_name']) ?></dd></div>
        <div><dt class="rc-label">Date of transfer</dt><dd><?= e($date((string) $pay['paid_on'])) ?></dd></div>
        <div><dt class="rc-label">Confirmed on</dt><dd><?= e($confirmed ? $date((string) $pay['reviewed_at']) : '—') ?></dd></div>
        <div><dt class="rc-label">Plan</dt><dd><?= e((string) $pay['plan_name']) ?> · <?= number_format((int) $pay['students']) ?> students</dd></div>
        <div><dt class="rc-label">Covers</dt><dd><?= $confirmed ? e($date((string) $pay['period_start']) . ' – ' . $date((string) $pay['period_end'])) : '—' ?></dd></div>
    </dl>
    <div class="mt-8 flex items-center justify-between rounded-xl border-2 border-slate-800 px-5 py-4">
        <span class="text-sm font-semibold uppercase tracking-wide text-slate-600">Amount</span><span class="text-3xl font-extrabold text-slate-900"><?= e($naira((int) $pay['amount_kobo'])) ?></span>
    </div>
    <?php if ($pay['status'] === 'rejected' && $pay['review_note']): ?><p class="mt-4 text-sm text-red-700">Reason: <?= e((string) $pay['review_note']) ?></p><?php endif; ?>
    <p class="mt-10 text-xs text-slate-500">This <?= $confirmed ? 'receipt confirms the payment above was received' : 'slip records a reported payment that has not been confirmed yet' ?>. Issued <?= e(date('j M Y')) ?>.</p>
</article>
