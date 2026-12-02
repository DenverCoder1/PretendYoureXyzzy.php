<?php
declare(strict_types=1);

namespace Pyx\Deck;

final readonly class WhiteCard
{
    public function __construct(
        public int $id,
        public string $text,
        public string $code,
        public bool $isWriteIn = false,
    ) {}

    public function withWriteIn(string $text): self
    {
        if (!$this->isWriteIn) {
            throw new \LogicException(
                "Only write-in cards can be assigned custom text.",
            );
        }

        return new self($this->id, $text, $this->code, true);
    }

    public function clearWriteIn(): self
    {
        return $this->isWriteIn
            ? new self($this->id, "", $this->code, true)
            : $this;
    }

    /** @return array{cid:int,T:string,C:string,wi:bool} */
    public function toArray(): array
    {
        return [
            "cid" => $this->id,
            "T" => $this->text,
            "C" => $this->code,
            "wi" => $this->isWriteIn,
        ];
    }
}
