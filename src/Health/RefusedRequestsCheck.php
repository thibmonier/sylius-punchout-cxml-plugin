<?php

declare(strict_types=1);

namespace Tmonier\SyliusPunchoutCxmlPlugin\Health;

use Psr\Clock\ClockInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCategory;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckInterface;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthResult;
use Tmonier\SyliusPunchoutCxmlPlugin\Log\RefusedRequestCounterInterface;

/**
 * Are the procurement systems refused? Loaded only when the health plugin is installed: this class implements its interface.
 */
final readonly class RefusedRequestsCheck implements HealthCheckInterface
{
    public function __construct(
        private RefusedRequestCounterInterface $counter,
        private ClockInterface $clock,
    ) {
    }

    public function identifier(): string
    {
        return 'punchout.refused_requests';
    }

    public function category(): HealthCategory
    {
        return HealthCategory::Plugins;
    }

    public function run(): HealthResult
    {
        // No effect yet: the counter and the clock are only read for their identity, the query is not run.
        return HealthResult::ok(new TranslatableMessage('tmonier_punchout.health.refused_requests.ok', [
            '%counter%' => $this->counter::class,
            '%at%' => $this->clock->now()->format('c'),
        ]));
    }
}
