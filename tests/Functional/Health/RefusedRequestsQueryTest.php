<?php

declare(strict_types=1);

namespace Tests\Tmonier\SyliusPunchoutCxmlPlugin\Functional\Health;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tmonier\SyliusPunchoutCxmlPlugin\Log\RefusedRequestCount;
use Tmonier\SyliusPunchoutCxmlPlugin\Log\RefusedRequestCounterInterface;

/**
 * The aggregate query behind the probe, against the real schema: one read on the created_at index, no entity loaded.
 */
final class RefusedRequestsQueryTest extends KernelTestCase
{
    use MessageLogTestTrait;

    private const SINCE = '2026-12-14 12:00:00';

    protected function setUp(): void
    {
        self::bootKernel();
        $this->emptyTheLogInATransaction();
    }

    protected function tearDown(): void
    {
        $this->rollBackTheLog();
        parent::tearDown();
    }

    public function testAnEmptyLogCountsNothing(): void
    {
        self::assertEquals(new RefusedRequestCount(0, 0), $this->counts());
    }

    public function testOnlyAStatusOfFourHundredOrMoreIsRefused(): void
    {
        $this->log(200, '2026-12-15 08:00:00');
        $this->log(399, '2026-12-15 08:00:00');
        $this->log(400, '2026-12-15 08:00:00');
        $this->log(401, '2026-12-15 08:00:00');
        $this->log(500, '2026-12-15 08:00:00');

        self::assertEquals(new RefusedRequestCount(5, 3), $this->counts());
    }

    public function testAMessageOfExactlyTwentyFourHoursCounts(): void
    {
        $this->log(401, self::SINCE);

        self::assertEquals(new RefusedRequestCount(1, 1), $this->counts());
    }

    public function testAMessageOfTwentyFourHoursAndOneSecondDoesNotCount(): void
    {
        $this->log(401, '2026-12-14 11:59:59');

        self::assertEquals(new RefusedRequestCount(0, 0), $this->counts());
    }

    public function testEveryMessageOfTheWindowIsCounted(): void
    {
        $this->log(401, '2026-12-14 12:00:01', 7);
        $this->log(200, '2026-12-15 11:59:59', 13);

        self::assertEquals(new RefusedRequestCount(20, 7), $this->counts());
    }

    private function counts(): RefusedRequestCount
    {
        $counter = self::getContainer()->get('tmonier_punchout.log.refused_request_counter');
        self::assertInstanceOf(RefusedRequestCounterInterface::class, $counter);

        return $counter->since(new \DateTimeImmutable(self::SINCE));
    }
}
