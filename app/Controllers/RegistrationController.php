<?php
declare(strict_types=1);

namespace ExamCore\Controllers;

use ExamCore\Core\Auth\Guard;
use ExamCore\Core\Container;
use ExamCore\Core\Csrf;
use ExamCore\Core\Request;
use ExamCore\Core\Response;
use ExamCore\Core\Session;
use ExamCore\Core\View;
use ExamCore\Models\SchoolSignup;
use ExamCore\Services\SchoolRegistrationService;
use ExamCore\Services\SchoolService;

/** "Get started": a school registers itself, confirms its email, and lands on the sign-in page with a ready school. */
final class RegistrationController extends PortalController
{
    public function __construct(Container $container, View $view, Guard $guard, Session $session, Csrf $csrf, private readonly SchoolRegistrationService $registration)
    {
        parent::__construct($container, $view, $guard, $session, $csrf);
    }

    public function form(Request $request): Response
    {
        return $this->page($request, 'auth/get-started', ['title' => 'Create your school', 'area' => 'school', 'side' => 'register', 'states' => SchoolService::NIGERIAN_STATES], 'layouts/front-form');
    }

    public function submit(Request $request): Response
    {
        $in = $this->input($request);
        if (trim((string) ($in['company_website'] ?? '')) !== '') {
            return $this->redirectTo('/get-started/sent'); // a bot filled the hidden field: look successful, create nothing
        }
        [$clean, $errors] = $this->registration->validate($in);
        if ($errors !== []) {
            return $this->backWithErrors('/get-started', $errors, $in + $clean);
        }
        $result = $this->registration->start($clean, (string) ($in['password'] ?? ''), $request->ip());
        if (!$result['ok']) {
            return $this->backWithErrors('/get-started', [], $in + $clean, $result['message']);
        }
        $this->session->flash('signup_email', $clean['email']);
        $this->showLinkWhenTesting($result['url']);
        return $this->redirectTo('/get-started/sent');
    }

    /** "Send it again". The answer is the same whether or not an open sign-up exists. */
    public function resend(Request $request): Response
    {
        $email = mb_substr(trim((string) $request->input('email', '')), 0, 190);
        $url = $email !== '' ? $this->registration->resend($email, $request->ip()) : null;
        $this->session->flash('signup_email', $email);
        if ($url !== null) {
            $this->showLinkWhenTesting($url);
        }
        return $this->redirectTo('/get-started/sent', 'If that email has a sign-up waiting, a new link is on its way.');
    }

    /** On a local or staging site the link is shown on screen so the flow can be tried without a mail server. Never in production. */
    private function showLinkWhenTesting(?string $url): void
    {
        if ($url !== null && (string) ($this->container->get('config')['app']['environment'] ?? 'production') !== 'production') {
            $this->session->flash('signup_link', $url);
        }
    }

    public function sent(Request $request): Response
    {
        return $this->page($request, 'auth/get-started-sent', [
            'title' => 'Check your email', 'area' => 'school',
            'email' => (string) $this->session->pull('signup_email', ''), 'devLink' => (string) $this->session->pull('signup_link', ''), 'side' => 'register',
        ], 'layouts/front-form');
    }

    public function confirmForm(Request $request, array $parameters): Response
    {
        $token = (string) ($parameters['token'] ?? '');
        $found = $this->registration->peek($token);
        return $this->page($request, 'auth/get-started-confirm', ['title' => 'Confirm your school', 'area' => 'school', 'token' => $token, 'found' => $found, 'side' => 'register'], 'layouts/front-form', $found === null ? 410 : 200);
    }

    public function confirm(Request $request, array $parameters): Response
    {
        $result = $this->registration->confirm((string) ($parameters['token'] ?? ''));
        if (!$result['ok']) {
            return $this->redirectTo('/get-started/confirm/' . rawurlencode((string) ($parameters['token'] ?? '')), $result['message'], 'error');
        }
        return $this->redirectTo('/login', $result['school_name'] . ' is ready. Sign in with the email and password you chose.');
    }
}
