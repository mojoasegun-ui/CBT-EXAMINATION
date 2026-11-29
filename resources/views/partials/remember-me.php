<?php
declare(strict_types=1);
/** "Keep me signed in on this device" (see SessionPolicy). @var bool $rememberDefault */
?>
<label class="si-remember">
    <input type="checkbox" name="remember" value="1" <?= !empty($rememberDefault) ? 'checked' : '' ?>>
    <span class="si-remember__box" aria-hidden="true"><?= icon('check', 'h-3.5 w-3.5') ?></span>
    <span><b>Keep me signed in on this device</b><small>Leave it unticked on a shared school computer.</small></span>
</label>
