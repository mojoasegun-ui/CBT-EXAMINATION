<?php
declare(strict_types=1);

namespace ExamCore\Controllers;

use ExamCore\Core\Request;
use ExamCore\Core\Response;
use ExamCore\Core\Url;

/**
 * The main address of the site: the Aremu CBT home page (hero, who it is for, features, how it works, sign-in).
 *  - Someone who is still signed in sees the short splash and lands on their own dashboard.
 *  - The installed phone app (start_url ?source=pwa) does not show the sales page to a signed-out student: it opens sign-in.
 *  - Everyone else sees the home page. Free practice is one tap away at /practice.
 */
final class LandingController extends PortalController
{
    public function index(Request $request): Response
    {
        $home = match ($this->guard->role()) {
            'owner' => '/console',
            'student' => '/student',
            'school_admin', 'teacher', 'reviewer' => '/school',
            default => null,
        };
        if ($home !== null && $request->query('home') === null) {
            return new Response($this->view->render('public/splash', ['target' => url($home)]), 200, ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
        }
        if ($home === null && $request->query('source') === 'pwa') {
            return Response::redirect(Url::to('/student/login'), 302);
        }
        return $this->page($request, 'student/login', [
            'area' => 'student',
            'title' => 'CBT exams, results and report cards for schools',
            'schoolCode' => '',
            'homeSections' => true,
        ], 'layouts/signin');
    }
}
