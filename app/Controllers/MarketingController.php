<?php
declare(strict_types=1);

namespace ExamCore\Controllers;

use ExamCore\Core\Controller;
use ExamCore\Core\Request;
use ExamCore\Core\Response;

/** Public pages: the Aremu CBT overview and pricing. No sign-in. */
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

    /**
     * Public pricing: the active plans from Owner Console > Plans (prices are per student per term) and the
     * "parents pay, the school earns" option. Nothing here is hard-coded except the parent-fee defaults.
     */
    public function pricing(Request $request): Response
    {
        $config = $this->service('config')['app'];
        $plans = array_values(array_filter($this->service(\ExamCore\Models\Plan::class)->all(true), static fn (array $p): bool => (bool) $p['is_active']));
        return $this->render('marketing/pricing', [
            'title' => 'Pricing', 'appName' => (string) $config['name'], 'tagline' => (string) ($config['tagline'] ?? ''),
            'plans' => $plans, 'featureNames' => \ExamCore\Models\Plan::FEATURES,
            'parentFee' => self::PARENT_FEE_KOBO, 'schoolShare' => self::SCHOOL_SHARE_KOBO,
        ]);
    }

    /** Default parent fee per student per term and the school's share of it (decided 2026-12-01; per-school setting comes with Paystack). */
    public const PARENT_FEE_KOBO = 100_000;
    public const SCHOOL_SHARE_KOBO = 30_000;
}
