<?php

declare(strict_types=1);

namespace Tests\Tmonier\SyliusPunchoutCxmlPlugin\Functional\Health;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckReport;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckRunner;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthStatus;

/**
 * The probe as the health page runs it: through the runner of the health plugin, against the test application.
 */
final class HealthProbeTest extends KernelTestCase
{
    use MessageLogTestTrait;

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

    public function testTheProbeIsOkWhenNoRequestIsRefused(): void
    {
        $this->log(200, $this->ago('-1 hour'), 20);

        self::assertSame(HealthStatus::Ok, $this->probeStatus());
    }

    public function testTenRefusedRequestsOfAHundredMakeTheProbeWarn(): void
    {
        $this->log(401, $this->ago('-1 hour'), 10);
        $this->log(200, $this->ago('-1 hour'), 90);

        self::assertSame(HealthStatus::Warning, $this->probeStatus());
    }

    public function testHalfOfTwentyMessagesRefusedMakesTheProbeCritical(): void
    {
        $this->log(401, $this->ago('-1 hour'), 10);
        $this->log(200, $this->ago('-1 hour'), 10);

        self::assertSame(HealthStatus::Critical, $this->probeStatus());
    }

    public function testRefusedRequestsOlderThanADayAreForgotten(): void
    {
        $this->log(401, $this->ago('-25 hours'), 30);

        self::assertSame(HealthStatus::Ok, $this->probeStatus());
    }

    private function ago(string $modifier): string
    {
        return (new \DateTimeImmutable($modifier))->format('Y-m-d H:i:s');
    }

    private function probeStatus(): ?HealthStatus
    {
        $runner = self::getContainer()->get('tmonier_sylius_platform_health.runner');
        self::assertInstanceOf(HealthCheckRunner::class, $runner);

        foreach ($runner->run() as $report) {
            self::assertInstanceOf(HealthCheckReport::class, $report);
            if ('punchout.refused_requests' === $report->identifier) {
                return $report->result->status;
            }
        }

        return null;
    }
}
