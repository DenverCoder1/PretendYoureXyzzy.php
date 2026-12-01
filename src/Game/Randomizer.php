<?php
declare(strict_types=1);

namespace Pyx\Game;

interface Randomizer
{
    public function int(int $min, int $max): int;

    /** @template T @param list<T> $values @return list<T> */
    public function shuffle(array $values): array;
}
