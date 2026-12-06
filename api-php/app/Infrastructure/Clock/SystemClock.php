<?php

declare(strict_types=1);

namespace App\Infrastructure\Clock;

use App\Domain\Auth\Clock;
use DateTimeImmutable;
use DateTimeZone;

final class SystemClock implements Clock
{
    public function agora(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone(self::FUSO));
    }

    public function hoje(): DateTimeImmutable
    {
        return $this->agora()->setTime(0, 0);
    }
}
