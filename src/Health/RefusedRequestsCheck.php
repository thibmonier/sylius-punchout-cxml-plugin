<?php

declare(strict_types=1);

namespace Tmonier\SyliusPunchoutCxmlPlugin\Health;

use Psr\Clock\ClockInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthActionLink;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCategory;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthCheckInterface;
use Tmonier\SyliusPlatformHealthPlugin\Health\HealthResult;
use Tmonier\SyliusPunchoutCxmlPlugin\Log\RefusedRequestCounterInterface;

/**
 * Are the procurement systems refused (wrong shared secret, disabled buyer)? Counts the messages of the log answered with
 * a status of 400 or more over the last 24 hours: one aggregate query on the created_at index, no entity loaded.
 * The summary gives counts only, never a buyer, a payload or an address.
 * Loaded only when the health plugin is installed: this class implements its interface.
 */
final readonly class RefusedRequestsCheck implements HealthCheckInterface
{
    private const COUNT_LIMIT = 500;

    private const WARNING_AT = 10;

    /** The rate only means something over enough messages. */
    private const CRITICAL_MIN_MESSAGES = 20;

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
        $count = $this->counter->since($this->clock->now()->modify('-24 hours'));
        $parameters = ['%refused%' => $this->capped($count->refused), '%total%' => $this->capped($count->total)];
        if ($count->refused < self::WARNING_AT) {
            return HealthResult::ok(new TranslatableMessage('tmonier_punchout.health.refused_requests.ok', $parameters));
        }

        $summary = new TranslatableMessage('tmonier_punchout.health.refused_requests.refused', $parameters);
        $action = new HealthActionLink('tmonier_punchout_admin_message_log_index');
        $critical = $count->total >= self::CRITICAL_MIN_MESSAGES && $count->refused * 2 >= $count->total;

        return $critical ? HealthResult::critical($summary, action: $action) : HealthResult::warning($summary, action: $action);
    }

    private function capped(int $count): string
    {
        return $count > self::COUNT_LIMIT ? self::COUNT_LIMIT . '+' : (string) $count;
    }
}
