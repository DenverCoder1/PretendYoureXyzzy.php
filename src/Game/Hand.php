<?php
declare(strict_types=1);

namespace Pyx\Game;

use Pyx\Deck\WhiteCard;

final class Hand
{
    /** @var array<int,WhiteCard> */
    private array $cards = [];

    public function add(WhiteCard $card): void
    {
        if (isset($this->cards[$card->id])) {
            throw new \LogicException("A card cannot appear in a hand twice.");
        }
        $this->cards[$card->id] = $card;
    }

    public function has(int $cardId): bool
    {
        return isset($this->cards[$cardId]);
    }

    public function take(int $cardId): WhiteCard
    {
        if (!isset($this->cards[$cardId])) {
            throw new GameException(ErrorCode::DO_NOT_HAVE_CARD);
        }
        $card = $this->cards[$cardId];
        unset($this->cards[$cardId]);
        return $card;
    }

    /** @return list<WhiteCard> */
    public function cards(): array
    {
        return array_values($this->cards);
    }

    /** @return list<WhiteCard> */
    public function clear(): array
    {
        $cards = $this->cards();
        $this->cards = [];
        return $cards;
    }

    public function count(): int
    {
        return count($this->cards);
    }

    /** @return list<array{cid:int,T:string,C:string,wi:bool}> */
    public function toArray(): array
    {
        return array_map(
            static fn(WhiteCard $card): array => $card->toArray(),
            $this->cards(),
        );
    }
}
