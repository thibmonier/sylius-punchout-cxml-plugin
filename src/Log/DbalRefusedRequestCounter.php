<?php

declare(strict_types=1);

namespace Tmonier\SyliusPunchoutCxmlPlugin\Log;

final class DbalRefusedRequestCounter implements RefusedRequestCounterInterface
{
    public function since(\DateTimeImmutable $since): RefusedRequestCount
    {
        return new RefusedRequestCount(0, 0);
    }
}
