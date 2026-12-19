<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Csv;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Domain\DocumentStatus;
use App\Domain\DocumentType;
use App\Domain\PaymentStatus;
use App\Repository\ClientRepository;
use App\Repository\DocumentRepository;

final class ClientController extends Controller
{
    private function repo(): ClientRepository
    {
        return new ClientRepository($this->pdo);
    }

    public function index(Request $req): Response
    {
        $keyword = mb_substr($req->q('q'), 0, 100);
        return $this->view('clients/index', [
            'title' => '取引先',
            'clients' => $this->repo()->search($this->orgId(), $keyword),
            'keyword' => $keyword,
        ]);
    }

    public function export(Request $req): Response
    {
        $rows = array_map(static fn (array $c) => [
            $c['id'], $c['name'], $c['name_kana'], $c['honorific'], $c['department'], $c['contact_person'],
            $c['postal_code'], $c['address1'], $c['address2'], $c['tel'], $c['email'], $c['receivable'],
        ], $this->repo()->search($this->orgId(), mb_substr($req->q('q'), 0, 100)));
        $csv = Csv::build(
            ['ID', '取引先名', 'フリガナ', '敬称', '部署', '担当者', '郵便番号', '住所1', '住所2', '電話番号', 'メール', '未入金額'],
            $rows
        );
        return Response::file($csv, 'text/csv; charset=UTF-8', '取引先一覧_' . date('Ymd') . '.csv');
    }

    public function create(Request $req): Response
    {
        return $this->form(['honorific' => '御中'], [], null, 200, $req->q('return_to'));
    }

    public function store(Request $req): Response
    {
        [$data, $errors] = self::validate($req->post);
        if ($errors !== []) {
            return $this->form($data, $errors, null, 422, $req->input('return_to'));
        }
        $id = $this->repo()->create($this->orgId(), $data);
        // 書類作成画面から来た場合は戻る
        $return = $req->input('return_to');
        if (preg_match('#^/documents/new\?type=(quote|invoice|delivery|receipt)$#', $return)) {
            return $this->redirect($return . '&client_id=' . $id, '取引先を登録しました。');
        }
        return $this->redirect('/clients/' . $id, '取引先を登録しました。');
    }

    public function show(Request $req, array $p): Response
    {
        $client = $this->found($this->repo()->find($this->orgId(), $p['id']));
        $documents = (new DocumentRepository($this->pdo))->byClient($this->orgId(), $p['id']);
        $today = $this->today();
        foreach ($documents as &$d) {
            $d['payment_status'] = $d['doc_type'] === DocumentType::Invoice->value && $d['status'] === DocumentStatus::Issued->value
                ? PaymentStatus::determine((int) $d['total'], (int) $d['paid_amount'], $d['due_date'], $today)
                : null;
        }
        unset($d);
        return $this->view('clients/show', [
            'title' => $client['name'],
            'client' => $client,
            'documents' => $documents,
            'summary' => $this->repo()->summary($this->orgId(), $p['id']),
        ]);
    }

    public function edit(Request $req, array $p): Response
    {
        $client = $this->found($this->repo()->find($this->orgId(), $p['id']));
        return $this->form($client, [], $p['id']);
    }

    public function update(Request $req, array $p): Response
    {
        $this->found($this->repo()->find($this->orgId(), $p['id']));
        [$data, $errors] = self::validate($req->post);
        if ($errors !== []) {
            return $this->form($data, $errors, $p['id'], 422);
        }
        $this->repo()->update($this->orgId(), $p['id'], $data);
        return $this->redirect('/clients/' . $p['id'], '取引先を更新しました。');
    }

    public function delete(Request $req, array $p): Response
    {
        $client = $this->found($this->repo()->find($this->orgId(), $p['id']));
        if ($this->repo()->hasDocuments($this->orgId(), $p['id'])) {
            return $this->redirect('/clients/' . $p['id'], '書類がある取引先は削除できません。', 'error');
        }
        $this->repo()->delete($this->orgId(), $p['id']);
        return $this->redirect('/clients', '「' . $client['name'] . '」を削除しました。');
    }

    /** @param array<string,mixed> $client @param array<string,string> $errors */
    private function form(array $client, array $errors, ?int $id, int $status = 200, string $returnTo = ''): Response
    {
        return $this->view('clients/form', [
            'title' => $id === null ? '取引先の登録' : '取引先の編集',
            'client' => $client,
            'errors' => $errors,
            'id' => $id,
            'returnTo' => preg_match('#^/documents/new\?type=(quote|invoice|delivery|receipt)$#', $returnTo) ? $returnTo : '',
        ], $status);
    }

    /**
     * @param array<string,mixed> $post
     * @return array{array<string,string>, array<string,string>}
     */
    public static function validate(array $post): array
    {
        $data = [
            'name' => Validator::text($post['name'] ?? ''),
            'name_kana' => mb_convert_kana(Validator::text($post['name_kana'] ?? ''), 'KVC', 'UTF-8'),
            'honorific' => Validator::text($post['honorific'] ?? '御中'),
            'department' => Validator::text($post['department'] ?? ''),
            'contact_person' => Validator::text($post['contact_person'] ?? ''),
            'postal_code' => Validator::digits($post['postal_code'] ?? ''),
            'address1' => Validator::text($post['address1'] ?? ''),
            'address2' => Validator::text($post['address2'] ?? ''),
            'tel' => Validator::digits($post['tel'] ?? ''),
            'email' => mb_strtolower(Validator::text($post['email'] ?? '')),
            'note' => Validator::text($post['note'] ?? ''),
        ];
        if (preg_match('/^(\d{3})(\d{4})$/', $data['postal_code'], $m)) {
            $data['postal_code'] = $m[1] . '-' . $m[2];
        }
        $v = new Validator($data);
        $v->required('name', '取引先名')->maxLength('name', 100, '取引先名')
          ->maxLength('name_kana', 100, 'フリガナ')
          ->in('honorific', ['御中', '様'], '敬称')
          ->maxLength('department', 100, '部署名')
          ->maxLength('contact_person', 50, '担当者名')
          ->postalCode('postal_code')
          ->maxLength('address1', 150, '住所')->maxLength('address2', 150, '建物名')
          ->tel('tel')
          ->email('email')
          ->maxLength('note', 1000, 'メモ');
        return [$data, $v->errors()];
    }
}
