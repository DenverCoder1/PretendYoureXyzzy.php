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
        public string $code,
        public array $blackCards,
        public array $whiteCards,
        public bool $isBaseDeck = false,
        public int $weight = 0,
        public ?string $deckToken = null,
    ) {
        if ($name === "") {
            throw new InvalidArgumentException("A card set name is required.");
        }
        if (!Code::isValid($code)) {
            throw new InvalidArgumentException(
                "A card set code must contain 1 to 20 letters, numbers, spaces, or punctuation characters.",
            );
        }
        foreach ($blackCards as $card) {
            if (!($card instanceof BlackCard)) {
                throw new \TypeError(
                    "All black cards must be BlackCard instances.",
                );
            }
        }
        foreach ($whiteCards as $card) {
            if (!($card instanceof WhiteCard)) {
                throw new \TypeError(
                    "All white cards must be WhiteCard instances.",
                );
            }
        }
    }

    /** @return array{id:int,name:string,description:string,code:string,blackCardsInDeck:int,whiteCardsInDeck:int,isBaseDeck:bool,weight:int,deckToken?:string} */
    public function toArray(): array
    {
        $result = [
            "id" => $this->id,
            "name" => $this->name,
            "description" => $this->description,
            "code" => $this->code,
            "blackCardsInDeck" => count($this->blackCards),
            "whiteCardsInDeck" => count($this->whiteCards),
            "isBaseDeck" => $this->isBaseDeck,
            "weight" => $this->weight,
        ];
        if ($this->deckToken !== null) {
            $result["deckToken"] = $this->deckToken;
        }
        return $result;
    }
}
