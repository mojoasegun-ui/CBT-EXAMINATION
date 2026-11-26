<?php
declare(strict_types=1);
/** @var list<string> $states @var array $errors @var array $old @var string $csrfToken */
$err = static fn (string $key): string => isset($errors[$key]) ? '<p class="si-err" role="alert">' . e((string) $errors[$key]) . '</p>' : '';
$cls = static fn (string $key): string => isset($errors[$key]) ? ' is-error' : '';
?>
<h2 class="si-h">Create your school</h2>
<p class="si-sub">Free for 30 days, no card needed. It takes about two minutes. We email you a link to confirm.</p>
<form method="post" action="<?= e(url('/get-started')) ?>" class="si-form" data-submit-once novalidate>
    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
    <div class="si-hp" aria-hidden="true"><label>Leave this empty<input type="text" name="company_website" tabindex="-1" autocomplete="off"></label></div>

    <div><label class="si-field<?= $cls('school_name') ?>"><span class="si-ico"><?= icon('school', 'h-5 w-5') ?></span>
        <input name="school_name" type="text" required autofocus maxlength="160" autocomplete="organization" value="<?= e((string) ($old['school_name'] ?? '')) ?>" placeholder="School name" aria-label="School name"></label><?= $err('school_name') ?></div>

    <div><label class="si-field<?= $cls('admin_name') ?>"><span class="si-ico"><?= icon('user', 'h-5 w-5') ?></span>
        <input name="admin_name" type="text" required maxlength="120" autocomplete="name" value="<?= e((string) ($old['admin_name'] ?? '')) ?>" placeholder="Your full name" aria-label="Your full name"></label><?= $err('admin_name') ?></div>

    <div><label class="si-field<?= $cls('email') ?>"><span class="si-ico"><?= icon('mail', 'h-5 w-5') ?></span>
        <input name="email" type="email" inputmode="email" required maxlength="180" autocomplete="email" value="<?= e((string) ($old['email'] ?? '')) ?>" placeholder="Your email address" aria-label="Your email address"></label><?= $err('email') ?></div>

    <div class="si-two">
        <div><label class="si-field<?= $cls('phone') ?>"><span class="si-ico"><?= icon('phone', 'h-5 w-5') ?></span>
            <input name="phone" type="tel" inputmode="tel" maxlength="20" autocomplete="tel" value="<?= e((string) ($old['phone'] ?? '')) ?>" placeholder="Phone (optional)" aria-label="Phone, optional"></label><?= $err('phone') ?></div>
        <div><label class="si-field<?= $cls('state') ?>"><span class="si-ico"><?= icon('school', 'h-5 w-5') ?></span>
            <select name="state" aria-label="State, optional"><option value="">State (optional)</option>
                <?php foreach ($states as $state): ?><option value="<?= e($state) ?>" <?= ($old['state'] ?? '') === $state ? 'selected' : '' ?>><?= e($state) ?></option><?php endforeach; ?></select></label><?= $err('state') ?></div>
    </div>

    <div><label class="si-field<?= $cls('password') ?>"><span class="si-ico"><?= icon('key', 'h-5 w-5') ?></span>
        <input id="password" name="password" type="password" required maxlength="128" autocomplete="new-password" placeholder="Choose a password" aria-label="Choose a password">
        <button type="button" class="si-eye" data-toggle-password="password" aria-label="Show password"><?= icon('eye', 'h-[18px] w-[18px]') ?></button></label>
        <p class="si-hint">At least 8 characters with a letter and a number.</p><?= $err('password') ?></div>

    <div><label class="si-check<?= $cls('accept') ?>"><input type="checkbox" name="accept" value="1" <?= ($old['accept'] ?? '') === '1' ? 'checked' : '' ?>>
        <span>I agree to the <a href="<?= e(url('/terms')) ?>" target="_blank" rel="noopener">terms</a> and <a href="<?= e(url('/privacy')) ?>" target="_blank" rel="noopener">privacy notice</a>.</span></label><?= $err('accept') ?></div>

    <button type="submit" class="si-btn"><span data-label>Create my school</span><?= icon('arrow-right', 'h-5 w-5') ?></button>
</form>
<p class="si-help">Already have a school? <a href="<?= e(url('/login')) ?>">Sign in</a></p>
<p class="si-help si-help-2"><a href="<?= e(url('/aremu')) ?>">Back to Aremu Systems</a></p>
