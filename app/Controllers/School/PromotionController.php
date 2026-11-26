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
use ExamCore\Services\PromotionService;

/** The promotion wizard: decide per class, review the totals, apply once, undo if needed. */
final class PromotionController extends SchoolController
{
    public function __construct(
        Container $container, View $view, Guard $guard, Session $session, Csrf $csrf, TenantContext $tenant,
        private readonly PromotionService $promotion,
    ) {
        parent::__construct($container, $view, $guard, $session, $csrf, $tenant);
    }

    public function index(Request $request): Response
    {
        return $this->page($request, 'school/promotion/index', $this->base('Promotion') + ['overview' => $this->promotion->overview($this->schoolId())]);
    }

    public function classForm(Request $request, array $parameters): Response
    {
        $pass = $this->passMark($request);
        $roster = $this->promotion->roster($this->schoolId(), $this->idParam($parameters), $pass) ?? throw HttpException::notFound();
        return $this->page($request, 'school/promotion/class', $this->base('Promotion · ' . $roster['class']['name']) + ['roster' => $roster, 'pass' => $pass]);
    }

    public function save(Request $request, array $parameters): Response
    {
        $classId = $this->idParam($parameters);
        $result = $this->promotion->save($this->schoolId(), (int) $this->guard->id(), $classId,
            is_array($request->input('d')) ? $request->input('d') : [], is_array($request->input('to')) ? $request->input('to') : []);
        $back = '/school/promotion/' . $classId . '?pass=' . $this->passMark($request);
        if ($result['errors'] !== []) {
            return $this->redirectTo($back, implode(' ', array_slice($result['errors'], 0, 3)), 'error');
        }
        return $this->redirectTo('/school/promotion', $result['saved'] . ' decision(s) saved as a draft. Nothing has moved yet.');
    }

    public function apply(Request $request): Response
    {
        $result = $this->promotion->apply($this->schoolId());
        return $this->redirectTo('/school/promotion', $result['message'], $result['ok'] ? 'success' : 'error');
    }

    public function undo(Request $request): Response
    {
        $result = $this->promotion->undo($this->schoolId());
        return $this->redirectTo('/school/promotion', $result['message'], $result['ok'] ? 'success' : 'error');
    }

    private function passMark(Request $request): float
    {
        $raw = $request->query('pass', $request->input('pass', PromotionService::DEFAULT_PASS_MARK));
        return max(0.0, min(100.0, is_numeric($raw) ? (float) $raw : PromotionService::DEFAULT_PASS_MARK));
    }
}
