<?php
declare(strict_types=1);
/** @var list<string> $subjectList @var array|null $result @var string $area @var bool $canReview @var string $pasteText @var string $tab @var string $subject */
use ExamCore\Models\BankQuestion as B;

$base = '/' . $area . '/bank';
$statusOptions = ['draft' => 'Drafts', 'review' => 'Sent for review'] + (!empty($canPublish) ? ['published' => 'Published'] : []);
$prompt = "Read every objective question in this photo (or text). Give me a table with these columns: Question, Option A, Option B, Option C, Option D, Answer (just the letter), Explanation. If the correct answer is not printed, write ? in the Answer column instead of guessing.";
$tabLink = static fn (string $t, string $label, string $ic) => '<a class="tab inline-flex items-center gap-2" href="' . e(url($base . '/import' . ($t === 'paste' ? '?tab=paste' : ''))) . '"' . ($tab === $t ? ' aria-current="page"' : '') . '>' . icon($ic, 'h-4 w-4') . e($label) . '</a>';
?>
<a href="<?= e(url($base)) ?>" class="inline-flex items-center gap-1.5 text-sm font-medium text-muted hover:text-ink"><?= icon('arrow-left', 'h-4 w-4') ?>Question bank</a>
<h1 class="mt-3 font-display text-[30px] font-semibold text-ink">Import questions</h1>
<p class="mt-1 max-w-2xl text-sm text-muted">Every question is checked; duplicates already in the bank are skipped automatically. Up to <?= number_format(\ExamCore\Services\QuestionBankService::MAX_IMPORT) ?> questions at a time.</p>

<nav class="tabs mt-5 max-w-full" aria-label="How to import">
    <?= $tabLink('file', 'Upload a file', 'upload') ?>
    <?= $tabLink('paste', 'Paste text (ChatGPT, Word…)', 'copy') ?>
</nav>

<div class="mt-6 grid gap-6 lg:grid-cols-3">
<?php if ($tab === 'paste'): ?>
    <form method="post" action="<?= e(url($base . '/import')) ?>" class="card lg:col-span-2" data-submit-once>
        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="mode" value="paste">
        <div class="space-y-5 p-6">
            <label class="block"><span class="label">Paste your questions</span>
                <textarea class="textarea min-h-[16rem] font-mono text-[13px] leading-relaxed" name="paste" rows="12" spellcheck="false" required
                          placeholder="Paste the table ChatGPT gave you, or questions like:&#10;&#10;1. What is 2 + 2?&#10;A. 3   B. 4   C. 5   D. 6&#10;Answer: B"><?= e($pasteText) ?></textarea></label>
            <div class="grid gap-4 sm:grid-cols-3">
                <?= field('subject', 'Subject', $subject, [], ['type' => 'select', 'empty' => 'Use the Subject column', 'options' => array_combine($subjectList, $subjectList), 'hint' => 'choose it if your text has no Subject column']) ?>
                <?= field('status', 'Import as', 'review', [], ['type' => 'select', 'options' => $statusOptions]) ?>
                <?= field('source', 'Source', 'teacher', [], ['type' => 'select', 'options' => B::SOURCES]) ?>
            </div>
            <div class="flex justify-end"><button class="btn btn-primary btn-lg"><?= icon('upload') ?><span data-label>Import pasted questions</span></button></div>
        </div>
    </form>
    <aside class="card card-body space-y-3 text-sm text-muted">
        <p class="eyebrow">Using ChatGPT</p>
        <ol class="list-decimal space-y-1.5 pl-5">
            <li>In ChatGPT, attach a photo of the question paper.</li>
            <li>Paste this request and send it:</li>
        </ol>
        <div class="rounded-2xl bg-soft p-3 text-[13px] leading-relaxed text-ink"><?= e($prompt) ?></div>
        <button type="button" class="btn btn-secondary btn-sm" data-copy="<?= e($prompt) ?>"><?= icon('copy') ?>Copy the request</button>
        <ol class="list-decimal space-y-1.5 pl-5" start="3">
            <li><b class="text-ink">Check the table against the paper</b> and fill in every “?” yourself. AI can misread or guess.</li>
            <li>Copy the table, paste it here and press Import.</li>
        </ol>
        <p>Numbered questions also work: <span class="font-mono text-ink">1. …</span>, options <span class="font-mono text-ink">A. … B. …</span> and <span class="font-mono text-ink">Answer: C</span>.</p>
    </aside>
<?php else: ?>
    <form method="post" action="<?= e(url($base . '/import')) ?>" enctype="multipart/form-data" class="card lg:col-span-2" data-submit-once>
        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
        <div class="space-y-5 p-6">
            <label class="group flex cursor-pointer flex-col items-center justify-center rounded-[28px] border-2 border-dashed border-line bg-soft px-6 py-12 text-center transition hover:border-brand/50" data-dropzone>
                <span class="icon-tile h-14 w-14 rounded-3xl"><?= icon('upload', 'h-6 w-6') ?></span>
                <span class="mt-4 font-display text-lg font-semibold text-ink" data-dropzone-label>Drop your Excel or CSV file here</span>
                <span class="mt-1 text-sm text-muted">or tap to choose · .xlsx or .csv</span>
                <input type="file" name="file" accept=".xlsx,.csv" class="sr-only" required data-dropzone-input>
            </label>
            <div class="grid gap-4 sm:grid-cols-3">
                <?= field('subject', 'Default subject', $subject, [], ['type' => 'select', 'empty' => 'Use the Subject column', 'options' => array_combine($subjectList, $subjectList)]) ?>
                <?= field('status', 'Import as', 'review', [], ['type' => 'select', 'options' => $statusOptions]) ?>
                <?= field('source', 'Source', 'teacher', [], ['type' => 'select', 'options' => B::SOURCES]) ?>
            </div>
            <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
                <a href="<?= e(url($base . '/import/template')) ?>" class="btn btn-ghost"><?= icon('download') ?>Download Excel template</a>
                <button class="btn btn-primary btn-lg"><?= icon('upload') ?><span data-label>Import questions</span></button>
            </div>
        </div>
    </form>
    <aside class="card card-body space-y-3 text-sm text-muted">
        <p class="eyebrow">Columns</p>
        <p><span class="font-semibold text-ink">Question, Option A, Option B, Answer</span> are required. Option C–E, Explanation, Subject, Topic, Difficulty (easy/medium/hard), Level (jss/ss/primary), Exam Body, Year and Marks are optional.</p>
        <p>Answer is the letter (A–E). Write powers as <span class="font-mono text-ink">x^2</span> and subscripts as <span class="font-mono text-ink">H_2O</span>.</p>
        <p>Only “Past question (licensed)” should be used for real WAEC/NECO/JAMB papers you have the right to use.</p>
    </aside>
<?php endif; ?>
</div>
<?php if (is_array($result) && $result['errors'] !== []): $unit = !empty($result['pasted']) ? 'Question' : 'Row'; ?>
    <section class="card mt-6 overflow-hidden">
        <div class="card-header"><div><p class="eyebrow text-red-600 dark:text-red-400">Needs fixing</p><h2 class="card-title mt-1"><?= count($result['errors']) ?> <?= strtolower($unit) ?>(s) were not imported</h2></div></div>
        <ul class="max-h-96 divide-y divide-line overflow-y-auto">
            <?php foreach (array_slice($result['errors'], 0, 300) as $error): ?>
                <li class="flex gap-4 px-6 py-3"><span class="w-20 shrink-0 text-xs font-semibold tabular-nums text-subtle"><?= $unit ?> <?= (int) $error['row'] ?></span>
                    <ul class="text-xs text-red-600 dark:text-red-400"><?php foreach ($error['messages'] as $m): ?><li><?= e($m) ?></li><?php endforeach; ?></ul></li>
            <?php endforeach; ?>
        </ul>
        <?php if (!empty($result['pasted'])): ?><p class="border-t border-line px-6 py-3 text-xs text-muted">Your text is still in the box above: fix those questions and import again. Questions already imported are skipped as duplicates.</p><?php endif; ?>
    </section>
<?php endif; ?>
