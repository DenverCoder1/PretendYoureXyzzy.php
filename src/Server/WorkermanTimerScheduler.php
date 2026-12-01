<?php
declare(strict_types=1);

namespace Pyx\Server;

use Pyx\Game\TimerScheduler;
use Workerman\Timer;

final class WorkermanTimerScheduler implements TimerScheduler
{
    public function schedule(float $delaySeconds, callable $callback): mixed
    {
        return Timer::add($delaySeconds, $callback, [], false);
    }

    public function cancel(mixed $timer): void
    {
        if (is_int($timer)) {
            Timer::del($timer);
        }
    }
}
