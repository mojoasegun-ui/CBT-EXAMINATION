<?php
declare(strict_types=1);
/** @var array<string, mixed> $module */
?>
<a href="<?= e(url('/school')) ?>" class="inline-flex items-center gap-1.5 text-sm font-medium text-muted hover:text-ink"><?= icon('arrow-left', 'h-4 w-4') ?>Dashboard</a>
<section class="bg-mesh mt-4 flex flex-col gap-5 overflow-hidden rounded-[28px] border border-line p-6 sm:flex-row sm:items-center sm:p-8">
    <span class="icon-tile h-16 w-16 shrink-0 rounded-3xl"><?= icon((string) $module['icon'], 'h-7 w-7') ?></span>
    <div class="min-w-0">
        <p class="eyebrow"><?= e((string) $module['group']) ?></p>
        <div class="mt-1 flex flex-wrap items-center gap-3"><h1 class="font-display text-[28px] font-semibold text-ink"><?= e((string) $module['label']) ?></h1><span class="badge badge-amber">Coming soon</span></div>
        <p class="mt-2 max-w-2xl text-[15px] leading-7 text-muted"><?= e((string) ($module['blurb'] ?? '')) ?></p>
    </div>
</section>

<?php if (!empty($module['features'])): ?>
    <section class="card mt-6 overflow-hidden" aria-labelledby="inc-title">
        <div class="card-header"><h2 id="inc-title" class="card-title">What it will include</h2></div>
        <ul class="divide-y divide-line border-t border-line">
            <?php foreach ($module['features'] as $line): ?>
                <li class="flex items-start gap-3 px-5 py-3.5 text-[15px] text-ink"><span class="mt-0.5 text-emerald-600"><?= icon('check-circle', 'h-5 w-5') ?></span><span><?= e((string) $line) ?></span></li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>

<p class="mt-6 text-sm text-muted">This module is being built and will appear here automatically when it is ready. Nothing for you to set up now. Everything that is already live is in the menu without the "Soon" tag.</p>
