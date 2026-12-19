<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;

/** SQL はリポジトリにだけ書く。値はすべてプレースホルダーで渡す。 */
abstract class Repository
{
    public function __construct(protected PDO $pdo)
    {
    }

    /** @param array<string,mixed> $params @return list<array<string,mixed>> */
    protected function all(string $sql, array $params = []): array
    {
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return $st->fetchAll();
    }

    /** @param array<string,mixed> $params @return array<string,mixed>|null */
    protected function one(string $sql, array $params = []): ?array
    {
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        $row = $st->fetch();
        return $row === false ? null : $row;
    }

    /** @param array<string,mixed> $params */
    protected function scalar(string $sql, array $params = []): mixed
    {
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        $v = $st->fetchColumn();
        return $v === false ? null : $v;
    }

    /** @param array<string,mixed> $params */
    protected function run(string $sql, array $params = []): int
    {
        $st = $this->pdo->prepare($sql);
        $st->execute($params);
        return $st->rowCount();
    }

    /** LIKE 検索用に % _ \ をエスケープする */
    protected static function like(string $keyword): string
    {
        return '%' . addcslashes($keyword, '%_\\') . '%';
    }
}
