<?php

declare(strict_types=1);

namespace App\Repository;

/** ダッシュボードの集計。金額はすべて税込。 */
final class DashboardRepository extends Repository
{
    /** @return array<string,int> */
    public function kpis(int $orgId, string $monthStart, string $monthEnd, string $today): array
    {
        $invoiced = (int) $this->scalar(
            "SELECT COALESCE(SUM(total), 0) FROM documents
             WHERE organization_id = :org AND doc_type = 'invoice' AND status = 'issued' AND issue_date BETWEEN :s AND :e",
            ['org' => $orgId, 's' => $monthStart, 'e' => $monthEnd]
        );
        $received = (int) $this->scalar(
            "SELECT COALESCE(SUM(p.amount), 0) FROM payments p JOIN documents d ON d.id = p.document_id
             WHERE p.organization_id = :org AND d.status = 'issued' AND p.paid_on BETWEEN :s AND :e",
            ['org' => $orgId, 's' => $monthStart, 'e' => $monthEnd]
        );
        $row = $this->one(
            "SELECT COALESCE(SUM(total - paid_amount), 0) AS outstanding,
                    COUNT(CASE WHEN due_date < :today1 THEN 1 END) AS overdue_count,
                    COALESCE(SUM(CASE WHEN due_date < :today2 THEN total - paid_amount END), 0) AS overdue_amount,
                    COUNT(*) AS outstanding_count
             FROM documents
             WHERE organization_id = :org AND doc_type = 'invoice' AND status = 'issued' AND paid_amount < total",
            ['org' => $orgId, 'today1' => $today, 'today2' => $today]
        ) ?? [];
        $drafts = (int) $this->scalar(
            "SELECT COUNT(*) FROM documents WHERE organization_id = :org AND status = 'draft'",
            ['org' => $orgId]
        );
        return [
            'invoiced' => $invoiced,
            'received' => $received,
            'outstanding' => (int) ($row['outstanding'] ?? 0),
            'outstanding_count' => (int) ($row['outstanding_count'] ?? 0),
            'overdue_count' => (int) ($row['overdue_count'] ?? 0),
            'overdue_amount' => (int) ($row['overdue_amount'] ?? 0),
            'drafts' => $drafts,
        ];
    }

    /**
     * 月別の請求額 (発行日基準) と入金額 (入金日基準)
     * @return list<array{month:string,invoiced:int,received:int}>
     */
    public function monthly(int $orgId, string $fromMonthStart, int $months): array
    {
        $invoiced = $this->all(
            "SELECT DATE_FORMAT(issue_date, '%Y-%m') AS ym, SUM(total) AS amount FROM documents
             WHERE organization_id = :org AND doc_type = 'invoice' AND status = 'issued' AND issue_date >= :from
             GROUP BY ym",
            ['org' => $orgId, 'from' => $fromMonthStart]
        );
        $received = $this->all(
            "SELECT DATE_FORMAT(p.paid_on, '%Y-%m') AS ym, SUM(p.amount) AS amount
             FROM payments p JOIN documents d ON d.id = p.document_id
             WHERE p.organization_id = :org AND d.status = 'issued' AND p.paid_on >= :from GROUP BY ym",
            ['org' => $orgId, 'from' => $fromMonthStart]
        );
        $inv = array_column($invoiced, 'amount', 'ym');
        $rec = array_column($received, 'amount', 'ym');
        $out = [];
        $cursor = new \DateTimeImmutable($fromMonthStart);
        for ($i = 0; $i < $months; $i++) {
            $ym = $cursor->format('Y-m');
            $out[] = ['month' => $ym, 'invoiced' => (int) ($inv[$ym] ?? 0), 'received' => (int) ($rec[$ym] ?? 0)];
            $cursor = $cursor->modify('+1 month');
        }
        return $out;
    }

    /** 取引先別の請求額ランキング @return list<array<string,mixed>> */
    public function clientRanking(int $orgId, string $from, int $limit = 10): array
    {
        return $this->all(
            "SELECT c.id, c.name, SUM(d.total) AS amount, COUNT(*) AS invoices
             FROM documents d JOIN clients c ON c.id = d.client_id
             WHERE d.organization_id = :org AND d.doc_type = 'invoice' AND d.status = 'issued' AND d.issue_date >= :from
             GROUP BY c.id, c.name ORDER BY amount DESC, c.id LIMIT " . (int) $limit,
            ['org' => $orgId, 'from' => $from]
        );
    }

    /** 支払期限が近い・過ぎた未入金請求書 @return list<array<string,mixed>> */
    public function dueSoon(int $orgId, string $until, int $limit = 8): array
    {
        return $this->all(
            "SELECT d.id, d.doc_number, d.due_date, d.total, d.paid_amount, c.name AS client_name
             FROM documents d JOIN clients c ON c.id = d.client_id
             WHERE d.organization_id = :org AND d.doc_type = 'invoice' AND d.status = 'issued'
               AND d.paid_amount < d.total AND d.due_date <= :until
             ORDER BY d.due_date, d.id LIMIT " . (int) $limit,
            ['org' => $orgId, 'until' => $until]
        );
    }
}
