<?php

declare(strict_types=1);

namespace App\Pdf;

use App\Repository\ClientRepository;
use App\Repository\CompanyRepository;
use App\Repository\DocumentRepository;
use PDO;

/** 保存済みの書類を PDF にする (画面・CLI 共通) */
final class DocumentPdf
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return array{PdfResult, array<string,mixed>}|null 他の事業者の書類なら null */
    public function render(int $orgId, int $documentId): ?array
    {
        $docs = new DocumentRepository($this->pdo);
        $doc = $docs->find($orgId, $documentId);
        if ($doc === null) {
            return null;
        }
        [$company, $client] = $this->parties($orgId, $doc);
        $result = (new PdfRenderer())->render($doc, $docs->lines($documentId), $docs->taxSummaries($documentId), $company, $client);
        return [$result, $doc];
    }

    /**
     * 発行済み・取消済みは発行時のスナップショット、下書きは現在の情報を使う
     * @param array<string,mixed> $doc
     * @return array{array<string,mixed>, array<string,mixed>}
     */
    private function parties(int $orgId, array $doc): array
    {
        if ($doc['status'] !== 'draft' && $doc['company_snapshot'] !== null && $doc['client_snapshot'] !== null) {
            return [
                json_decode((string) $doc['company_snapshot'], true, 16, JSON_THROW_ON_ERROR),
                json_decode((string) $doc['client_snapshot'], true, 16, JSON_THROW_ON_ERROR),
            ];
        }
        return [
            (new CompanyRepository($this->pdo))->get($orgId),
            (new ClientRepository($this->pdo))->find($orgId, (int) $doc['client_id']) ?? [],
        ];
    }
}
