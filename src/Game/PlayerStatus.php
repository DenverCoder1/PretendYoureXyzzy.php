<?php
declare(strict_types=1);

namespace Pyx\Game;

enum PlayerStatus: string
{
    case HOST = "sh";
    case IDLE = "si";
    case JUDGE = "sj";
    case JUDGING = "sjj";
    case PLAYING = "sp";
    case WINNER = "sw";
    case SPECTATOR = "sv";
}
