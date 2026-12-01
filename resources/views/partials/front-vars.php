<?php
declare(strict_types=1);
/** Shared variables for the public front-door pages. Set $full (true on the page that has the product sections) before including. @var string $appName */
use ExamCore\Models\PlatformSettings;

$full ??= false;
$name = trim((string) $appName);
$cut = strrpos($name, ' ');
$nameA = $cut === false ? $name : substr($name, 0, $cut + 1);
$nameB = $cut === false ? '' : substr($name, $cut + 1);
$company = PlatformSettings::COMPANY;
$cap = '<svg viewBox="0 0 48 40" aria-hidden="true"><path d="M24 3 2 13l22 10 22-10L24 3Z" fill="#FF8A1F"/><path d="M11 18.5v8.2C14.3 30.4 18.9 32.5 24 32.5s9.7-2.1 13-5.8v-8.2L24 24.4 11 18.5Z" fill="#F45B00"/><path d="M42 14.5v11" stroke="#FFC46B" stroke-width="2.6" stroke-linecap="round"/><circle cx="42" cy="27" r="2.4" fill="#FFC46B"/></svg>';
$fmt = static fn (int $n): string => number_format($n);
// In-page link on the full sign-in page; from the other pages it leads back to that section.
$here = static fn (string $anchor): string => $full ? $anchor : url('/login') . $anchor;
