<?php

declare(strict_types=1);

namespace App\Repository;

final class PaymentRepository extends Repository
{
    /** @return list<array<string,mixed>> */
    public function byDocument(int $orgId, int $documentId): array
    {
        return $this->all(
            'SELECT p.*, u.name AS created_by_name FROM payments p JOIN users u ON u.id = p.created_by
             WHERE p.organization_id = :org AND p.document_id = :doc ORDER BY p.paid_on, p.id',
            ['org' => $orgId, 'doc' => $documentId]
        );
    }

    /** @return array<string,mixed>|null */
    public function find(int $orgId, int $id): ?array
    {
        return $this->one('SELECT * FROM payments WHERE id = :id AND organization_id = :org', ['id' => $id, 'org' => $orgId]);
    }

    public function create(int $orgId, int $documentId, string $paidOn, int $amount, string $method, string $note, int $userId): int
    {
        $this->run(
            'INSERT INTO payments (organization_id, document_id, paid_on, amount, method, note, created_by)
             VALUES (:org, :doc, :paid_on, :amount, :method, :note, :user)',
            ['org' => $orgId, 'doc' => $documentId, 'paid_on' => $paidOn, 'amount' => $amount,
             'method' => $method, 'note' => $note, 'user' => $userId]
        );
        return (int) $this->pdo->lastInsertId();
    }

    public function delete(int $orgId, int $id): void
    {
        $this->run('DELETE FROM payments WHERE id = :id AND organization_id = :org', ['id' => $id, 'org' => $orgId]);
    }

    public function sumByDocument(int $orgId, int $documentId): int
    {
        return (int) $this->scalar(
            'SELECT COALESCE(SUM(amount), 0) FROM payments WHERE organization_id = :org AND document_id = :doc',
            ['org' => $orgId, 'doc' => $documentId]
        );
    }

    /** 期間内の入金一覧 (入金管理画面) @return list<array<string,mixed>> */
    public function recent(int $orgId, int $limit = 20): array
    {
        return $this->all(
            'SELECT p.*, d.doc_number, d.id AS document_id, c.name AS client_name
             FROM payments p JOIN documents d ON d.id = p.document_id JOIN clients c ON c.id = d.client_id
             WHERE p.organization_id = :org ORDER BY p.paid_on DESC, p.id DESC LIMIT ' . (int) $limit,
            ['org' => $orgId]
        );
    }
}
