<?php
declare(strict_types=1);

namespace Pyx\Deck;

use InvalidArgumentException;

final readonly class BlackCard
{
    public function __construct(
        public int $id,
        public string $text,
        public int $pick,
        public int $draw,
        public string $code,
    ) {
        if ($pick < 1 || $pick > 3) {
            throw new InvalidArgumentException(
                "A black card PICK value must be between 1 and 3.",
            );
        }
        if ($draw < 0) {
            throw new InvalidArgumentException(
                "A black card DRAW value cannot be negative.",
            );
        }
    }

    /** @return array{cid:int,T:string,PK:int,D:int,C:string} */
    public function toArray(): array
    {
        return [
            "cid" => $this->id,
            "T" => $this->text,
            "PK" => $this->pick,
            "D" => $this->draw,
            "C" => $this->code,
        ];
    }
}
