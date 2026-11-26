<?php
declare(strict_types=1);
/** @var string $token @var array{school_name: string, email: string, slug: string}|null $found @var string $csrfToken */
?>
<?php if ($found === null): ?>
    <h2 class="si-h">This link is no longer valid</h2>
    <p class="si-sub">It may have expired or been used already. If your school is not set up yet, start again; it only takes a minute.</p>
    <a href="<?= e(url('/get-started')) ?>" class="si-btn"><span>Start again</span><?= icon('arrow-right', 'h-5 w-5') ?></a>
    <p class="si-help">Already confirmed? <a href="<?= e(url('/login')) ?>">Sign in</a></p>
<?php else: ?>
    <h2 class="si-h">One tap to finish</h2>
    <p class="si-sub">You are about to create <strong><?= e($found['school_name']) ?></strong> with <strong><?= e($found['email']) ?></strong> as its administrator. Your 30-day free trial starts now.</p>
    <form method="post" action="<?= e(url('/get-started/confirm/' . $token)) ?>" class="si-form" data-submit-once>
        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
        <button type="submit" class="si-btn"><span data-label>Confirm and create my school</span><?= icon('check', 'h-5 w-5') ?></button>
    </form>
    <p class="si-help">Not you? Close this page and nothing is created.</p>
<?php endif; ?>
