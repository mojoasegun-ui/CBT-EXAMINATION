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
// The Aremu CBT mark (cap on a computer screen with a tick), inline so it is sharp and needs no extra download.
$cap = (string) @file_get_contents(dirname(__DIR__, 3) . '/public/assets/images/aremu/logo/aremu-cbt-mark.svg');
$fmt = static fn (int $n): string => number_format($n);
// In-page link on the home page; from the other pages it leads back to that section of the home page.
$here = static fn (string $anchor): string => $full ? $anchor : url('/') . $anchor;
