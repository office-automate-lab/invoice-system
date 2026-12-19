<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Domain\Decimal;
use App\Domain\PaymentStatus;
use App\Repository\DocumentRepository;
use App\Repository\PaymentRepository;
use App\Service\DocumentService;

final class PaymentController extends Controller
{
    /** 入金管理: 未入金の請求書と最近の入金 */
    public function index(Request $req): Response
    {
        $payment = in_array($req->q('payment'), ['outstanding', 'overdue', 'partial', 'unpaid', 'paid'], true)
            ? $req->q('payment') : 'outstanding';
        $filters = ['payment' => $payment, 'keyword' => mb_substr($req->q('q'), 0, 100), 'sort' => 'due_date_asc'];
        $today = $this->today();
        $docs = new DocumentRepository($this->pdo);
        $rows = $docs->search($this->orgId(), $filters, $today, 1, 200);
        foreach ($rows as &$d) {
            $d['payment_status'] = PaymentStatus::determine((int) $d['total'], (int) $d['paid_amount'], $d['due_date'], $today);
        }
        unset($d);
        return $this->view('payments/index', [
            'title' => '入金管理',
            'invoices' => $rows,
            'payment' => $payment,
            'keyword' => $filters['keyword'],
            'aggregate' => $docs->aggregate($this->orgId(), $filters, $today),
            'overdue' => $docs->aggregate($this->orgId(), ['payment' => 'overdue'], $today),
            'recent' => (new PaymentRepository($this->pdo))->recent($this->orgId()),
            'today' => $today,
        ]);
    }

    public function store(Request $req, array $p): Response
    {
        $this->found((new DocumentRepository($this->pdo))->find($this->orgId(), $p['id']));
        $paidOn = $req->input('paid_on');
        $amount = Decimal::parse($req->input('amount'), 0);
        $note = mb_substr(Validator::text($req->input('note')), 0, 200);
        $back = '/documents/' . $p['id'];

        if (!Validator::isValidDate($paidOn)) {
            return $this->redirect($back, '入金日を正しい日付で入力してください。', 'error');
        }
        if ($paidOn > $this->today()) {
            return $this->redirect($back, '入金日に未来の日付は指定できません。', 'error');
        }
        if ($amount === null) {
            return $this->redirect($back, '入金額は円単位の数値で入力してください。', 'error');
        }
        try {
            DocumentService::make($this->pdo)->addPayment(
                $this->orgId(), $this->userId(), $p['id'], $paidOn, $amount, $req->input('method', 'bank'), $note
            );
        } catch (\DomainException $e) {
            return $this->redirect($back, $e->getMessage(), 'error');
        }
        return $this->redirect($back, number_format($amount) . ' 円の入金を登録しました。');
    }

    public function delete(Request $req, array $p): Response
    {
        try {
            $documentId = DocumentService::make($this->pdo)->deletePayment($this->orgId(), $p['id']);
        } catch (\DomainException $e) {
            return $this->redirect('/payments', $e->getMessage(), 'error');
        }
        return $this->redirect('/documents/' . $documentId, '入金の登録を削除しました。');
    }
}
