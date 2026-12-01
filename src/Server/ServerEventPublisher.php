<?php
declare(strict_types=1);

namespace Pyx\Server;

use Pyx\Game\EventPublisher;
use Pyx\Game\GameEvent;

final class ServerEventPublisher implements EventPublisher
{
    public function __construct(private readonly GameServer $server) {}

    public function publish(GameEvent $event): void
    {
        $this->server->publishGameEvent($event);
    }
}
