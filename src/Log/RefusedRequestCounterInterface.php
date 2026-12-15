<?php

declare(strict_types=1);

namespace Tmonier\SyliusPunchoutCxmlPlugin\Log;

interface RefusedRequestCounterInterface
{
    /** Read-only: counts the messages logged since the given date (included), no entity is loaded. */
    public function since(\DateTimeImmutable $since): RefusedRequestCount;
}
