<?php

declare(strict_types=1);

namespace Tmonier\SyliusPunchoutCxmlPlugin\Log;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;

final readonly class DbalRefusedRequestCounter implements RefusedRequestCounterInterface
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    public function since(\DateTimeImmutable $since): RefusedRequestCount
    {
        $row = $this->connection->fetchNumeric(
            'SELECT COUNT(*), COALESCE(SUM(CASE WHEN status >= 400 THEN 1 ELSE 0 END), 0) FROM tmonier_punchout_message_log WHERE created_at >= ?',
            [$since],
            [Types::DATETIME_IMMUTABLE],
        );

        return false === $row ? new RefusedRequestCount(0, 0) : new RefusedRequestCount($this->integer($row[0]), $this->integer($row[1]));
    }

    /** The driver gives an int or a numeric string, according to the platform. */
    private function integer(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
