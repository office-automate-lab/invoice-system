<?php

declare(strict_types=1);

namespace App\Repository;

final class ItemRepository extends Repository
{
    public const FIELDS = ['code', 'name', 'unit', 'unit_price', 'tax_rate', 'note', 'is_active'];

    /** @return list<array<string,mixed>> */
    public function search(int $orgId, string $keyword = '', ?int $taxRate = null, bool $includeInactive = true): array
    {
        $sql = 'SELECT * FROM items WHERE organization_id = :org';
        $params = ['org' => $orgId];
        if ($keyword !== '') {
            $sql .= ' AND (name LIKE :k1 OR code LIKE :k2)';
            $params += ['k1' => self::like($keyword), 'k2' => self::like($keyword)];
        }
        if ($taxRate !== null) {
            $sql .= ' AND tax_rate = :rate';
            $params['rate'] = $taxRate;
        }
        if (!$includeInactive) {
            $sql .= ' AND is_active = 1';
        }
        return $this->all($sql . ' ORDER BY is_active DESC, code, id', $params);
    }

    /** @return array<string,mixed>|null */
    public function find(int $orgId, int $id): ?array
    {
        return $this->one('SELECT * FROM items WHERE id = :id AND organization_id = :org', ['id' => $id, 'org' => $orgId]);
    }

    /** @param array<string,mixed> $data */
    public function create(int $orgId, array $data): int
    {
        $cols = self::FIELDS;
        $this->run(
            'INSERT INTO items (organization_id, ' . implode(', ', $cols) . ') VALUES (:org, :' . implode(', :', $cols) . ')',
            ['org' => $orgId] + array_intersect_key($data, array_flip($cols))
        );
        return (int) $this->pdo->lastInsertId();
    }

    /** @param array<string,mixed> $data */
    public function update(int $orgId, int $id, array $data): void
    {
        $sets = implode(', ', array_map(static fn ($c) => "{$c} = :{$c}", self::FIELDS));
        $this->run(
            "UPDATE items SET {$sets} WHERE id = :id AND organization_id = :org",
            ['id' => $id, 'org' => $orgId] + array_intersect_key($data, array_flip(self::FIELDS))
        );
    }

    /** 書類で使われていても削除できる (明細には品名・単価をコピーして保存しているため) */
    public function delete(int $orgId, int $id): void
    {
        $this->run('DELETE FROM items WHERE id = :id AND organization_id = :org', ['id' => $id, 'org' => $orgId]);
    }
}
