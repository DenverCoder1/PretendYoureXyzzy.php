<?php
declare(strict_types=1);

namespace Pyx\Game;

final class SecureRandomizer implements Randomizer
{
    private \Random\Randomizer $randomizer;

    public function __construct()
    {
        $this->randomizer = new \Random\Randomizer();
    }

    public function int(int $min, int $max): int
    {
        return $this->randomizer->getInt($min, $max);
    }

    public function shuffle(array $values): array
    {
        return $this->randomizer->shuffleArray($values);
    }
}
