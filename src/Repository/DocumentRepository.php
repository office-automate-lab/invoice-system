<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\DocumentType;

final class DocumentRepository extends Repository
{
    public const PER_PAGE = 50;

    private const SORTS = [
        'issue_date_desc' => 'd.issue_date DESC, d.id DESC',
        'issue_date_asc' => 'd.issue_date ASC, d.id ASC',
        'total_desc' => 'd.total DESC, d.id DESC',
        'due_date_asc' => 'd.due_date IS NULL, d.due_date ASC, d.id ASC',
        'number_desc' => 'd.doc_number IS NULL DESC, d.doc_number DESC, d.id DESC',
    ];

    /**
     * 一覧の検索条件を WHERE 句にする。並び順などの識別子はホワイトリストからだけ選ぶ。
     * @param array<string,string> $f type,status,payment,client_id,keyword,date_from,date_to
     * @return array{string, array<string,mixed>}
     */
    private function where(int $orgId, array $f, string $today): array
    {
        $w = ['d.organization_id = :org'];
        $p = ['org' => $orgId];
        if (($f['type'] ?? '') !== '' && DocumentType::tryFrom($f['type'])) {
            $w[] = 'd.doc_type = :type';
            $p['type'] = $f['type'];
        }
        if (in_array($f['status'] ?? '', ['draft', 'issued', 'canceled'], true)) {
            $w[] = 'd.status = :status';
            $p['status'] = $f['status'];
        }
        $payment = $f['payment'] ?? '';
        if (in_array($payment, ['unpaid', 'partial', 'paid', 'overdue', 'outstanding'], true)) {
            $w[] = "d.doc_type = 'invoice' AND d.status = 'issued'";
            $w[] = match ($payment) {
                'paid' => 'd.paid_amount >= d.total',
                'overdue' => 'd.paid_amount < d.total AND d.due_date < :today',
                'partial' => 'd.paid_amount > 0 AND d.paid_amount < d.total AND (d.due_date IS NULL OR d.due_date >= :today)',
                'unpaid' => 'd.paid_amount = 0 AND d.total > 0 AND (d.due_date IS NULL OR d.due_date >= :today)',
                'outstanding' => 'd.paid_amount < d.total',
            };
            if (in_array($payment, ['overdue', 'partial', 'unpaid'], true)) {
                $p['today'] = $today;
            }
        }
        if (preg_match('/^[1-9]\d{0,9}$/', $f['client_id'] ?? '')) {
            $w[] = 'd.client_id = :client';
            $p['client'] = (int) $f['client_id'];
        }
        if (($f['keyword'] ?? '') !== '') {
            $w[] = '(d.doc_number LIKE :k1 OR d.title LIKE :k2 OR c.name LIKE :k3)';
            $like = self::like($f['keyword']);
            $p += ['k1' => $like, 'k2' => $like, 'k3' => $like];
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['date_from'] ?? '')) {
            $w[] = 'd.issue_date >= :from';
            $p['from'] = $f['date_from'];
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['date_to'] ?? '')) {
            $w[] = 'd.issue_date <= :to';
            $p['to'] = $f['date_to'];
        }
        return [implode(' AND ', $w), $p];
    }

    /**
     * @param array<string,string> $filters
     * @return list<array<string,mixed>>
     */
    public function search(int $orgId, array $filters, string $today, int $page = 1, ?int $limit = self::PER_PAGE): array
    {
        [$where, $params] = $this->where($orgId, $filters, $today);
        $order = self::SORTS[$filters['sort'] ?? ''] ?? self::SORTS['issue_date_desc'];
        $sql = "SELECT d.*, c.name AS client_name, c.honorific AS client_honorific
                FROM documents d JOIN clients c ON c.id = d.client_id
                WHERE {$where} ORDER BY {$order}";
        if ($limit !== null) {
            $sql .= ' LIMIT ' . (int) $limit . ' OFFSET ' . (max(1, $page) - 1) * (int) $limit;
        }
        return $this->all($sql, $params);
    }

    /** @param array<string,string> $filters @return array{count:int,total:int,outstanding:int} */
    public function aggregate(int $orgId, array $filters, string $today): array
    {
        [$where, $params] = $this->where($orgId, $filters, $today);
        $row = $this->one(
            "SELECT COUNT(*) AS count, COALESCE(SUM(CASE WHEN d.status = 'issued' THEN d.total END), 0) AS total,
                    COALESCE(SUM(CASE WHEN d.doc_type = 'invoice' AND d.status = 'issued' THEN d.total - d.paid_amount END), 0) AS outstanding
             FROM documents d JOIN clients c ON c.id = d.client_id WHERE {$where}",
            $params
        ) ?? [];
        return ['count' => (int) ($row['count'] ?? 0), 'total' => (int) ($row['total'] ?? 0), 'outstanding' => (int) ($row['outstanding'] ?? 0)];
    }

    /** 書類 1 件。他の事業者の書類は null (= 404) @return array<string,mixed>|null */
    public function find(int $orgId, int $id, bool $forUpdate = false): ?array
    {
        return $this->one(
            'SELECT d.*, c.name AS client_name, c.honorific AS client_honorific
             FROM documents d JOIN clients c ON c.id = d.client_id
             WHERE d.id = :id AND d.organization_id = :org' . ($forUpdate ? ' FOR UPDATE' : ''),
            ['id' => $id, 'org' => $orgId]
        );
    }

    /** @return list<array<string,mixed>> */
    public function lines(int $documentId): array
    {
        return $this->all('SELECT * FROM document_lines WHERE document_id = :id ORDER BY line_no', ['id' => $documentId]);
    }

    /** @return list<array<string,mixed>> */
    public function taxSummaries(int $documentId): array
    {
        return $this->all(
            'SELECT tax_rate, taxable_amount, tax_amount FROM document_tax_summaries WHERE document_id = :id ORDER BY tax_rate DESC',
            ['id' => $documentId]
        );
    }

    /**
     * @param array<string,mixed> $header
     * @param array{subtotal:int,tax_total:int,total:int} $totals
     */
    public function insert(int $orgId, array $header, array $totals, int $userId, ?int $sourceId): int
    {
        $this->run(
            'INSERT INTO documents (organization_id, doc_type, status, client_id, title, issue_date, due_date, valid_until,
                delivery_date, receipt_purpose, price_mode, rounding_mode, subtotal, tax_total, total, notes,
                source_document_id, created_by)
             VALUES (:org, :doc_type, \'draft\', :client_id, :title, :issue_date, :due_date, :valid_until,
                :delivery_date, :receipt_purpose, :price_mode, :rounding_mode, :subtotal, :tax_total, :total, :notes,
                :source, :user)',
            [
                'org' => $orgId, 'doc_type' => $header['doc_type'], 'client_id' => $header['client_id'],
                'title' => $header['title'], 'issue_date' => $header['issue_date'], 'due_date' => $header['due_date'],
                'valid_until' => $header['valid_until'], 'delivery_date' => $header['delivery_date'],
                'receipt_purpose' => $header['receipt_purpose'], 'price_mode' => $header['price_mode'],
                'rounding_mode' => $header['rounding_mode'], 'subtotal' => $totals['subtotal'],
                'tax_total' => $totals['tax_total'], 'total' => $totals['total'], 'notes' => $header['notes'],
                'source' => $sourceId, 'user' => $userId,
            ]
        );
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * 下書きだけ更新できる (WHERE status = 'draft')。
     * @param array<string,mixed> $header
     * @param array{subtotal:int,tax_total:int,total:int} $totals
     */
    public function updateDraft(int $orgId, int $id, array $header, array $totals): bool
    {
        return $this->run(
            'UPDATE documents SET client_id = :client_id, title = :title, issue_date = :issue_date, due_date = :due_date,
                valid_until = :valid_until, delivery_date = :delivery_date, receipt_purpose = :receipt_purpose,
                price_mode = :price_mode, rounding_mode = :rounding_mode, subtotal = :subtotal, tax_total = :tax_total,
                total = :total, notes = :notes
             WHERE id = :id AND organization_id = :org AND status = \'draft\'',
            [
                'client_id' => $header['client_id'], 'title' => $header['title'], 'issue_date' => $header['issue_date'],
                'due_date' => $header['due_date'], 'valid_until' => $header['valid_until'],
                'delivery_date' => $header['delivery_date'], 'receipt_purpose' => $header['receipt_purpose'],
                'price_mode' => $header['price_mode'], 'rounding_mode' => $header['rounding_mode'],
                'subtotal' => $totals['subtotal'], 'tax_total' => $totals['tax_total'], 'total' => $totals['total'],
                'notes' => $header['notes'], 'id' => $id, 'org' => $orgId,
            ]
        ) >= 0;
    }

    /** @param list<array<string,mixed>> $lines */
    public function replaceLines(int $documentId, array $lines): void
    {
        $this->run('DELETE FROM document_lines WHERE document_id = :id', ['id' => $documentId]);
        $st = $this->pdo->prepare(
            'INSERT INTO document_lines (document_id, line_no, item_id, description, quantity, unit, unit_price, tax_rate, amount)
             VALUES (:doc, :no, :item, :description, :quantity, :unit, :unit_price, :tax_rate, :amount)'
        );
        foreach ($lines as $i => $l) {
            $st->execute([
                'doc' => $documentId, 'no' => $i + 1, 'item' => $l['item_id'] ?? null, 'description' => $l['description'],
                'quantity' => $l['quantity'], 'unit' => $l['unit'], 'unit_price' => $l['unit_price'],
                'tax_rate' => $l['tax_rate'], 'amount' => $l['amount'],
            ]);
        }
    }

    /** @param array<int,array{taxable:int,tax:int,gross:int}> $summaries */
    public function replaceTaxSummaries(int $documentId, array $summaries): void
    {
        $this->run('DELETE FROM document_tax_summaries WHERE document_id = :id', ['id' => $documentId]);
        $st = $this->pdo->prepare(
            'INSERT INTO document_tax_summaries (document_id, tax_rate, taxable_amount, tax_amount) VALUES (:doc, :rate, :taxable, :tax)'
        );
        foreach ($summaries as $rate => $s) {
            $st->execute(['doc' => $documentId, 'rate' => $rate, 'taxable' => $s['taxable'], 'tax' => $s['tax']]);
        }
    }

    /**
     * 次の書類番号。document_sequences の行をロックするので、呼び出し側はトランザクション内で使うこと。
     */
    public function nextNumber(int $orgId, DocumentType $type, int $year): string
    {
        $this->run(
            'INSERT IGNORE INTO document_sequences (organization_id, doc_type, year, last_number) VALUES (:org, :type, :year, 0)',
            ['org' => $orgId, 'type' => $type->value, 'year' => $year]
        );
        $last = (int) $this->scalar(
            'SELECT last_number FROM document_sequences WHERE organization_id = :org AND doc_type = :type AND year = :year FOR UPDATE',
            ['org' => $orgId, 'type' => $type->value, 'year' => $year]
        );
        $next = $last + 1;
        $this->run(
            'UPDATE document_sequences SET last_number = :n WHERE organization_id = :org AND doc_type = :type AND year = :year',
            ['n' => $next, 'org' => $orgId, 'type' => $type->value, 'year' => $year]
        );
        return sprintf('%s-%04d-%04d', $type->prefix(), $year, $next);
    }

    /** @param array<string,mixed> $company @param array<string,mixed> $client */
    public function markIssued(int $orgId, int $id, string $number, array $company, array $client): void
    {
        $this->run(
            'UPDATE documents SET status = \'issued\', doc_number = :number, issued_at = NOW(),
                company_snapshot = :company, client_snapshot = :client
             WHERE id = :id AND organization_id = :org AND status = \'draft\'',
            [
                'number' => $number,
                'company' => json_encode($company, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'client' => json_encode($client, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'id' => $id, 'org' => $orgId,
            ]
        );
    }

    public function markCanceled(int $orgId, int $id): void
    {
        $this->run(
            'UPDATE documents SET status = \'canceled\', canceled_at = NOW() WHERE id = :id AND organization_id = :org AND status = \'issued\'',
            ['id' => $id, 'org' => $orgId]
        );
    }

    public function deleteDraft(int $orgId, int $id): void
    {
        $this->run('DELETE FROM documents WHERE id = :id AND organization_id = :org AND status = \'draft\'', ['id' => $id, 'org' => $orgId]);
    }

    public function setPaidAmount(int $orgId, int $id, int $paid): void
    {
        $this->run('UPDATE documents SET paid_amount = :paid WHERE id = :id AND organization_id = :org', [
            'paid' => $paid, 'id' => $id, 'org' => $orgId,
        ]);
    }

    /** 変換元と、この書類から作られた書類 @return list<array<string,mixed>> */
    public function related(int $orgId, int $id, ?int $sourceId): array
    {
        return $this->all(
            'SELECT id, doc_type, doc_number, status, issue_date, total, source_document_id FROM documents
             WHERE organization_id = :org AND (source_document_id = :id OR id = :source) ORDER BY id',
            ['org' => $orgId, 'id' => $id, 'source' => $sourceId ?? 0]
        );
    }

    /** 取引先の取引履歴 @return list<array<string,mixed>> */
    public function byClient(int $orgId, int $clientId): array
    {
        return $this->all(
            'SELECT * FROM documents WHERE organization_id = :org AND client_id = :client ORDER BY issue_date DESC, id DESC',
            ['org' => $orgId, 'client' => $clientId]
        );
    }
}
