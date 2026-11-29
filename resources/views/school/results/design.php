<?php
declare(strict_types=1);
/**
 * Report card design: template, what the card shows, behaviour/skills lists, principal and signature.
 * @var array $settings @var array $traits @var array $sections @var string $template
 */
use ExamCore\Services\ReportDetailsService;

$switch = static fn (string $name, bool $on, string $iconName, string $title, string $help): string =>
    '<label class="rule-card"><input type="checkbox" class="sr-only" name="' . e($name) . '" value="1" ' . ($on ? 'checked' : '') . '>'
    . '<span class="rule-card__icon">' . icon($iconName, 'h-5 w-5') . '</span><span class="rule-card__body"><b>' . e($title) . '</b><small>' . e($help) . '</small></span>'
    . '<span class="rule-switch" aria-hidden="true"><span></span></span></label>';
$signature = (string) ($settings['signature_path'] ?? '');
?>
<a href="<?= e(url('/school/results')) ?>" class="inline-flex items-center gap-1.5 text-sm font-medium text-muted hover:text-ink"><?= icon('arrow-left', 'h-4 w-4') ?>Results</a>
<div class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
    <div><p class="eyebrow">Results</p><h1 class="mt-2 font-display text-[26px] font-semibold text-ink sm:text-[30px]">Report card design</h1>
        <p class="mt-1 max-w-2xl text-sm text-muted">Choose how your report cards look and what they show. Form teachers fill in attendance, ratings and comments under <a class="font-semibold text-brand hover:underline" href="<?= e(url('/school/class-report')) ?>">Class report entries</a>.</p></div>
</div>

<form method="post" action="<?= e(url('/school/results/design')) ?>" class="mt-6 space-y-6" data-submit-once>
    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

    <section class="card card-body space-y-4">
        <h2 class="ew-title"><span>1</span>Template</h2>
        <div class="grid gap-3 sm:grid-cols-3">
            <?php foreach (ReportDetailsService::TEMPLATES as $key => [$name, $help]): ?>
                <label class="rd-tpl rd-tpl--<?= e($key) ?>">
                    <input type="radio" class="sr-only" name="template" value="<?= e($key) ?>" <?= $chosenTemplate === $key ? 'checked' : '' ?>>
                    <span class="rd-tpl__paper" aria-hidden="true"><i class="rd-tpl__head"></i><i class="rd-tpl__pill"></i><i class="rd-tpl__rows"></i><i class="rd-tpl__boxes"></i></span>
                    <span class="rd-tpl__name"><b><?= e($name) ?></b><small><?= e($help) ?></small></span>
                    <span class="rd-tpl__check"><?= icon('check', 'h-4 w-4') ?></span>
                </label>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="card card-body space-y-3">
        <h2 class="ew-title"><span>2</span>What the report card shows</h2>
        <?= $switch('show_position', !empty($settings['show_position']), 'chart', 'Positions', 'Each subject’s position and the overall position in class (e.g. 3rd of 42).') ?>
        <?= $switch('show_attendance', $sections['attendance'], 'calendar', 'Attendance', 'Times the school opened, times present and absent, typed by the form teacher.') ?>
        <?= $switch('show_affective', $sections['affective'], 'users', 'Behaviour (affective) ratings', 'Punctuality, neatness, politeness… rated 1 to 5.') ?>
        <?= $switch('show_psychomotor', $sections['psychomotor'], 'sparkles', 'Skills (psychomotor) ratings', 'Handwriting, sports, crafts… rated 1 to 5.') ?>
    </section>

    <section class="card card-body space-y-4">
        <h2 class="ew-title"><span>3</span>Behaviour and skills lists</h2>
        <p class="text-sm text-muted">One per line, at most <?= ReportDetailsService::MAX_TRAITS ?> each. Rating key on the card: <?= e(implode(' · ', array_map(static fn ($n, $l) => $n . ' ' . $l, array_keys(ReportDetailsService::SCALE), ReportDetailsService::SCALE))) ?>.</p>
        <div class="grid gap-4 sm:grid-cols-2">
            <?php foreach (ReportDetailsService::GROUPS as $g => $gLabel): ?>
                <label class="block"><span class="label"><?= $g === 'affective' ? 'Behaviour (affective)' : 'Skills (psychomotor)' ?></span>
                    <textarea class="textarea font-medium leading-7" name="traits_<?= e($g) ?>" rows="8" maxlength="2000"><?= e(implode("\n", array_column($traits[$g], 'label'))) ?></textarea></label>
            <?php endforeach; ?>
        </div>
        <p class="flex items-start gap-2 rounded-2xl bg-soft p-4 text-xs text-muted"><?= icon('info', 'mt-0.5 h-4 w-4 shrink-0') ?><span>Ratings are kept by name: renaming an item (e.g. “Neatness” to “Tidiness”) starts it empty. Closed terms keep the lists they were issued with.</span></p>
    </section>

    <section class="card card-body space-y-4">
        <h2 class="ew-title"><span>4</span>Principal and next term</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            <?= field('principal_name', "Principal's name", (string) $settings['principal_name'], [], ['placeholder' => 'Mrs. A. Bello', 'attrs' => ' maxlength="80"']) ?>
            <?= field('next_term_begins', 'Next term begins', (string) $settings['next_term_begins'], [], ['type' => 'date']) ?>
        </div>
    </section>

    <div class="ak-save">
        <p class="ak-save__note">Changes apply to every report card you print from now on.</p>
        <button class="btn btn-primary btn-lg"><?= icon('check') ?><span data-label>Save design</span></button>
    </div>
</form>

<section class="card card-body mt-6 mb-10 space-y-4" id="signature">
    <h2 class="ew-title"><span>5</span>Principal’s signature</h2>
    <div class="grid items-center gap-5 sm:grid-cols-[16rem_1fr]">
        <div class="rd-sign" data-logo-preview><?php if ($signature !== ''): ?><img src="<?= e(url('/' . $signature)) ?>" alt="Current signature" class="max-h-24 max-w-full object-contain"><?php else: ?><span class="text-sm text-subtle">No signature yet</span><?php endif; ?></div>
        <div class="space-y-3">
            <p class="text-sm text-muted">Sign on white paper with a dark pen, take a clear photo, and crop it close to the signature. PNG, JPG or WebP, up to 512 KB. It prints above the principal’s line on every report card.</p>
            <form method="post" action="<?= e(url('/school/results/design/signature')) ?>" enctype="multipart/form-data" class="flex flex-col gap-2 sm:flex-row sm:items-center" data-submit-once>
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                <input class="input sm:max-w-xs" type="file" name="signature" accept="image/png,image/jpeg,image/webp" required aria-label="Signature picture">
                <button class="btn btn-secondary"><?= icon('upload', 'h-4 w-4') ?><span data-label>Upload signature</span></button>
            </form>
            <?php if ($signature !== ''): ?>
                <form method="post" action="<?= e(url('/school/results/design/signature')) ?>" data-confirm="The report cards will print without a signature." data-confirm-ok="Remove">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="remove" value="1">
                    <button class="btn btn-ghost btn-sm text-red-600"><?= icon('trash', 'h-4 w-4') ?>Remove signature</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</section>
