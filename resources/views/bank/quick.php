<?php
declare(strict_types=1);
/**
 * Add many questions at once (up to $max): subject and details once at the top, then a card per question with options A–D;
 * tapping a letter marks the correct option. Works without JavaScript (all cards show); bank-quick.js adds the speed-ups:
 * 5 cards to start, "add 5 more", Enter to move on, live "ready" count, and the next card opening as you finish one.
 * @var list<string> $subjectList @var string $area @var bool $canPublish @var int $max @var array $errors @var array $old
 */
use ExamCore\Models\BankQuestion as B;

$base = '/' . $area . '/bank';
$o = static fn (string $k, string $d = ''): string => (string) ($old[$k] ?? $d);
$rows = is_array($old['q'] ?? null) ? $old['q'] : [];
$subject = $o('subject', (string) ($_GET['subject'] ?? ''));
$filled = 0;
foreach ($rows as $r) {
    $filled += is_array($r) && trim((string) ($r['body'] ?? '')) !== '' ? 1 : 0;
}
$show = max(5, (int) (ceil(($filled + 1) / 5) * 5)); // after a failed save, show every card that had text
?>
<a href="<?= e(url($base)) ?>" class="inline-flex items-center gap-1.5 text-sm font-medium text-muted hover:text-ink"><?= icon('arrow-left', 'h-4 w-4') ?>Question bank</a>
<div class="mt-3 flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
    <div><h1 class="font-display text-[26px] font-semibold text-ink sm:text-[30px]">Add many questions</h1>
        <p class="mt-1 max-w-2xl text-sm text-muted">Up to <?= (int) $max ?> at a time. Type the question and its options, then <b class="text-ink">tap the letter of the correct answer</b>. Press Enter to jump to the next box.</p></div>
    <a class="btn btn-ghost btn-sm" href="<?= e(url($base . '/import?tab=paste')) ?>"><?= icon('sparkles', 'h-4 w-4') ?>Paste from ChatGPT or Word instead</a>
</div>

<?php if ($errors !== []): ?>
    <div class="mt-4 rounded-2xl bg-red-50 p-4 text-sm text-red-800 dark:bg-red-950/30 dark:text-red-200" role="alert">
        <ul class="list-disc space-y-0.5 pl-5"><?php foreach (array_slice($errors, 0, 10) as $msg): ?><li><?= e((string) $msg) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<form method="post" action="<?= e(url($base . '/quick')) ?>" class="mt-5 space-y-4 pb-28" data-quick-form data-submit-once novalidate>
    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

    <section class="card card-body">
        <p class="eyebrow">For all the questions below</p>
        <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <label class="block"><span class="label">Subject</span>
                <select class="select <?= isset($errors['subject']) ? 'input-error' : '' ?>" name="subject" required>
                    <option value="">Choose a subject</option>
                    <?php foreach ($subjectList as $s): ?><option value="<?= e($s) ?>" <?= $subject === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
                </select></label>
            <label class="block"><span class="label">Topic <span class="label-hint">· optional</span></span>
                <input class="input" name="topic" maxlength="120" value="<?= e($o('topic', (string) ($_GET['topic'] ?? ''))) ?>" placeholder="e.g. Algebra"></label>
            <label class="block"><span class="label">Class level</span>
                <select class="select" name="level"><?php foreach (B::LEVELS as $k => $l): ?><option value="<?= e($k) ?>" <?= $o('level', 'any') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
            <label class="block"><span class="label">Difficulty</span>
                <select class="select" name="difficulty"><?php foreach (B::DIFFICULTIES as $k => $l): ?><option value="<?= e($k) ?>" <?= $o('difficulty', 'medium') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
        </div>
    </section>

    <ol class="qk-list" data-quick-list>
        <?php for ($i = 0; $i < $max; $i++): $r = is_array($rows[$i] ?? null) ? $rows[$i] : []; $v = static fn (string $k): string => (string) ($r[$k] ?? ''); $bad = isset($errors['q' . $i]); $answer = strtoupper($v('answer')); ?>
            <li class="qk-card <?= $bad ? 'is-bad' : '' ?>" data-quick-card <?= $i >= $show ? 'data-later' : '' ?>>
                <div class="qk-head"><span class="qk-n"><?= $i + 1 ?></span><span class="qk-state" data-quick-state><?= $bad ? e(preg_replace('/^Question \d+: /', '', (string) $errors['q' . $i])) : '' ?></span></div>
                <label class="block"><span class="sr-only">Question <?= $i + 1 ?></span>
                    <textarea class="textarea qk-body" name="q[<?= $i ?>][body]" rows="2" maxlength="5000" placeholder="Type question <?= $i + 1 ?>…" data-quick-input><?= e($v('body')) ?></textarea></label>
                <fieldset class="qk-options">
                    <legend class="sr-only">Options for question <?= $i + 1 ?>. Choose the correct one.</legend>
                    <?php foreach (['a', 'b', 'c', 'd'] as $L): $U = strtoupper($L); ?>
                        <div class="qk-opt">
                            <label class="qk-letter" title="Mark <?= $U ?> as the correct answer"><input type="radio" name="q[<?= $i ?>][answer]" value="<?= $U ?>" <?= $answer === $U ? 'checked' : '' ?>><span><?= $U ?></span></label>
                            <input class="input" name="q[<?= $i ?>][<?= $L ?>]" value="<?= e($v($L)) ?>" maxlength="1000" placeholder="Option <?= $U ?><?= $L === 'c' || $L === 'd' ? ' (optional)' : '' ?>" aria-label="Question <?= $i + 1 ?> option <?= $U ?>" data-quick-input>
                        </div>
                    <?php endforeach; ?>
                </fieldset>
            </li>
        <?php endfor; ?>
    </ol>
    <button type="button" class="btn btn-secondary w-full sm:w-auto" data-quick-more hidden><?= icon('plus') ?>Add 5 more questions</button>

    <div class="ak-save">
        <p class="ak-save__note" data-quick-summary>Fill in a question, its options and tap the correct letter.</p>
        <?php if ($canPublish): ?>
            <button class="btn btn-secondary" name="intent" value="draft">Save as drafts</button>
            <button class="btn btn-primary btn-lg" name="intent" value="publish"><?= icon('check') ?><span data-label>Save &amp; publish</span></button>
        <?php else: ?>
            <button class="btn btn-secondary" name="intent" value="draft">Save as drafts</button>
            <button class="btn btn-primary btn-lg" name="intent" value="publish"><?= icon('check') ?><span data-label>Save &amp; send for review</span></button>
        <?php endif; ?>
    </div>
</form>
<script defer src="<?= e(asset('js/bank-quick.js')) ?>"></script>
