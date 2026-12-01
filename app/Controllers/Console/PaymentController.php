<?php
declare(strict_types=1);

namespace ExamCore\Controllers\Console;

use ExamCore\Controllers\PortalController;
use ExamCore\Core\Auth\Guard;
use ExamCore\Core\Container;
use ExamCore\Core\Csrf;
use ExamCore\Core\Exceptions\HttpException;
use ExamCore\Core\Request;
use ExamCore\Core\Response;
use ExamCore\Core\Session;
use ExamCore\Core\View;
use ExamCore\Services\BillingService;
use ExamCore\Services\ReceiptStore;
use RuntimeException;

/** Owner Console > Payments: transfers to confirm (approve / reject), revenue, and the bank details schools pay into. */
final class PaymentController extends PortalController
{
    public function __construct(Container $container, View $view, Guard $guard, Session $session, Csrf $csrf,
        private readonly BillingService $billing, private readonly ReceiptStore $receipts)
    {
        parent::__construct($container, $view, $guard, $session, $csrf);
    }

    public function index(Request $request): Response
    {
        if (!$this->billing->available()) {
            throw new HttpException(503, 'Payments need a database update: apply it under System first.');
        }
        $tab = $request->query('tab') === 'all' ? 'all' : 'pending';
        return $this->page($request, 'console/payments/index', [
            'area' => 'console', 'title' => 'Payments', 'tab' => $tab, 'payments' => $this->billing->list($tab),
            'revenue' => $this->billing->revenue(), 'bank' => $this->billing->bank(),
        ]);
    }

    public function approve(Request $request, array $parameters): Response
    {
        try {
            $done = $this->billing->approve((int) ($parameters['id'] ?? 0), (int) $this->guard->id(), (string) $request->input('note', ''));
        } catch (RuntimeException $e) {
            return $this->redirectTo('/console/payments', $e->getMessage(), 'error');
        }
        return $this->redirectTo('/console/payments', 'Confirmed. ' . $done['school'] . ' is active until ' . date('j M Y', strtotime($done['end'])) . ' and has been notified.');
    }

    public function reject(Request $request, array $parameters): Response
    {
        $reason = trim((string) $request->input('reason', ''));
        if (mb_strlen($reason) < 3) {
            return $this->redirectTo('/console/payments', 'Write a short reason so the school knows what to check.', 'error');
        }
        try {
            $this->billing->reject((int) ($parameters['id'] ?? 0), (int) $this->guard->id(), $reason);
        } catch (RuntimeException $e) {
            return $this->redirectTo('/console/payments', $e->getMessage(), 'error');
        }
        return $this->redirectTo('/console/payments', 'Marked as not received. The school has been told why.', 'warning');
    }

    public function proof(Request $request, array $parameters): Response
    {
        $pay = $this->billing->payment((int) ($parameters['id'] ?? 0)) ?? throw HttpException::notFound();
        $file = $this->receipts->file($pay['proof_path'] ?? null) ?? throw HttpException::notFound();
        return new Response((string) file_get_contents($file), 200, ['Content-Type' => ReceiptStore::mime($file), 'Cache-Control' => 'private, no-store']);
    }

    public function settings(Request $request): Response
    {
        return $this->page($request, 'console/payments/settings', ['area' => 'console', 'title' => 'Payment settings', 'bank' => $this->billing->bank()]);
    }

    public function saveSettings(Request $request): Response
    {
        $in = $this->input($request);
        $errors = $this->billing->saveBank($in, $this->guard->id());
        if ($errors !== []) {
            return $this->backWithErrors('/console/payments/settings', $errors, $in);
        }
        return $this->redirectTo('/console/payments', 'Bank details saved. Schools now see them on their billing page.');
    }
}
