<?php
declare(strict_types=1);

namespace ExamCore\Controllers\School;

use ExamCore\Core\Auth\Guard;
use ExamCore\Core\Container;
use ExamCore\Core\Csrf;
use ExamCore\Core\Exceptions\HttpException;
use ExamCore\Core\Request;
use ExamCore\Core\Response;
use ExamCore\Core\Session;
use ExamCore\Core\TenantContext;
use ExamCore\Core\View;
use ExamCore\Models\Plan;
use ExamCore\Services\BillingService;
use ExamCore\Services\ReceiptStore;

/**
 * Plan & billing for the school admin: where the plan stands, what to pay, the bank details, "I have paid" (with an
 * optional receipt picture), and the payment history with receipts. Stays open while a school is paused for payment.
 */
final class BillingController extends SchoolController
{
    public function __construct(
        Container $container, View $view, Guard $guard, Session $session, Csrf $csrf, TenantContext $tenant,
        private readonly BillingService $billing,
        private readonly Plan $plans,
        private readonly ReceiptStore $receipts,
    ) {
        parent::__construct($container, $view, $guard, $session, $csrf, $tenant);
    }

    public function index(Request $request): Response
    {
        if (!$this->billing->available()) {
            throw new HttpException(503, 'Billing needs a database update. The platform owner can apply it under System.');
        }
        $school = $this->billing->school($this->schoolId());
        $students = $this->billing->activeStudents($this->schoolId());
        $plans = array_values(array_filter($this->plans->all(true), static fn (array $p): bool => (int) $p['price_per_student_kobo'] > 0));
        $choice = (int) $request->query('plan', 0);
        $current = array_values(array_filter($plans, static fn (array $p): bool => (int) $p['id'] === (int) $school['plan_id']))[0] ?? null;
        $chosen = array_values(array_filter($plans, static fn (array $p): bool => (int) $p['id'] === $choice))[0] ?? $current ?? ($plans[0] ?? null);
        $state = BillingService::state($school);
        [$start, $end] = $this->billing->nextPeriod($this->schoolId(), $school['status'] === 'trial' ? null : ($school['subscription_ends_at'] ?: null));
        $reference = (string) $this->session->get('billing_ref_' . $this->schoolId(), '');
        if ($reference === '') {
            $reference = BillingService::reference((string) $school['slug']);
            $this->session->set('billing_ref_' . $this->schoolId(), $reference);
        }
        return $this->page($request, 'school/billing/index', $this->base('Plan & billing') + [
            'school' => $school, 'state' => $state, 'students' => $students, 'billable' => BillingService::billable($students),
            'plans' => $plans, 'chosen' => $chosen, 'period' => [$start, $end], 'reference' => $reference,
            'bank' => $this->billing->bank(), 'pending' => $this->billing->pending($this->schoolId()), 'history' => $this->billing->history($this->schoolId()),
            'minStudents' => BillingService::MIN_STUDENTS,
        ]);
    }

    public function pay(Request $request): Response
    {
        $in = $this->input($request);
        $proof = null;
        $file = $request->file('proof');
        if ($file !== null) {
            $stored = $this->receipts->store($this->schoolId(), $file);
            if ($stored['error'] !== null) {
                return $this->backWithErrors('/school/billing?plan=' . (int) ($in['plan_id'] ?? 0), ['proof' => $stored['error']], $in);
            }
            $proof = $stored['path'];
        }
        $done = $this->billing->submit($this->schoolId(), (int) $this->guard->id(), $in, $proof);
        if ($done['errors'] !== []) {
            return $this->backWithErrors('/school/billing?plan=' . (int) ($in['plan_id'] ?? 0), $done['errors'], $in);
        }
        $this->session->remove('billing_ref_' . $this->schoolId());
        return $this->redirectTo('/school/billing', 'Thank you! We have received your payment details and will confirm them shortly. You will get a notification as soon as it is confirmed.');
    }

    /** A printable receipt (approved) or payment slip (pending / rejected). */
    public function receipt(Request $request, array $parameters): Response
    {
        $pay = $this->own($parameters);
        return $this->page($request, 'school/billing/receipt', ['title' => 'Receipt ' . $pay['reference'], 'pay' => $pay, 'school' => $this->billing->school($this->schoolId())], 'layouts/print');
    }

    public function proof(Request $request, array $parameters): Response
    {
        $file = $this->receipts->file($this->own($parameters)['proof_path'] ?? null) ?? throw HttpException::notFound();
        return new Response((string) file_get_contents($file), 200, ['Content-Type' => ReceiptStore::mime($file), 'Cache-Control' => 'private, no-store']);
    }

    /** @return array<string, mixed> a payment of this school (never another school's) */
    private function own(array $parameters): array
    {
        $pay = $this->billing->payment($this->idParam($parameters));
        if ($pay === null || (int) $pay['school_id'] !== $this->schoolId()) {
            throw HttpException::notFound();
        }
        return $pay;
    }
}
