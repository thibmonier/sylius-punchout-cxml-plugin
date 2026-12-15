<?php

declare(strict_types=1);

namespace Tests\Tmonier\SyliusPunchoutCxmlPlugin\Unit\Health;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Translation\TranslatableMessage;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCategory;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckRunner;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthStatus;
use Tmonier\SyliusPunchoutCxmlPlugin\Health\RefusedRequestsCheck;
use Tmonier\SyliusPunchoutCxmlPlugin\Log\RefusedRequestCount;
use Tmonier\SyliusPunchoutCxmlPlugin\Log\RefusedRequestCounterInterface;

final class RefusedRequestsCheckTest extends TestCase
{
    /**
     * One row per row of the table of cases of US-305 (refused requests of the last 24 hours).
     *
     * @return iterable<string, array{int, int, HealthStatus}>
     */
    public static function counts(): iterable
    {
        yield 'no message' => [0, 0, HealthStatus::Ok];
        yield '9 refused of 100' => [100, 9, HealthStatus::Ok];
        yield '10 refused of 100' => [100, 10, HealthStatus::Warning];
        yield '10 refused of 20 (50 %)' => [20, 10, HealthStatus::Critical];
        yield '10 refused of 19 (fewer than 20 messages)' => [19, 10, HealthStatus::Warning];
        yield '19 refused of 40 (49.9 %)' => [40, 19, HealthStatus::Warning];
        yield '20 refused of 20' => [20, 20, HealthStatus::Critical];
        yield '9 refused of 9' => [9, 9, HealthStatus::Ok];
    }

    #[DataProvider('counts')]
    public function testTheStatusFollowsTheCountAndTheRateOfRefusedRequests(int $total, int $refused, HealthStatus $expected): void
    {
        self::assertSame($expected, $this->check($total, $refused)->run()->status);
    }

    public function testTheSummaryGivesTheCountsAndNothingElse(): void
    {
        $summary = $this->check(20, 12)->run()->summary;

        self::assertInstanceOf(TranslatableMessage::class, $summary);
        self::assertSame('tmonier_punchout.health.refused_requests.refused', $summary->getMessage());
        self::assertSame(['%refused%' => '12', '%total%' => '20'], $summary->getParameters());
    }

    public function testAHealthySummaryGivesTheCountsToo(): void
    {
        $summary = $this->check(100, 9)->run()->summary;

        self::assertInstanceOf(TranslatableMessage::class, $summary);
        self::assertSame('tmonier_punchout.health.refused_requests.ok', $summary->getMessage());
        self::assertSame(['%refused%' => '9', '%total%' => '100'], $summary->getParameters());
    }

    public function testBeyondFiveHundredTheSummarySaysMoreThanFiveHundred(): void
    {
        $summary = $this->check(900, 501)->run()->summary;

        self::assertInstanceOf(TranslatableMessage::class, $summary);
        self::assertSame(['%refused%' => '500+', '%total%' => '500+'], $summary->getParameters());
    }

    public function testFiveHundredRefusedRequestsAreCountedExactly(): void
    {
        $summary = $this->check(500, 500)->run()->summary;

        self::assertInstanceOf(TranslatableMessage::class, $summary);
        self::assertSame(['%refused%' => '500', '%total%' => '500'], $summary->getParameters());
    }

    public function testTheWindowIsTheLast24Hours(): void
    {
        $counter = $this->createMock(RefusedRequestCounterInterface::class);
        $counter->expects(self::once())->method('since')
            ->with(new \DateTimeImmutable('2026-12-14 12:00:00'))
            ->willReturn(new RefusedRequestCount(0, 0));

        (new RefusedRequestsCheck($counter, new MockClock('2026-12-15 12:00:00')))->run();
    }

    public function testARefusedRequestsResultLinksToTheLog(): void
    {
        $result = $this->check(20, 10)->run();

        self::assertNotNull($result->action);
        self::assertSame('tmonier_punchout_admin_message_log_index', $result->action->route);
    }

    public function testTheProbeBelongsToThePluginsCategoryWithAFixedIdentifier(): void
    {
        $check = $this->check(0, 0);

        self::assertSame('punchout.refused_requests', $check->identifier());
        self::assertSame(HealthCategory::Plugins, $check->category());
    }

    public function testAFailingQueryMakesTheProbeUnknownWithoutTheCause(): void
    {
        $counter = $this->createStub(RefusedRequestCounterInterface::class);
        $counter->method('since')->willThrowException(new \RuntimeException('Connection refused to db.internal:3306'));

        $reports = (new HealthCheckRunner([new RefusedRequestsCheck($counter, new MockClock('2026-12-15 12:00:00'))], new NullLogger()))->run();

        self::assertSame(HealthStatus::Unknown, $reports[0]->result->status);
    }

    private function check(int $total, int $refused): RefusedRequestsCheck
    {
        $counter = $this->createStub(RefusedRequestCounterInterface::class);
        $counter->method('since')->willReturn(new RefusedRequestCount($total, $refused));

        return new RefusedRequestsCheck($counter, new MockClock('2026-12-15 12:00:00'));
    }
}
