<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Csv;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Domain\DocumentInput;
use App\Domain\DocumentStatus;
use App\Domain\DocumentType;
use App\Domain\PaymentStatus;
use App\Pdf\DocumentPdf;
use App\Pdf\PdfRenderer;
use App\Repository\ClientRepository;
use App\Repository\CompanyRepository;
use App\Repository\DocumentRepository;
use App\Repository\ItemRepository;
use App\Repository\PaymentRepository;
use App\Service\DocumentService;

final class DocumentController extends Controller
{
    private function docs(): DocumentRepository
    {
        return new DocumentRepository($this->pdo);
    }

    private function service(): DocumentService
    {
        return DocumentService::make($this->pdo);
    }

    /** @return array<string,string> */
    private function filters(Request $req): array
    {
        return [
            'type' => $req->q('type'),
            'status' => $req->q('status'),
            'payment' => $req->q('payment'),
            'client_id' => $req->q('client_id'),
            'keyword' => mb_substr($req->q('q'), 0, 100),
            'date_from' => $req->q('from'),
            'date_to' => $req->q('to'),
            'sort' => $req->q('sort'),
        ];
    }

    public function index(Request $req): Response
    {
        $filters = $this->filters($req);
        $page = max(1, (int) $req->q('page', '1'));
        $today = $this->today();
        $rows = $this->withPaymentStatus($this->docs()->search($this->orgId(), $filters, $today, $page));
        $agg = $this->docs()->aggregate($this->orgId(), $filters, $today);
        $type = DocumentType::tryFrom($filters['type']);
        return $this->view('documents/index', [
            'title' => $type ? $type->label() : '書類一覧',
            'documents' => $rows,
            'filters' => $filters,
            'aggregate' => $agg,
            'page' => $page,
            'pages' => max(1, (int) ceil($agg['count'] / DocumentRepository::PER_PAGE)),
            'clients' => (new ClientRepository($this->pdo))->options($this->orgId()),
            'queryBase' => $req->query,
        ]);
    }

    public function export(Request $req): Response
    {
        $filters = $this->filters($req);
        $rows = $this->withPaymentStatus($this->docs()->search($this->orgId(), $filters, $this->today(), 1, null));
        $csv = Csv::build(
            ['種類', '書類番号', '状態', '発行日', '取引先', '件名', '小計(税抜)', '消費税', '合計(税込)', '入金額', '未入金額', '支払期限', '入金状況'],
            array_map(static fn (array $d) => [
                DocumentType::from($d['doc_type'])->label(),
                $d['doc_number'] ?? '',
                DocumentStatus::from($d['status'])->label(),
                $d['issue_date'],
                $d['client_name'],
                $d['title'],
                $d['subtotal'],
                $d['tax_total'],
                $d['total'],
                $d['doc_type'] === 'invoice' ? $d['paid_amount'] : '',
                $d['doc_type'] === 'invoice' && $d['status'] === 'issued' ? (int) $d['total'] - (int) $d['paid_amount'] : '',
                $d['due_date'] ?? '',
                $d['payment_status']?->label() ?? '',
            ], $rows)
        );
        return Response::file($csv, 'text/csv; charset=UTF-8', '書類一覧_' . date('Ymd') . '.csv');
    }

    public function create(Request $req): Response
    {
        $type = DocumentType::tryFrom($req->q('type')) ?? DocumentType::Invoice;
        $company = (new CompanyRepository($this->pdo))->get($this->orgId());
        $today = $this->today();
        $doc = [
            'doc_type' => $type->value,
            'client_id' => $req->q('client_id'),
            'title' => '',
            'issue_date' => $today,
            'due_date' => DocumentService::addDays($today, (int) $company['payment_terms_days']),
            'valid_until' => DocumentService::addDays($today, (int) $company['quote_valid_days']),
            'delivery_date' => $today,
            'receipt_purpose' => 'お品代として',
            'price_mode' => $company['price_mode'],
            'rounding_mode' => $company['rounding_mode'],
            'notes' => $type === DocumentType::Invoice ? (string) ($company['default_note'] ?? '') : '',
        ];
        $lines = [['item_id' => '', 'description' => '', 'quantity' => '1', 'unit' => '', 'unit_price' => '', 'tax_rate' => '10']];
        return $this->form($type, $doc, $lines, [], null);
    }

    public function store(Request $req): Response
    {
        $type = DocumentType::tryFrom($req->input('doc_type')) ?? throw new HttpException(400, '書類の種類が不正です。');
        $in = DocumentInput::fromPost($type, $req->post);
        $this->checkClient($in);
        if (!$in->isValid()) {
            return $this->form($type, $in->header, $in->rawLines, $in->errors, null, 422);
        }
        try {
            $id = $this->service()->createDraft($this->orgId(), $this->userId(), $in);
            if ($req->input('action') === 'issue') {
                $number = $this->service()->issue($this->orgId(), $id);
                return $this->redirect('/documents/' . $id, "{$type->label()} {$number} を発行しました。");
            }
        } catch (\DomainException $e) {
            return $this->form($type, $in->header, $in->rawLines, ['form' => $e->getMessage()], null, 422);
        }
        return $this->redirect('/documents/' . $id, $type->label() . 'を下書き保存しました。');
    }

    public function show(Request $req, array $p): Response
    {
        $doc = $this->found($this->docs()->find($this->orgId(), $p['id']));
        $type = DocumentType::from($doc['doc_type']);
        $paymentStatus = $type === DocumentType::Invoice && $doc['status'] === 'issued'
            ? PaymentStatus::determine((int) $doc['total'], (int) $doc['paid_amount'], $doc['due_date'], $this->today())
            : null;
        return $this->view('documents/show', [
            'title' => $type->label() . ' ' . ($doc['doc_number'] ?? '(下書き)'),
            'doc' => $doc,
            'type' => $type,
            'lines' => $this->docs()->lines($p['id']),
            'taxSummaries' => $this->docs()->taxSummaries($p['id']),
            'payments' => $type === DocumentType::Invoice ? (new PaymentRepository($this->pdo))->byDocument($this->orgId(), $p['id']) : [],
            'related' => $this->docs()->related($this->orgId(), $p['id'], $doc['source_document_id'] !== null ? (int) $doc['source_document_id'] : null),
            'paymentStatus' => $paymentStatus,
            'today' => $this->today(),
        ]);
    }

    public function edit(Request $req, array $p): Response
    {
        $doc = $this->found($this->docs()->find($this->orgId(), $p['id']));
        if ($doc['status'] !== 'draft') {
            return $this->redirect('/documents/' . $p['id'], '発行済みの書類は編集できません。取消してから複製してください。', 'error');
        }
        $lines = array_map(static fn (array $l) => [
            'item_id' => (string) ($l['item_id'] ?? ''),
            'description' => $l['description'],
            'quantity' => decimal_display($l['quantity']),
            'unit' => $l['unit'],
            'unit_price' => str_replace(',', '', decimal_display($l['unit_price'])),
            'tax_rate' => (string) $l['tax_rate'],
        ], $this->docs()->lines($p['id']));
        foreach ($lines as &$l) {
            $l['quantity'] = str_replace(',', '', $l['quantity']);
        }
        unset($l);
        return $this->form(DocumentType::from($doc['doc_type']), $doc, $lines, [], $p['id']);
    }

    public function update(Request $req, array $p): Response
    {
        $doc = $this->found($this->docs()->find($this->orgId(), $p['id']));
        $type = DocumentType::from($doc['doc_type']);
        $in = DocumentInput::fromPost($type, $req->post);
        $this->checkClient($in);
        if (!$in->isValid()) {
            return $this->form($type, $in->header, $in->rawLines, $in->errors, $p['id'], 422);
        }
        try {
            $this->service()->updateDraft($this->orgId(), $p['id'], $in);
            if ($req->input('action') === 'issue') {
                $number = $this->service()->issue($this->orgId(), $p['id']);
                return $this->redirect('/documents/' . $p['id'], "{$type->label()} {$number} を発行しました。");
            }
        } catch (\DomainException $e) {
            return $this->redirect('/documents/' . $p['id'], $e->getMessage(), 'error');
        }
        return $this->redirect('/documents/' . $p['id'], '下書きを保存しました。');
    }

    public function issue(Request $req, array $p): Response
    {
        return $this->act($p['id'], function () use ($p): string {
            return '書類番号 ' . $this->service()->issue($this->orgId(), $p['id']) . ' で発行しました。';
        });
    }

    public function cancel(Request $req, array $p): Response
    {
        return $this->act($p['id'], function () use ($p): string {
            $this->service()->cancel($this->orgId(), $p['id']);
            return '書類を取消しました。';
        });
    }

    public function delete(Request $req, array $p): Response
    {
        $doc = $this->found($this->docs()->find($this->orgId(), $p['id']));
        try {
            $this->service()->deleteDraft($this->orgId(), $p['id']);
        } catch (\DomainException $e) {
            return $this->redirect('/documents/' . $p['id'], $e->getMessage(), 'error');
        }
        return $this->redirect('/documents?type=' . $doc['doc_type'], '下書きを削除しました。');
    }

    public function duplicate(Request $req, array $p): Response
    {
        $this->found($this->docs()->find($this->orgId(), $p['id']));
        try {
            $id = $this->service()->duplicate($this->orgId(), $this->userId(), $p['id'], $this->today());
        } catch (\DomainException $e) {
            return $this->redirect('/documents/' . $p['id'], $e->getMessage(), 'error');
        }
        return $this->redirect('/documents/' . $id . '/edit', '複製しました。内容を確認して保存してください。');
    }

    public function convert(Request $req, array $p): Response
    {
        $this->found($this->docs()->find($this->orgId(), $p['id']));
        $to = DocumentType::tryFrom($req->input('to')) ?? throw new HttpException(400, '変換先が不正です。');
        try {
            $id = $this->service()->convert($this->orgId(), $this->userId(), $p['id'], $to, $this->today());
        } catch (\DomainException $e) {
            return $this->redirect('/documents/' . $p['id'], $e->getMessage(), 'error');
        }
        return $this->redirect('/documents/' . $id . '/edit', $to->label() . 'の下書きを作成しました。内容を確認して発行してください。');
    }

    /** 保存済み書類の PDF。?download=1 でダウンロード、それ以外はブラウザで表示 (プレビュー・印刷用) */
    public function pdf(Request $req, array $p): Response
    {
        [$result, $doc] = (new DocumentPdf($this->pdo))->render($this->orgId(), $p['id']) ?? throw HttpException::notFound();
        return Response::file($result->content, 'application/pdf', self::pdfFilename($doc), $req->q('download') !== '1');
    }

    /** 保存前のフォーム内容から PDF を作る (プレビュー) */
    public function preview(Request $req): Response
    {
        $type = DocumentType::tryFrom($req->input('doc_type')) ?? throw new HttpException(400, '書類の種類が不正です。');
        $in = DocumentInput::fromPost($type, $req->post);
        $client = $this->checkClient($in);
        if (!$in->isValid() || $client === null) {
            return Response::html(View::render('documents/preview-error', ['title' => 'プレビューできません', 'errors' => $in->errors], 'layout-guest'), 422);
        }
        $doc = $in->header + [
            'id' => 0, 'status' => 'draft', 'doc_number' => null,
            'subtotal' => $in->result->subtotal, 'tax_total' => $in->result->taxTotal, 'total' => $in->result->total,
        ];
        $summaries = [];
        foreach ($in->result->summaries as $rate => $s) {
            $summaries[] = ['tax_rate' => $rate, 'taxable_amount' => $s['taxable'], 'tax_amount' => $s['tax']];
        }
        $company = (new CompanyRepository($this->pdo))->get($this->orgId());
        $result = (new PdfRenderer())->render($doc, $in->lines, $summaries, $company, $client);
        return Response::file($result->content, 'application/pdf', 'preview.pdf', true);
    }

    /** @param list<array<string,mixed>> $rows @return list<array<string,mixed>> */
    private function withPaymentStatus(array $rows): array
    {
        $today = $this->today();
        foreach ($rows as &$d) {
            $d['payment_status'] = $d['doc_type'] === 'invoice' && $d['status'] === 'issued'
                ? PaymentStatus::determine((int) $d['total'], (int) $d['paid_amount'], $d['due_date'], $today)
                : null;
        }
        unset($d);
        return $rows;
    }

    /** 取引先が自分の事業者のものか確認する @return array<string,mixed>|null */
    private function checkClient(DocumentInput $in): ?array
    {
        if (!isset($in->errors['client_id'])) {
            $client = (new ClientRepository($this->pdo))->find($this->orgId(), (int) $in->header['client_id']);
            if ($client === null) {
                $in->errors['client_id'] = '取引先を選択してください。';
            }
            return $client;
        }
        return null;
    }

    /** @param array<string,mixed> $doc */
    public static function pdfFilename(array $doc): string
    {
        $name = DocumentType::from($doc['doc_type'])->label() . '_' . ($doc['doc_number'] ?? '下書き' . $doc['id'])
            . '_' . ($doc['client_name'] ?? '');
        return preg_replace('/[\\\\\/:*?"<>|\s]+/u', '_', $name) . '.pdf';
    }

    private function act(int $id, callable $fn): Response
    {
        $this->found($this->docs()->find($this->orgId(), $id));
        try {
            $message = $fn();
        } catch (\DomainException $e) {
            return $this->redirect('/documents/' . $id, $e->getMessage(), 'error');
        }
        return $this->redirect('/documents/' . $id, $message);
    }

    /**
     * @param array<string,mixed> $doc
     * @param list<array<string,mixed>> $lines
     * @param array<string,string> $errors
     */
    private function form(DocumentType $type, array $doc, array $lines, array $errors, ?int $id, int $status = 200): Response
    {
        if ($lines === []) {
            $lines = [['item_id' => '', 'description' => '', 'quantity' => '1', 'unit' => '', 'unit_price' => '', 'tax_rate' => '10']];
        }
        $items = array_map(static fn (array $i) => [
            'id' => (int) $i['id'], 'code' => $i['code'], 'name' => $i['name'], 'unit' => $i['unit'],
            'unit_price' => str_replace(',', '', decimal_display($i['unit_price'])), 'tax_rate' => (int) $i['tax_rate'],
        ], (new ItemRepository($this->pdo))->search($this->orgId(), '', null, false));
        return $this->view('documents/form', [
            'title' => $type->label() . ($id === null ? 'の作成' : 'の編集'),
            'type' => $type,
            'doc' => $doc,
            'lines' => $lines,
            'errors' => $errors,
            'id' => $id,
            'clients' => (new ClientRepository($this->pdo))->options($this->orgId()),
            'items' => $items,
        ], $status);
    }
}
