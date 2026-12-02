<?php
declare(strict_types=1);

namespace Pyx\Server;

use PDO;
use Pyx\Db\CardRepository;
use Pyx\Deck\BlackCard;
use Pyx\Deck\CardSet;
use Pyx\Deck\WhiteCard;

final class CardLoader
{
    /** @return array<int,CardSet> */
    public static function load(PDO $pdo, bool $includeInactive): array
    {
        $repository = new CardRepository($pdo);
        $catalog = [];
        foreach ($repository->sets($includeInactive) as $meta) {
            $id = (int) $meta["id"];
            $cards = $repository->cardsInSet($id);
            $black = array_map(
                static fn(array $card): BlackCard => new BlackCard(
                    (int) $card["id"],
                    (string) $card["text"],
                    (int) $card["pick"],
                    (int) $card["draw"],
                    (string) $meta["code"],
                ),
                $cards["black"],
            );
            $white = array_map(
                static fn(array $card): WhiteCard => new WhiteCard(
                    (int) $card["id"],
                    (string) $card["text"],
                    (string) $meta["code"],
                ),
                $cards["white"],
            );
            $catalog[$id] = new CardSet(
                $id,
                (string) $meta["name"],
                (string) $meta["description"],
                (string) $meta["code"],
                $black,
                $white,
                (bool) $meta["baseDeck"],
                (int) $meta["weight"],
            );
        }
        return $catalog;
    }
}
