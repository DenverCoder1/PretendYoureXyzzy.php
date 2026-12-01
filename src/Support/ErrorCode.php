<?php
declare(strict_types=1);

namespace Pyx\Support;

enum ErrorCode: string
{
    case AccessDenied = 'ad';
    case AlreadyStarted = 'as';
    case AlreadyStopped = 'aS';
    case BadOp = 'bo';
    case BadRequest = 'br';
    case Banned = 'B&';
    case CannotJoinAnotherGame = 'cjag';
    case Capslock = 'CL';
    case CustomSetCannotFind = 'cscf';
    case DoNotHaveCard = 'dnhc';
    case GameFull = 'gf';
    case InvalidCard = 'ic';
    case InvalidGame = 'ig';
    case InvalidIdCode = 'iid';
    case InvalidNick = 'in';
    case MessageTooLong = 'mtl';
    case NickInUse = 'niu';
    case NoCardSpecified = 'ncs';
    case NotEnoughCards = 'nec';
    case NotEnoughPlayers = 'nep';
    case NotGameHost = 'ngh';
    case NotInThatGame = 'nitg';
    case NotJudge = 'nj';
    case NotRegistered = 'nr';
    case NotYourTurn = 'nyt';
    case PlayedAllCards = 'pac';
    case RepeatMessage = 'rm';
    case ServerError = 'serr';
    case SessionExpired = 'se';
    case TooFast = 'tf';
    case TooManyGames = 'tmg';
    case TooManyUsers = 'tmu';
    case WrongPassword = 'wp';
}

class PyxException extends \RuntimeException
{
    public function __construct(public readonly ErrorCode $error, string $message = '', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message ?: $error->name, $code, $previous);
    }
}
