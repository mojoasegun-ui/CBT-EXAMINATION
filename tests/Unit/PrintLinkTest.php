<?php
declare(strict_types=1);

namespace ExamCore\Tests\Unit;

use ExamCore\Services\PrintLink;
use PHPUnit\Framework\TestCase;

final class PrintLinkTest extends TestCase
{
    public function testRoundTrip(): void
    {
        $now = 1_800_000_000;
        $link = PrintLink::read(PrintLink::make(7, 42, 's', $now), $now + 3600);
        self::assertSame(['kind' => 's', 'school' => 7, 'exam' => 42, 'expires' => $now + PrintLink::DAYS * 86400], $link);
    }

    public function testAlteredLinksAreRejected(): void
    {
        $now = 1_800_000_000;
        $token = PrintLink::make(7, 42, 'q', $now);
        self::assertNull(PrintLink::read(str_replace('-42-', '-43-', $token), $now));
        self::assertNull(PrintLink::read(str_replace('pq-', 'ps-', $token), $now));
        self::assertNull(PrintLink::read(substr($token, 0, -1) . (substr($token, -1) === 'a' ? 'b' : 'a'), $now));
        self::assertNull(PrintLink::read('pk-7-42-abc-0123456789abcdef0123', $now));
        self::assertNull(PrintLink::read('', $now));
    }

    public function testExpiredLinksAreRejected(): void
    {
        $now = 1_800_000_000;
        $token = PrintLink::make(7, 42, 'q', $now);
        self::assertNotNull(PrintLink::read($token, $now + PrintLink::DAYS * 86400));
        self::assertNull(PrintLink::read($token, $now + PrintLink::DAYS * 86400 + 1));
    }
}
