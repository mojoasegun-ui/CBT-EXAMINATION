<?php
declare(strict_types=1);
/** @var string $email @var string $devLink @var string $csrfToken */
$masked = '';
if ($email !== '' && str_contains($email, '@')) {
    [$local, $domain] = explode('@', $email, 2);
    $masked = mb_substr($local, 0, 2) . str_repeat('•', max(2, mb_strlen($local) - 2)) . '@' . $domain;
}
?>
<h2 class="si-h">Check your email</h2>
<p class="si-sub"><?php if ($masked !== ''): ?>We sent a confirmation link to <strong><?= e($masked) ?></strong>.<?php else: ?>If that email can start a school, a confirmation link is on its way.<?php endif; ?> Tap it to finish creating your school. The link works once and lasts 24 hours.</p>
<p class="si-note si-ok">Nothing is created until you confirm. Look in your Spam folder if you do not see it within a few minutes.</p>
<?php if ($devLink !== ''): ?>
    <div class="si-note"><strong>Local testing only.</strong> No email server is set up here, so use this link instead:<br><a href="<?= e($devLink) ?>"><?= e($devLink) ?></a></div>
<?php endif; ?>
<form method="post" action="<?= e(url('/get-started/resend')) ?>" class="si-form" data-submit-once novalidate>
    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
    <label class="si-field"><span class="si-ico"><?= icon('mail', 'h-5 w-5') ?></span><input name="email" type="email" inputmode="email" required value="<?= e($email) ?>" placeholder="Your email address" aria-label="Your email address"></label>
    <button type="submit" class="si-btn"><span data-label>Send the link again</span><?= icon('arrow-right', 'h-5 w-5') ?></button>
</form>
<p class="si-help">Wrong email? <a href="<?= e(url('/get-started')) ?>">Start again</a></p>
<p class="si-help si-help-2"><a href="<?= e(url('/aremu')) ?>">Back to Aremu Systems</a></p>
