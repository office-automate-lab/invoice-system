<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\DocumentInput;
use App\Domain\DocumentStatus;
use App\Domain\DocumentType;
use App\Domain\PaymentMethod;
use App\Domain\PaymentStatus;
use App\Domain\TaxCalculator;
use App\Repository\ClientRepository;
use App\Repository\CompanyRepository;
use App\Repository\DocumentRepository;
use App\Repository\PaymentRepository;
use PDO;

/**
 * 複数テーブルにまたがる書類の操作。すべてトランザクション内で行う。
 * 利用者に見せるエラーは \DomainException で投げる。
 */
final class DocumentService
{
    public function __construct(
        private PDO $pdo,
        private DocumentRepository $documents,
        private CompanyRepository $company,
        private ClientRepository $clients,
        private PaymentRepository $payments,
    ) {
    }

    public static function make(PDO $pdo): self
    {
        return new self(
            $pdo,
            new DocumentRepository($pdo),
            new CompanyRepository($pdo),
            new ClientRepository($pdo),
            new PaymentRepository($pdo),
        );
    }

    public function createDraft(int $orgId, int $userId, DocumentInput $in, ?int $sourceId = null): int
    {
        $this->assertValid($orgId, $in);
        return $this->transaction(function () use ($orgId, $userId, $in, $sourceId): int {
            $id = $this->documents->insert($orgId, $in->header, $this->totals($in), $userId, $sourceId);
            $this->documents->replaceLines($id, $in->lines);
            $this->documents->replaceTaxSummaries($id, $in->result->summaries);
            return $id;
        });
    }

    public function updateDraft(int $orgId, int $id, DocumentInput $in): void
    {
        $this->assertValid($orgId, $in);
        $this->transaction(function () use ($orgId, $id, $in): void {
            $doc = $this->lockDocument($orgId, $id);
            if ($doc['status'] !== DocumentStatus::Draft->value) {
                throw new \DomainException('発行済みの書類は編集できません。取消してから複製してください。');
            }
            if ($doc['doc_type'] !== $in->header['doc_type']) {
                throw new \DomainException('書類の種類は変更できません。');
            }
            $this->documents->updateDraft($orgId, $id, $in->header, $this->totals($in));
            $this->documents->replaceLines($id, $in->lines);
            $this->documents->replaceTaxSummaries($id, $in->result->summaries);
        });
    }

    /** 発行: 書類番号を採番し、自社・取引先情報をスナップショット保存する。 @return string 書類番号 */
    public function issue(int $orgId, int $id): string
    {
        return $this->transaction(function () use ($orgId, $id): string {
            $doc = $this->lockDocument($orgId, $id);
            if ($doc['status'] !== DocumentStatus::Draft->value) {
                throw new \DomainException('この書類は既に発行されています。');
            }
            if ($this->documents->lines($id) === []) {
                throw new \DomainException('明細がない書類は発行できません。');
            }
            $client = $this->clients->find($orgId, (int) $doc['client_id']);
            if ($client === null) {
                throw new \DomainException('取引先が見つかりません。');
            }
            $type = DocumentType::from($doc['doc_type']);
            $number = $this->documents->nextNumber($orgId, $type, (int) substr((string) $doc['issue_date'], 0, 4));
            $this->documents->markIssued($orgId, $id, $number, self::companySnapshot($this->company->get($orgId)), self::clientSnapshot($client));
            return $number;
        });
    }

    public function cancel(int $orgId, int $id): void
    {
        $this->transaction(function () use ($orgId, $id): void {
            $doc = $this->lockDocument($orgId, $id);
            if ($doc['status'] !== DocumentStatus::Issued->value) {
                throw new \DomainException('取消できるのは発行済みの書類だけです。');
            }
            if ((int) $doc['paid_amount'] > 0) {
                throw new \DomainException('入金が登録されている請求書は取消できません。先に入金の登録を削除してください。');
            }
            $this->documents->markCanceled($orgId, $id);
        });
    }

    public function deleteDraft(int $orgId, int $id): void
    {
        $this->transaction(function () use ($orgId, $id): void {
            $doc = $this->lockDocument($orgId, $id);
            if ($doc['status'] !== DocumentStatus::Draft->value) {
                throw new \DomainException('発行済みの書類は削除できません (取消のみ可能です)。');
            }
            $this->documents->deleteDraft($orgId, $id);
        });
    }

    /** 同じ種類の新しい下書きとして複製する */
    public function duplicate(int $orgId, int $userId, int $id, string $today): int
    {
        $doc = $this->documents->find($orgId, $id) ?? throw new \DomainException('書類が見つかりません。');
        return $this->copyAs($orgId, $userId, $doc, DocumentType::from($doc['doc_type']), $today);
    }

    /** 見積書 → 請求書 など、別の種類の下書きを作る */
    public function convert(int $orgId, int $userId, int $id, DocumentType $to, string $today): int
    {
        $doc = $this->documents->find($orgId, $id) ?? throw new \DomainException('書類が見つかりません。');
        $from = DocumentType::from($doc['doc_type']);
        if (!in_array($to, $from->convertibleTo(), true)) {
            throw new \DomainException("{$from->label()}から{$to->label()}は作成できません。");
        }
        if ($doc['status'] === DocumentStatus::Canceled->value) {
            throw new \DomainException('取消済みの書類からは作成できません。');
        }
        if ($to === DocumentType::Receipt) {
            if ($doc['status'] !== DocumentStatus::Issued->value) {
                throw new \DomainException('領収書は発行済みの請求書から作成できます。');
            }
            $status = PaymentStatus::determine((int) $doc['total'], (int) $doc['paid_amount'], $doc['due_date'], $today);
            if ($status !== PaymentStatus::Paid) {
                throw new \DomainException('領収書は入金済みの請求書から作成できます (現在: ' . $status->label() . ')。');
            }
        }
        return $this->copyAs($orgId, $userId, $doc, $to, $today);
    }

    /**
     * 入金を登録する。請求書の行をロックし、残額を超える入金は拒否する。
     */
    public function addPayment(int $orgId, int $userId, int $documentId, string $paidOn, int $amount, string $method, string $note): int
    {
        if ($amount <= 0) {
            throw new \DomainException('入金額は 1 円以上で入力してください。');
        }
        if (PaymentMethod::tryFrom($method) === null) {
            throw new \DomainException('入金方法を選択してください。');
        }
        return $this->transaction(function () use ($orgId, $userId, $documentId, $paidOn, $amount, $method, $note): int {
            $doc = $this->lockDocument($orgId, $documentId);
            if ($doc['doc_type'] !== DocumentType::Invoice->value || $doc['status'] !== DocumentStatus::Issued->value) {
                throw new \DomainException('入金は発行済みの請求書にだけ登録できます。');
            }
            $remaining = (int) $doc['total'] - (int) $doc['paid_amount'];
            if ($amount > $remaining) {
                throw new \DomainException('入金額が未入金額 (' . number_format($remaining) . ' 円) を超えています。');
            }
            $paymentId = $this->payments->create($orgId, $documentId, $paidOn, $amount, $method, $note, $userId);
            $this->documents->setPaidAmount($orgId, $documentId, $this->payments->sumByDocument($orgId, $documentId));
            return $paymentId;
        });
    }

    /** @return int 入金を削除した請求書の ID */
    public function deletePayment(int $orgId, int $paymentId): int
    {
        return $this->transaction(function () use ($orgId, $paymentId): int {
            $payment = $this->payments->find($orgId, $paymentId) ?? throw new \DomainException('入金データが見つかりません。');
            $documentId = (int) $payment['document_id'];
            $this->lockDocument($orgId, $documentId);
            $this->payments->delete($orgId, $paymentId);
            $this->documents->setPaidAmount($orgId, $documentId, $this->payments->sumByDocument($orgId, $documentId));
            return $documentId;
        });
    }

    /** @param array<string,mixed> $source */
    private function copyAs(int $orgId, int $userId, array $source, DocumentType $to, string $today): int
    {
        $company = $this->company->get($orgId);
        $lines = array_map(static fn (array $l) => [
            'item_id' => (string) ($l['item_id'] ?? ''),
            'description' => $l['description'],
            'quantity' => (string) $l['quantity'],
            'unit' => $l['unit'],
            'unit_price' => (string) $l['unit_price'],
            'tax_rate' => (string) $l['tax_rate'],
        ], $this->documents->lines((int) $source['id']));

        $issueDate = $today;
        if ($to === DocumentType::Receipt) {
            // 領収書の日付は最後の入金日
            $payments = $this->payments->byDocument($orgId, (int) $source['id']);
            $issueDate = $payments !== [] ? (string) end($payments)['paid_on'] : $today;
        }
        $post = [
            'client_id' => (string) $source['client_id'],
            'title' => (string) $source['title'],
            'issue_date' => $issueDate,
            'due_date' => self::addDays($issueDate, (int) $company['payment_terms_days']),
            'valid_until' => self::addDays($issueDate, (int) $company['quote_valid_days']),
            'delivery_date' => $issueDate,
            'receipt_purpose' => $source['title'] !== '' ? mb_substr($source['title'], 0, 90) . ' 代として' : 'お品代として',
            'price_mode' => $source['price_mode'],
            'rounding_mode' => $source['rounding_mode'],
            // 備考: 請求書へは既定の備考 (振込手数料など)、領収書へは引き継がない (請求書向けの文言が残るため)
            'notes' => match (true) {
                $to === DocumentType::Invoice && $source['doc_type'] !== 'invoice' => (string) ($company['default_note'] ?? ''),
                $to === DocumentType::Receipt => '',
                default => (string) ($source['notes'] ?? ''),
            },
            'lines' => $lines,
        ];
        $in = DocumentInput::fromPost($to, $post);
        return $this->createDraft($orgId, $userId, $in, (int) $source['id']);
    }

    private function assertValid(int $orgId, DocumentInput $in): void
    {
        if (!$in->isValid() || $in->result === null) {
            throw new \DomainException('入力内容に誤りがあります。');
        }
        if ($this->clients->find($orgId, (int) $in->header['client_id']) === null) {
            throw new \DomainException('取引先が見つかりません。');
        }
        if ($in->result->total > TaxCalculator::MAX_TOTAL) {
            throw new \DomainException('合計金額が上限を超えています。');
        }
    }

    /** @return array{subtotal:int,tax_total:int,total:int} */
    private function totals(DocumentInput $in): array
    {
        return ['subtotal' => $in->result->subtotal, 'tax_total' => $in->result->taxTotal, 'total' => $in->result->total];
    }

    /** @return array<string,mixed> */
    private function lockDocument(int $orgId, int $id): array
    {
        return $this->documents->find($orgId, $id, true) ?? throw new \DomainException('書類が見つかりません。');
    }

    /**
     * @template T
     * @param callable():T $fn
     * @return T
     */
    private function transaction(callable $fn): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $result = $fn();
            $this->pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function addDays(string $date, int $days): string
    {
        return (new \DateTimeImmutable($date))->modify("+{$days} days")->format('Y-m-d');
    }

    /** @param array<string,mixed> $c @return array<string,mixed> */
    public static function companySnapshot(array $c): array
    {
        $keys = [
            'company_name', 'trade_name', 'representative', 'postal_code', 'address1', 'address2', 'tel', 'fax', 'email',
            'website', 'registration_number', 'show_registration_number', 'show_tax_breakdown', 'show_reduced_rate_mark',
            'bank_name', 'bank_branch', 'bank_account_type', 'bank_account_number', 'bank_account_holder',
            'logo_path', 'seal_path',
        ];
        return array_intersect_key($c, array_flip($keys));
    }

    /** @param array<string,mixed> $c @return array<string,mixed> */
    public static function clientSnapshot(array $c): array
    {
        $keys = ['name', 'honorific', 'department', 'contact_person', 'postal_code', 'address1', 'address2'];
        return array_intersect_key($c, array_flip($keys));
    }
}
