<?php
declare(strict_types=1);

namespace Pyx\Game;

enum ErrorCode: string
{
    case ACCESS_DENIED = 'ad';
    case ALREADY_STARTED = 'as';
    case ALREADY_STOPPED = 'aS';
    case DO_NOT_HAVE_CARD = 'dnhc';
    case GAME_FULL = 'gf';
    case INVALID_CARD = 'ic';
    case INVALID_GAME = 'ig';
    case NOT_ENOUGH_CARDS = 'nec';
    case NOT_ENOUGH_PLAYERS = 'nep';
    case NOT_GAME_HOST = 'ngh';
    case NOT_IN_THAT_GAME = 'nitg';
    case NOT_JUDGE = 'nj';
    case NOT_YOUR_TURN = 'nyt';
    case PLAYED_ALL_CARDS = 'pac';
    case WRONG_PASSWORD = 'wp';
}
