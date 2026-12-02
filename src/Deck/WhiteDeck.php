<?php
declare(strict_types=1);

namespace Pyx\Deck;

use Pyx\Game\Randomizer;

final class WhiteDeck
{
    /** @var list<WhiteCard> */
    private array $cards;
    /** @var list<WhiteCard> */
    private array $discard = [];

    /** @param list<WhiteCard> $cards */
    public function __construct(
        array $cards,
        private readonly Randomizer $randomizer,
    ) {
        $this->cards = $this->validateUnique($cards);
        $this->shuffle();
    }

    /** @return array{card:WhiteCard,reshuffled:bool} */
    public function draw(): array
    {
        $reshuffled = false;
        if ($this->cards === []) {
            $this->cards = $this->discard;
            $this->discard = [];
            if ($this->cards === []) {
                throw new DeckExhausted(
                    "The white deck has no drawable cards.",
                );
            }
            $this->shuffle();
            $reshuffled = true;
        }
        return [
            "card" =>
                array_pop($this->cards) ??
                throw new DeckExhausted(
                    "The white deck has no drawable cards.",
                ),
            "reshuffled" => $reshuffled,
        ];
    }

    public function discard(WhiteCard $card): void
    {
        $this->discard[] = $card->clearWriteIn();
    }

    private function shuffle(): void
    {
        $this->cards = $this->randomizer->shuffle($this->cards);
    }

    /** @param list<WhiteCard> $cards @return list<WhiteCard> */
    private function validateUnique(array $cards): array
    {
        $ids = [];
        foreach ($cards as $card) {
            if (!($card instanceof WhiteCard) || isset($ids[$card->id])) {
                throw new \InvalidArgumentException(
                    "White card IDs must be unique integers.",
                );
            }
            $ids[$card->id] = true;
        }
        return array_values($cards);
    }
}
