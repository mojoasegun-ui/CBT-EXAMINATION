<?php
declare(strict_types=1);

namespace ExamCore\Jobs;

use ExamCore\Core\Queue\JobHandler;
use ExamCore\Services\EmailService;

/** One "your result is ready" email (to a student or a parent), sent in the background after a school releases results. */
final class SendExamResultEmail implements JobHandler
{
    public const TYPE = 'mail.exam_result';

    public function __construct(private readonly EmailService $email)
    {
    }

    public function handle(array $payload): void
    {
        $to = (string) ($payload['to'] ?? '');
        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            return; // nothing to retry
        }
        $this->email->sendExamResult(
            $to, (string) ($payload['name'] ?? ''), (string) ($payload['student'] ?? ''), (string) ($payload['exam'] ?? ''),
            (string) ($payload['school'] ?? ''), (string) ($payload['score'] ?? ''), (string) ($payload['grade'] ?? ''),
            !empty($payload['passed']), (string) ($payload['url'] ?? ''), !empty($payload['guardian']),
        );
    }
}
