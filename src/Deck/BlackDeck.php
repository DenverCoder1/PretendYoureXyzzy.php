<?php
declare(strict_types=1);

namespace Pyx\Deck;

use Pyx\Game\Randomizer;

final class BlackDeck
{
    /** @var list<BlackCard> */
    private array $cards;
    /** @var list<BlackCard> */
    private array $discard = [];

    /** @param list<BlackCard> $cards */
    public function __construct(
        array $cards,
        private readonly Randomizer $randomizer,
    ) {
        $this->cards = $this->validateUnique($cards);
        $this->shuffle();
    }

    /** @return bool Whether the discard pile was reshuffled */
    public function draw(): array
    {
        if ($this->cards === []) {
            $this->cards = $this->discard;
            $this->discard = [];
            if ($this->cards === []) {
                throw new DeckExhausted("The black deck has no cards.");
            }
            $this->shuffle();
            return [$this->drawCard(), true];
        }
        return [$this->drawCard(), false];
    }

    public function discard(BlackCard $card): void
    {
        $this->discard[] = $card;
    }

    private function drawCard(): BlackCard
    {
        return array_pop($this->cards) ??
            throw new DeckExhausted("The black deck has no cards.");
    }

    private function shuffle(): void
    {
        $this->cards = $this->randomizer->shuffle($this->cards);
    }

    /** @param list<BlackCard> $cards @return list<BlackCard> */
    private function validateUnique(array $cards): array
    {
        $ids = [];
        foreach ($cards as $card) {
            if (!($card instanceof BlackCard) || isset($ids[$card->id])) {
                throw new \InvalidArgumentException(
                    "Black card IDs must be unique integers.",
                );
            }
            $ids[$card->id] = true;
        }
        return array_values($cards);
    }
}
