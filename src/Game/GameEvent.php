<?php
declare(strict_types=1);

namespace Pyx\Game;

final readonly class GameEvent
{
    /** @param array<string,mixed> $data @param list<string>|null $recipients */
    public function __construct(
        public int $gameId,
        public string $name,
        public array $data = [],
        public ?array $recipients = null,
    ) {
    }
}
