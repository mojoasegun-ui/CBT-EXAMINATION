<?php
declare(strict_types=1);

namespace ExamCore\Services;

use ExamCore\Core\Database;
use ExamCore\Core\Logger;
use ExamCore\Models\Plan;
use ExamCore\Models\School;
use ExamCore\Models\SchoolSignup;
use ExamCore\Models\User;
use ExamCore\Services\Auth\PasswordPolicy;

/**
 * Self-service "Get started": validate the form, remember it as a pending sign-up, email a one-time link, and only when that
 * link is confirmed create the school (on the free trial) and its administrator. Nothing about an email address is revealed
 * to the visitor, and flooding is limited per email and per network address.
 */
final class SchoolRegistrationService
{
    public const TTL_SECONDS = 86400;
    public const MAX_PER_EMAIL_PER_HOUR = 3;
    public const MAX_PER_IP_PER_DAY = 12;
    private const RESERVED = ['console', 'admin', 'api', 'login', 'logout', 'setup', 'assets', 'uploads', 'school', 'www', 'app', 'aremu', 'get-started', 'student', 'teacher', 'parent', 'forgot-password', 'reset-password', 'privacy', 'terms', 'practice', 'check-result', 'verify'];

    public function __construct(
        private readonly Database $database,
        private readonly SchoolSignup $signups,
        private readonly School $schools,
        private readonly Plan $plans,
        private readonly SchoolService $schoolService,
        private readonly EmailService $email,
        private readonly AuditService $audit,
        private readonly Logger $logger,
    ) {
    }

    /**
     * @param array<string, mixed> $in raw form values
     * @return array{0: array<string, string>, 1: array<string, string>} cleaned values and field errors
     */
    public function validate(array $in): array
    {
        $clean = [
            'school_name' => preg_replace('/\s+/', ' ', trim((string) ($in['school_name'] ?? ''))) ?? '',
            'admin_name' => preg_replace('/\s+/', ' ', trim((string) ($in['admin_name'] ?? ''))) ?? '',
            'email' => User::normalizeEmail((string) ($in['email'] ?? '')),
            'phone' => preg_replace('/[^0-9+]/', '', (string) ($in['phone'] ?? '')) ?? '',
            'state' => trim((string) ($in['state'] ?? '')),
        ];
        $errors = [];
        if (mb_strlen($clean['school_name']) < 3 || mb_strlen($clean['school_name']) > 160) {
            $errors['school_name'] = 'Enter your school’s full name (3–160 characters).';
        }
        if (mb_strlen($clean['admin_name']) < 2 || mb_strlen($clean['admin_name']) > 120) {
            $errors['admin_name'] = 'Enter your full name.';
        }
        if (filter_var($clean['email'], FILTER_VALIDATE_EMAIL) === false || mb_strlen($clean['email']) > 180) {
            $errors['email'] = 'Enter a valid email address. We will send your confirmation link there.';
        }
        if ($clean['phone'] !== '' && !preg_match('/^\+?\d{7,15}$/', $clean['phone'])) {
            $errors['phone'] = 'Enter a phone number with digits only, or leave it blank.';
        }
        if ($clean['state'] !== '' && !in_array($clean['state'], SchoolService::NIGERIAN_STATES, true)) {
            $errors['state'] = 'Choose a state from the list.';
        }
        $password = (string) ($in['password'] ?? '');
        if (($problem = PasswordPolicy::validate($password, 8, $clean['admin_name'], $clean['email'])) !== null) {
            $errors['password'] = $problem;
        }
        if (($in['accept'] ?? '') !== '1') {
            $errors['accept'] = 'Please accept the terms and privacy notice to continue.';
        }
        return [$clean, $errors];
    }

    /** A free, tidy web address from the school name: "St. Mary's College" becomes st-mary-s-college, then -2, -3 if taken. */
    public function slugFor(string $schoolName): string
    {
        $base = $this->schoolService->slugify($schoolName);
        if (strlen($base) < 3 || in_array($base, self::RESERVED, true)) {
            $base = 'school-' . substr(bin2hex(random_bytes(3)), 0, 5);
        }
        $base = substr($base, 0, 54);
        $candidate = $base;
        for ($i = 2; $i < 60; $i++) {
            if (!$this->taken($candidate)) {
                return $candidate;
            }
            $candidate = $base . '-' . $i;
        }
        return $base . '-' . bin2hex(random_bytes(3));
    }

    private function taken(string $slug): bool
    {
        return in_array($slug, self::RESERVED, true) || $this->schools->slugExists($slug) || $this->signups->slugReserved($slug);
    }

    /**
     * @param array<string, string> $clean validated values
     * @return array{ok: bool, message: string, url: string|null} url is only for local testing, when no email can be sent
     */
    public function start(array $clean, string $password, ?string $ip): array
    {
        $recent = $this->signups->recentCount($clean['email'], $ip, 3600);
        $day = $ip !== null ? $this->signups->recentCount($clean['email'], $ip, 86400)['ip'] : 0;
        if ($recent['email'] >= self::MAX_PER_EMAIL_PER_HOUR || $day >= self::MAX_PER_IP_PER_DAY) {
            return ['ok' => false, 'message' => 'Too many sign-up attempts. Please wait an hour and try again.', 'url' => null];
        }
        $token = bin2hex(random_bytes(32));
        $this->signups->create([
            'token_hash' => SchoolSignup::hashToken($token),
            'school_name' => $clean['school_name'],
            'slug' => $this->slugFor($clean['school_name']),
            'state' => $clean['state'] !== '' ? $clean['state'] : null,
            'admin_name' => $clean['admin_name'],
            'email' => $clean['email'],
            'phone' => $clean['phone'] !== '' ? $clean['phone'] : null,
            'password_hash' => PasswordPolicy::hash($password),
            'ip' => $ip,
            'created_at' => gmdate('Y-m-d H:i:s'),
            'expires_at' => gmdate('Y-m-d H:i:s', time() + self::TTL_SECONDS),
        ]);
        $url = PasswordRecoveryService::absolute('/get-started/confirm/' . $token);
        $this->deliver($clean['email'], $clean['admin_name'], $clean['school_name'], $url);
        return ['ok' => true, 'message' => 'Check your email for the confirmation link.', 'url' => $url];
    }

    /**
     * "Send it again": a new link for the latest open sign-up on this email. Says nothing about whether one exists, and is limited
     * like the first request. @return string|null the new link (only used for local testing)
     */
    public function resend(string $email, ?string $ip): ?string
    {
        $email = User::normalizeEmail($email);
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || $this->signups->recentCount($email, $ip, 3600)['email'] >= self::MAX_PER_EMAIL_PER_HOUR) {
            return null;
        }
        $open = $this->signups->latestOpenByEmail($email);
        if ($open === null) {
            return null;
        }
        $token = bin2hex(random_bytes(32));
        $this->database->transaction(function () use ($open, $token, $ip): void {
            $this->signups->expire((int) $open['id']);
            $this->signups->create([
                'token_hash' => SchoolSignup::hashToken($token), 'school_name' => $open['school_name'], 'slug' => $open['slug'], 'state' => $open['state'],
                'admin_name' => $open['admin_name'], 'email' => $open['email'], 'phone' => $open['phone'], 'password_hash' => $open['password_hash'],
                'ip' => $ip, 'created_at' => gmdate('Y-m-d H:i:s'), 'expires_at' => gmdate('Y-m-d H:i:s', time() + self::TTL_SECONDS),
            ]);
        });
        $url = PasswordRecoveryService::absolute('/get-started/confirm/' . $token);
        $this->deliver((string) $open['email'], (string) $open['admin_name'], (string) $open['school_name'], $url);
        return $url;
    }

    /** Email trouble must never break a sign-up: log it, and the person can ask for the link again. */
    private function deliver(string $to, string $name, string $schoolName, string $url): void
    {
        try {
            $this->email->sendSchoolVerification($to, $name, $schoolName, $url);
        } catch (\Throwable $exception) {
            $this->logger->log('error', 'School confirmation email failed.', ['message' => $exception->getMessage()]);
        }
    }

    /** What the confirmation page shows before the visitor presses the button. @return array{school_name: string, email: string, slug: string}|null */
    public function peek(string $token): ?array
    {
        $row = $this->signups->openByToken($token);
        return $row === null ? null : ['school_name' => (string) $row['school_name'], 'email' => (string) $row['email'], 'slug' => (string) $row['slug']];
    }

    /** @return array{ok: bool, message: string, school_id: int|null, school_name: string|null} */
    public function confirm(string $token): array
    {
        $plan = $this->plans->findByCode('trial');
        if ($plan === null) {
            return ['ok' => false, 'message' => 'Sign-up is temporarily unavailable. Please try again later.', 'school_id' => null, 'school_name' => null];
        }
        $result = $this->database->transaction(function () use ($token, $plan): ?array {
            $row = $this->signups->lockOpen($token);
            if ($row === null) {
                return null;
            }
            $slug = $this->schools->slugExists((string) $row['slug']) ? $this->slugFor((string) $row['school_name']) : (string) $row['slug'];
            $created = $this->schoolService->create([
                'name' => $row['school_name'], 'slug' => $slug, 'plan_id' => (int) $plan['id'], 'state' => (string) ($row['state'] ?? ''),
                'phone' => (string) ($row['phone'] ?? ''), 'email' => $row['email'],
                'admin_name' => $row['admin_name'], 'admin_email' => $row['email'], 'admin_phone' => (string) ($row['phone'] ?? ''),
                'admin_password_hash' => $row['password_hash'],
            ]);
            $this->signups->markVerified((int) $row['id'], (int) $created['school_id']);
            return ['school_id' => (int) $created['school_id'], 'school_name' => (string) $row['school_name'], 'email' => (string) $row['email'], 'slug' => $slug];
        });
        if ($result === null) {
            return ['ok' => false, 'message' => 'This confirmation link has expired or was already used. If your school is not set up yet, start again.', 'school_id' => null, 'school_name' => null];
        }
        $this->audit->record('school.self_registered', 'Registered “' . $result['school_name'] . '” through Get started', 'school', $result['school_id'], ['slug' => $result['slug']], $result['school_id'],
            ['id' => null, 'name' => $result['email'], 'school_id' => $result['school_id']]);
        return ['ok' => true, 'message' => 'Your school is ready.', 'school_id' => $result['school_id'], 'school_name' => $result['school_name']];
    }
}
