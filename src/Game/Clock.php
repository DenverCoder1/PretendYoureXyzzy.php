<?php
declare(strict_types=1);

namespace Pyx\Game;

interface Clock
{
    public function now(): float;
}
