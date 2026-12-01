<?php
declare(strict_types=1);
/** Paper exam hub. @var array $exam @var array $versions @var list<array> $roster @var int $scanned @var bool $locked @var list<string> $theory @var string $classes */
$base = '/school/exams/' . $exam['id'] . '/paper';
$total = count($roster);
$theoryMax = (int) $exam['settings']['theory_max'];
$questions = count(reset($versions) ?: []);
$pct = $total ? (int) round($scanned * 100 / $total) : 0;
$keyOnly = \ExamCore\Services\AnswerKeyService::isKeyOnly($exam);
$steps = $keyOnly ? [
    ['1', 'Your answer key', 'You gave the class your own printed question paper. Check or correct the answers for ' . (count($versions) > 1 ? 'Papers ' . implode(', ', array_keys($versions)) : 'Paper A') . ' here, even after scanning.', 'key', url('/school/exams/' . $exam['id'] . '/answer-key'), 'Edit answer key'],
    ['2', 'Print the answer sheets', 'One per student with their name and QR code.' . (count($versions) > 1 ? ' Papers alternate ' . implode(', ', array_keys($versions)) . ' down the class list; give each student the matching question paper.' : ''), 'list-checks', url($base . '/sheets'), 'Print sheets'],
    ['3', 'Marking scheme', 'The answer key for each paper version, ready to print (keep it confidential).', 'file-text', url($base . '/key'), 'Open key'],
    ['4', 'Scan the shaded sheets', 'Use the school phone: snap each sheet, check, save. Works without data; saves when online.', 'scan-face', url($base . '/scan'), 'Start scanning'],
] : [
    ['1', 'Print the question paper', count($versions) > 1 ? 'Papers ' . implode(', ', array_keys($versions)) . ' have the same questions in a different order.' : 'One version (Paper A).', 'file-text', url($base . '/print?version=all'), 'Print papers'],
    ['2', 'Print the answer sheets', 'One per student with their name and QR code. Papers alternate A, B… down the class list.', 'list-checks', url($base . '/sheets'), 'Print sheets'],
    ['3', 'Marking scheme', 'Answer key for each version (keep it confidential).', 'key', url($base . '/key'), 'Open key'],
    ['4', 'Scan the shaded sheets', 'Use the school phone: snap each sheet, check, save. Works without data; saves when online.', 'scan-face', url($base . '/scan'), 'Start scanning'],
];
if ($theoryMax > 0) {
    $steps[] = ['5', 'Enter theory scores', 'Type each student\'s theory mark (out of ' . $theoryMax . '), or shade it on their sheet before scanning.', 'sliders', url($base . '/theory'), 'Enter scores'];
}
?>
<a href="<?= e(url('/school/exams/' . $exam['id'])) ?>" class="inline-flex items-center gap-1.5 text-sm font-medium text-muted hover:text-ink"><?= icon('arrow-left', 'h-4 w-4') ?><?= e($exam['title']) ?></a>
<div class="mt-3 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
    <div><p class="eyebrow">Paper exam</p><h1 class="mt-2 font-display text-[30px] font-semibold text-ink"><?= e($exam['title']) ?></h1>
        <p class="mt-1 text-sm text-muted"><?= $questions ?> objective questions<?= $theory ? ' · ' . count($theory) . ' theory questions' : '' ?><?= $theoryMax ? ' (' . $theoryMax . ' marks)' : '' ?> · <?= e($classes) ?></p></div>
    <a class="btn btn-secondary" href="<?= e(url('/school/exams/' . $exam['id'] . '/results')) ?>"><?= icon('chart') ?>Results</a>
</div>

<section class="card mt-6 p-6">
    <div class="flex items-center justify-between text-sm"><span class="font-semibold text-ink">Sheets scanned</span><span class="tabular-nums text-muted"><?= $scanned ?> of <?= $total ?></span></div>
    <div class="mt-2 h-2.5 overflow-hidden rounded-full bg-soft"><span class="block h-full rounded-full bg-signature" data-width="<?= $pct ?>"></span></div>
</section>

<div class="mt-6 grid gap-4 md:grid-cols-2" data-stagger>
    <?php foreach ($steps as [$n, $title, $text, $ic, $href, $cta]): ?>
        <article class="card flex gap-4 p-6">
            <span class="icon-tile"><?= icon($ic) ?></span>
            <div class="min-w-0 flex-1">
                <p class="eyebrow">Step <?= $n ?></p>
                <h2 class="mt-1 font-display text-lg font-semibold text-ink"><?= e($title) ?></h2>
                <p class="mt-1 text-sm text-muted"><?= e($text) ?></p>
                <a class="btn <?= $n === '4' ? 'btn-primary' : 'btn-secondary' ?> btn-sm mt-4" href="<?= e($href) ?>"><?= e($cta) ?></a>
            </div>
        </article>
    <?php endforeach; ?>
</div>

<?php if (!empty($printLinks)):
    $copies = max(1, $total);
    $parts = [];
    if ($printLinks['q'] !== null) {
        $parts[] = 'the question paper';
    }
    $parts[] = $total . ' answer sheets (one per student, names printed)';
    $msg = 'Hello, please print ' . $copies . ' copies of ' . implode(' and ', $parts) . ' for "' . $exam['title'] . '" (' . $classes . ').';
    if ($printLinks['q'] !== null) {
        $msg .= "\n\nQuestion paper: " . $printLinks['q'];
    }
    $msg .= "\nAnswer sheets: " . $printLinks['s'] . "\n\nPrint on A4, one page per side. Thank you.";
?>
<section class="ps-card" data-print-share data-total="<?= $total ?>">
    <div class="ps-head">
        <span class="ps-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm5.4 14.2c-.2.6-1.3 1.2-1.8 1.3-.5.1-1 .1-3.3-.8-2.8-1.1-4.6-3.9-4.7-4.1-.1-.2-1.1-1.5-1.1-2.9s.7-2.1 1-2.4c.3-.3.6-.3.8-.3h.6c.2 0 .4 0 .6.5l.8 2c.1.2.1.4 0 .6l-.4.6-.4.5c-.1.2-.3.3-.1.6.2.3.8 1.4 1.8 2.2 1.2 1.1 2.2 1.4 2.5 1.6.3.1.5.1.7-.1l.9-1.1c.2-.3.4-.2.7-.1l2.1 1c.3.1.5.2.5.3.1.1.1.7-.1 1.4Z"/></svg></span>
        <div><p class="eyebrow">No printer? No laptop?</p><h2 class="font-display text-lg font-semibold text-ink">Send it to the print shop</h2>
            <p class="mt-1 text-sm text-muted">Share a link on WhatsApp. The print shop opens it on their computer and prints; no account needed. Links stop working after <?= \ExamCore\Services\PrintLink::DAYS ?> days and never include the answers.</p></div>
    </div>
    <label class="ps-copies"><span>Copies</span>
        <input class="input" type="number" min="1" max="2000" inputmode="numeric" value="<?= $copies ?>" data-ps-copies aria-label="Number of copies"></label>
    <textarea class="sr-only" data-ps-template aria-hidden="true" tabindex="-1"><?= e($msg) ?></textarea>
    <div class="ps-actions">
        <a class="btn ps-wa" href="https://wa.me/?text=<?= e(rawurlencode($msg)) ?>" target="_blank" rel="noopener" data-ps-wa><svg viewBox="0 0 24 24" class="h-5 w-5" aria-hidden="true"><path fill="currentColor" d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Z"/></svg>Send on WhatsApp</a>
        <button type="button" class="btn btn-secondary" data-copy="<?= e($msg) ?>" data-ps-copy><?= icon('copy', 'h-4 w-4') ?>Copy message</button>
        <?php if ($printLinks['q'] !== null): ?><a class="btn btn-ghost" href="<?= e($printLinks['q']) ?>" target="_blank" rel="noopener"><?= icon('eye', 'h-4 w-4') ?>Preview</a><?php endif; ?>
    </div>
</section>
<script nonce="<?= e($cspNonce) ?>">
(() => {
    const box = document.querySelector("[data-print-share]");
    if (!box) return;
    const input = box.querySelector("[data-ps-copies]"), template = box.querySelector("[data-ps-template]").value;
    const first = template.match(/print (\d+) copies/);
    const update = () => {
        const n = Math.max(1, Math.min(2000, parseInt(input.value, 10) || 1));
        const msg = first ? template.replace(first[0], "print " + n + " copies") : template;
        box.querySelector("[data-ps-wa]").href = "https://wa.me/?text=" + encodeURIComponent(msg);
        box.querySelector("[data-ps-copy]").dataset.copy = msg;
    };
    input.addEventListener("input", update);
})();
</script>
<?php endif; ?>

<?php if ($keyOnly): ?>
    <p class="mt-6 flex items-start gap-2 rounded-2xl bg-soft p-4 text-sm text-muted"><?= icon('info', 'mt-0.5 h-4 w-4 shrink-0') ?><span>Found a mistake in the key after scanning? Correct it on the answer-key page: every scanned sheet is re-marked automatically, keeping what each student shaded.</span></p>
<?php elseif (!$locked): ?>
    <form method="post" action="<?= e(url($base . '/regenerate')) ?>" class="mt-6 flex items-center justify-between gap-4 rounded-2xl border border-line p-4 text-sm" data-confirm="Papers already printed will no longer match. Only do this before printing." data-confirm-ok="Create new order">
        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
        <span class="text-muted">Changed questions in the bank or want a fresh order? You can recreate the papers until the first sheet is scanned.</span>
        <button class="btn btn-ghost btn-sm shrink-0"><?= icon('refresh') ?>Recreate papers</button>
    </form>
<?php else: ?>
    <p class="mt-6 text-sm text-muted"><?= icon('lock', 'mr-1 inline h-4 w-4') ?>Papers are locked because sheets have been scanned.</p>
<?php endif; ?>
