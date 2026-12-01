<?php
declare(strict_types=1);

namespace Pyx\Deck;

use InvalidArgumentException;

final readonly class CardSet
{
    /** @param list<BlackCard> $blackCards @param list<WhiteCard> $whiteCards */
    public function __construct(
        public int $id,
        public string $name,
        public string $description,
        public string $watermark,
        public array $blackCards,
        public array $whiteCards,
        public bool $isBaseDeck = false,
        public int $weight = 0,
    ) {
        if ($name === '') {
            throw new InvalidArgumentException('A card set name is required.');
        }
        if (preg_match('/^[A-Z0-9]{5}$/', $watermark) !== 1) {
            throw new InvalidArgumentException('A card set watermark must be five uppercase alphanumeric characters.');
        }
        foreach ($blackCards as $card) {
            if (!$card instanceof BlackCard) {
                throw new \TypeError('All black cards must be BlackCard instances.');
            }
        }
        foreach ($whiteCards as $card) {
            if (!$card instanceof WhiteCard) {
                throw new \TypeError('All white cards must be WhiteCard instances.');
            }
        }
    }

    /** @return array{id:int,name:string,description:string,watermark:string,blackCardsInDeck:int,whiteCardsInDeck:int,isBaseDeck:bool,weight:int} */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'watermark' => $this->watermark,
            'blackCardsInDeck' => count($this->blackCards),
            'whiteCardsInDeck' => count($this->whiteCards),
            'isBaseDeck' => $this->isBaseDeck,
            'weight' => $this->weight,
        ];
    }
}
