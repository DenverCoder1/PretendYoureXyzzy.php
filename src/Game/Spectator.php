<?php
declare(strict_types=1);

namespace Pyx\Game;

final readonly class Spectator
{
    public function __construct(public string $nickname)
    {
        if ($nickname === "") {
            throw new \InvalidArgumentException("A nickname is required.");
        }
    }

    /** @return array{N:string,sc:int,st:string} */
    public function toPlayerInfo(): array
    {
        return [
            "N" => $this->nickname,
            "sc" => 0,
            "st" => PlayerStatus::SPECTATOR->value,
        ];
    }
}
