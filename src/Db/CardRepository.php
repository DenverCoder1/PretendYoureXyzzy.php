<?php
declare(strict_types=1);

namespace Pyx\Db;

use PDO;

final class CardRepository
{
    public function __construct(private readonly PDO $pdo) {}

    /** @return list<array<string,mixed>> */
    public function sets(bool $includeInactive = true): array
    {
        $where = $includeInactive ? "" : " WHERE active = 1";
        return $this->pdo
            ->query(
                "SELECT s.id, s.name, s.description, s.code, s.weight, s.base_deck AS baseDeck,\n" .
                    "(SELECT COUNT(*) FROM black_cards b WHERE b.card_set_id = s.id) AS blackCardsInDeck,\n" .
                    "(SELECT COUNT(*) FROM white_cards w WHERE w.card_set_id = s.id) AS whiteCardsInDeck\n" .
                    "FROM card_sets s{$where} ORDER BY s.weight DESC, s.name",
            )
            ->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public function set(int $setId, bool $includeInactive = true): ?array
    {
        $where = $includeInactive ? "" : " AND active = 1";
        $statement = $this->pdo->prepare(
            "SELECT s.id, s.name, s.description, s.code, s.weight, s.base_deck AS baseDeck,\n" .
                "(SELECT COUNT(*) FROM black_cards b WHERE b.card_set_id = s.id) AS blackCardsInDeck,\n" .
                "(SELECT COUNT(*) FROM white_cards w WHERE w.card_set_id = s.id) AS whiteCardsInDeck\n" .
                "FROM card_sets s WHERE s.id = ?{$where}",
        );
        $statement->execute([$setId]);
        $set = $statement->fetch();
        return $set === false ? null : $set;
    }

    /** @return array{black:list<array<string,mixed>>,white:list<array<string,mixed>>} */
    public function cardsInSet(int $setId): array
    {
        $black = $this->pdo->prepare(
            "SELECT id, text, pick, draw FROM black_cards WHERE card_set_id = ?",
        );
        $black->execute([$setId]);
        $white = $this->pdo->prepare(
            "SELECT id, text FROM white_cards WHERE card_set_id = ?",
        );
        $white->execute([$setId]);
        return ["black" => $black->fetchAll(), "white" => $white->fetchAll()];
    }

    /** @return list<array<string,mixed>> */
    public function cards(
        int $setId,
        string $kind,
        int $page,
        int $pageSize,
    ): array {
        $table = $kind === "black" ? "black_cards" : "white_cards";
        $columns = $kind === "black" ? "id, text, pick, draw" : "id, text";
        $statement = $this->pdo->prepare(
            "SELECT {$columns} FROM {$table} WHERE card_set_id = ? ORDER BY id LIMIT ? OFFSET ?",
        );
        $statement->bindValue(1, $setId, PDO::PARAM_INT);
        $statement->bindValue(2, $pageSize, PDO::PARAM_INT);
        $statement->bindValue(3, ($page - 1) * $pageSize, PDO::PARAM_INT);
        $statement->execute();
        return $statement->fetchAll();
    }
}
