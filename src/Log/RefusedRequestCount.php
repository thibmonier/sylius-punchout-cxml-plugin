<?php

declare(strict_types=1);

namespace Tmonier\SyliusPunchoutCxmlPlugin\Log;

/** Messages of the log over a period: all of them, and those answered with a status of 400 or more. */
final readonly class RefusedRequestCount
{
    public function __construct(
        public int $total,
        public int $refused,
    ) {
    }
}
