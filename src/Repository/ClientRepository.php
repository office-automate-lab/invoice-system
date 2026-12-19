<?php

declare(strict_types=1);

namespace App\Repository;

final class ClientRepository extends Repository
{
    public const FIELDS = [
        'name', 'name_kana', 'honorific', 'department', 'contact_person', 'postal_code',
        'address1', 'address2', 'tel', 'email', 'note',
    ];

    /** @return list<array<string,mixed>> */
    public function search(int $orgId, string $keyword = ''): array
    {
        $sql = 'SELECT c.*,
                    (SELECT COUNT(*) FROM documents d WHERE d.client_id = c.id AND d.status <> \'canceled\') AS document_count,
                    (SELECT COALESCE(SUM(d.total - d.paid_amount), 0) FROM documents d
                      WHERE d.client_id = c.id AND d.doc_type = \'invoice\' AND d.status = \'issued\') AS receivable
                FROM clients c WHERE c.organization_id = :org';
        $params = ['org' => $orgId];
        if ($keyword !== '') {
            $sql .= ' AND (c.name LIKE :k1 OR c.name_kana LIKE :k2 OR c.tel LIKE :k3 OR c.email LIKE :k4 OR c.contact_person LIKE :k5)';
            $like = self::like($keyword);
            $params += ['k1' => $like, 'k2' => $like, 'k3' => $like, 'k4' => $like, 'k5' => $like];
        }
        return $this->all($sql . ' ORDER BY c.name_kana, c.id', $params);
    }

    /** 書類作成画面の選択肢用 @return list<array<string,mixed>> */
    public function options(int $orgId): array
    {
        return $this->all(
            'SELECT id, name, honorific, name_kana FROM clients WHERE organization_id = :org ORDER BY name_kana, id',
            ['org' => $orgId]
        );
    }

    /** @return array<string,mixed>|null */
    public function find(int $orgId, int $id): ?array
    {
        return $this->one('SELECT * FROM clients WHERE id = :id AND organization_id = :org', ['id' => $id, 'org' => $orgId]);
    }

    /** @param array<string,mixed> $data */
    public function create(int $orgId, array $data): int
    {
        $cols = self::FIELDS;
        $this->run(
            'INSERT INTO clients (organization_id, ' . implode(', ', $cols) . ') VALUES (:org, :' . implode(', :', $cols) . ')',
            ['org' => $orgId] + array_intersect_key($data, array_flip($cols))
        );
        return (int) $this->pdo->lastInsertId();
    }

    /** @param array<string,mixed> $data */
    public function update(int $orgId, int $id, array $data): void
    {
        $sets = implode(', ', array_map(static fn ($c) => "{$c} = :{$c}", self::FIELDS));
        $this->run(
            "UPDATE clients SET {$sets} WHERE id = :id AND organization_id = :org",
            ['id' => $id, 'org' => $orgId] + array_intersect_key($data, array_flip(self::FIELDS))
        );
    }

    public function hasDocuments(int $orgId, int $id): bool
    {
        return (bool) $this->scalar(
            'SELECT 1 FROM documents WHERE client_id = :id AND organization_id = :org LIMIT 1',
            ['id' => $id, 'org' => $orgId]
        );
    }

    public function delete(int $orgId, int $id): void
    {
        $this->run('DELETE FROM clients WHERE id = :id AND organization_id = :org', ['id' => $id, 'org' => $orgId]);
    }

    /** 取引先別の集計 (取引履歴の見出し用) @return array<string,int> */
    public function summary(int $orgId, int $id): array
    {
        $row = $this->one(
            "SELECT
                COALESCE(SUM(CASE WHEN doc_type = 'invoice' AND status = 'issued' THEN total END), 0) AS invoiced,
                COALESCE(SUM(CASE WHEN doc_type = 'invoice' AND status = 'issued' THEN paid_amount END), 0) AS paid,
                COUNT(CASE WHEN status <> 'canceled' THEN 1 END) AS documents
             FROM documents WHERE organization_id = :org AND client_id = :id",
            ['org' => $orgId, 'id' => $id]
        ) ?? [];
        return array_map('intval', $row);
    }
}
