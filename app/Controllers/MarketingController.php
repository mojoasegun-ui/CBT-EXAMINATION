<?php
declare(strict_types=1);

namespace ExamCore\Controllers;

use ExamCore\Core\Controller;
use ExamCore\Core\Request;
use ExamCore\Core\Response;

/** The public front door for Aremu Systems: what the platform is, how it works, plans and answers. No sign-in. */
final class MarketingController extends Controller
{
    public function aremu(Request $request): Response
    {
        $config = $this->service('config')['app'];
        $mail = (string) ($config['support_email'] ?? '') ?: (string) (env('SUPPORT_EMAIL') ?: env('MAIL_FROM_ADDRESS') ?: '');
        $contact = filter_var($mail, FILTER_VALIDATE_EMAIL) !== false && !str_ends_with($mail, '.local') ? $mail : '';

        return $this->render('marketing/aremu', [
            'appName' => (string) $config['name'],
            'contact' => $contact,
        ]);
    }
}
