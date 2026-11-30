<?php
declare(strict_types=1);
/**
 * Both sign-in forms, so the Student / Teacher / Admin tabs switch instantly. Only the form of the current page is shown
 * (the other is hidden until its tab is chosen); field errors belong to the form that was submitted.
 * Student form -> POST /student/login (school code, admission number, password). Staff form -> POST /login (email, password).
 * @var string $mode student|staff @var array $errors @var array $old @var mixed $next @var string|null $schoolCode
 */
$studentError = $mode === 'student' && $errors !== [];
$staffError = $mode === 'staff' && $errors !== [];
$eye = '<button type="button" class="si-eye" data-toggle-password="%s" aria-label="Show password">' . icon('eye', 'h-5 w-5') . '</button>';
?>
<div data-si-panel="student" <?= $mode !== 'student' ? 'hidden' : '' ?>>
    <form method="post" action="<?= e(url('/student/login')) ?>" class="si-form" data-submit-once novalidate>
        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
        <label class="si-field"><span class="si-ico"><?= icon('school', 'h-5 w-5') ?></span>
            <input name="school" required autocomplete="organization" autocapitalize="none" spellcheck="false" value="<?= e((string) ($schoolCode ?? ($old['school'] ?? ''))) ?>" placeholder="School code (e.g. kings-college)" aria-label="School code"></label>
        <label class="si-field<?= $studentError ? ' is-error' : '' ?>"><span class="si-ico"><?= icon('user', 'h-5 w-5') ?></span>
            <input name="admission_no" required autocomplete="username" autocapitalize="characters" spellcheck="false" value="<?= e($mode === 'student' ? (string) ($old['admission_no'] ?? '') : '') ?>" placeholder="Admission number" aria-label="Admission number" <?= $studentError ? 'aria-invalid="true"' : '' ?>></label>
        <div class="si-field<?= $studentError ? ' is-error' : '' ?>"><span class="si-ico"><?= icon('lock', 'h-5 w-5') ?></span>
            <input id="password-student" name="password" type="password" autocomplete="current-password" required placeholder="Password" aria-label="Password">
            <?= sprintf($eye, 'password-student') ?></div>
        <div class="si-row"><?php $rememberDefault = false; require __DIR__ . '/remember-me.php'; ?><span class="si-forgot-note">Forgot it? Ask your teacher.</span></div>
        <button type="submit" class="si-btn"><?= icon('arrow-right', 'h-5 w-5') ?><span data-label>Log In to CBT</span></button>
    </form>
</div>

<div data-si-panel="staff" <?= $mode !== 'staff' ? 'hidden' : '' ?>>
    <form method="post" action="<?= e(url('/login')) ?>" class="si-form" data-submit-once novalidate>
        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
        <?php if (is_string($next ?? null) && $next !== ''): ?><input type="hidden" name="next" value="<?= e($next) ?>"><?php endif; ?>
        <label class="si-field<?= $staffError ? ' is-error' : '' ?>"><span class="si-ico"><?= icon('mail', 'h-5 w-5') ?></span>
            <input name="email" type="email" inputmode="email" autocomplete="username" required <?= $mode === 'staff' ? 'autofocus' : '' ?> value="<?= e($mode === 'staff' ? (string) ($old['email'] ?? '') : '') ?>" placeholder="Email address" aria-label="Email address" <?= $staffError ? 'aria-invalid="true"' : '' ?>></label>
        <div class="si-field<?= $staffError ? ' is-error' : '' ?>"><span class="si-ico"><?= icon('lock', 'h-5 w-5') ?></span>
            <input id="password-staff" name="password" type="password" autocomplete="current-password" required placeholder="Password" aria-label="Password" <?= $staffError ? 'aria-invalid="true"' : '' ?>>
            <?= sprintf($eye, 'password-staff') ?></div>
        <div class="si-row"><?php $rememberDefault = true; require __DIR__ . '/remember-me.php'; ?><a class="si-forgot" href="<?= e(url('/forgot-password')) ?>">Forgot password?</a></div>
        <button type="submit" class="si-btn"><?= icon('arrow-right', 'h-5 w-5') ?><span data-label>Log In to CBT</span></button>
    </form>
</div>
<p class="si-help si-help-2">Don’t have an account? <b>Contact your school</b><br><span class="si-help-sub">Parent? <a href="<?= e(url('/check-result')) ?>">Check a result</a></span></p>
