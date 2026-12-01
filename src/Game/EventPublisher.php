<?php
declare(strict_types=1);

namespace Pyx\Game;

interface EventPublisher
{
    public function publish(GameEvent $event): void;
}
