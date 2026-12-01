<?php
declare(strict_types=1);
/** Text size picker (top bar and exam room): makes the page content bigger on this device. Handled by portal.js. */
?>
<details class="ts" data-text-size>
    <summary class="btn btn-secondary btn-icon" aria-label="Text size and display" title="Text size"><span class="ts-aa" aria-hidden="true">A<b>A</b></span></summary>
    <div class="ts-menu" role="group" aria-label="Text size">
        <p class="ts-title">Text size</p>
        <div class="ts-opts">
            <?php foreach (['Normal', 'Large', 'Larger', 'Largest'] as $i => $label): ?>
                <button type="button" class="ts-opt ts-opt-<?= $i ?>" data-text-set="<?= $i ?>" aria-pressed="false"><span aria-hidden="true">A</span><small><?= e($label) ?></small></button>
            <?php endforeach; ?>
        </div>
        <p class="ts-hint">Makes words easier to read. Saved on this device.</p>
        <?php if (empty($noThemeInMenu)): ?><button type="button" class="ts-theme sm:hidden" data-theme-toggle><?= icon('moon', 'h-4 w-4 dark:hidden') ?><?= icon('sun', 'hidden h-4 w-4 dark:block') ?><span>Dark mode on / off</span></button><?php endif; ?>
    </div>
</details>
