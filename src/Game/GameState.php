<?php
declare(strict_types=1);

namespace Pyx\Game;

enum GameState: string
{
    case LOBBY = 'l';
    case PLAYING = 'p';
    case JUDGING = 'j';
    case ROUND_OVER = 'ro';
}
