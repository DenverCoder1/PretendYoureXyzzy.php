<?php
declare(strict_types=1);

namespace Pyx\Game;

use Pyx\Deck\WhiteCard;

final class Player
{
    public int $score = 0;
    public int $skipCount = 0;
    public readonly Hand $hand;

    public function __construct(public readonly string $nickname)
    {
        if ($nickname === "") {
            throw new \InvalidArgumentException("A nickname is required.");
        }
        $this->hand = new Hand();
    }

    public function addCard(WhiteCard $card): void
    {
        $this->hand->add($card);
    }
}
