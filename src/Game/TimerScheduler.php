<?php
declare(strict_types=1);

namespace Pyx\Game;

interface TimerScheduler
{
    /** @param callable():void $callback */
    public function schedule(float $delaySeconds, callable $callback): mixed;

    public function cancel(mixed $timer): void;
}
