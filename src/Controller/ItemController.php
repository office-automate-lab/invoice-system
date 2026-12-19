<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Domain\Decimal;
use App\Domain\TaxCalculator;
use App\Repository\ItemRepository;

final class ItemController extends Controller
{
    private function repo(): ItemRepository
    {
        return new ItemRepository($this->pdo);
    }

    public function index(Request $req): Response
    {
        $keyword = mb_substr($req->q('q'), 0, 100);
        $rate = in_array($req->q('rate'), ['10', '8', '0'], true) ? (int) $req->q('rate') : null;
        return $this->view('items/index', [
            'title' => '商品・サービス',
            'items' => $this->repo()->search($this->orgId(), $keyword, $rate),
            'keyword' => $keyword,
            'rate' => $rate,
        ]);
    }

    public function create(Request $req): Response
    {
        return $this->form(['unit' => '式', 'tax_rate' => 10, 'is_active' => 1], [], null);
    }

    public function store(Request $req): Response
    {
        [$data, $errors] = self::validate($req->post);
        if ($errors !== []) {
            return $this->form($data, $errors, null, 422);
        }
        $this->repo()->create($this->orgId(), $data);
        return $this->redirect('/items', '商品を登録しました。');
    }

    public function edit(Request $req, array $p): Response
    {
        return $this->form($this->found($this->repo()->find($this->orgId(), $p['id'])), [], $p['id']);
    }

    public function update(Request $req, array $p): Response
    {
        $this->found($this->repo()->find($this->orgId(), $p['id']));
        [$data, $errors] = self::validate($req->post);
        if ($errors !== []) {
            return $this->form($data, $errors, $p['id'], 422);
        }
        $this->repo()->update($this->orgId(), $p['id'], $data);
        return $this->redirect('/items', '商品を更新しました。');
    }

    public function delete(Request $req, array $p): Response
    {
        $item = $this->found($this->repo()->find($this->orgId(), $p['id']));
        $this->repo()->delete($this->orgId(), $p['id']);
        return $this->redirect('/items', '「' . $item['name'] . '」を削除しました。');
    }

    /** @param array<string,mixed> $item @param array<string,string> $errors */
    private function form(array $item, array $errors, ?int $id, int $status = 200): Response
    {
        return $this->view('items/form', [
            'title' => $id === null ? '商品の登録' : '商品の編集',
            'item' => $item,
            'errors' => $errors,
            'id' => $id,
        ], $status);
    }

    /**
     * @param array<string,mixed> $post
     * @return array{array<string,mixed>, array<string,string>}
     */
    public static function validate(array $post): array
    {
        $data = [
            'code' => mb_convert_kana(Validator::text($post['code'] ?? ''), 'as', 'UTF-8'),
            'name' => Validator::text($post['name'] ?? ''),
            'unit' => Validator::text($post['unit'] ?? ''),
            'unit_price' => Validator::text($post['unit_price'] ?? ''),
            'tax_rate' => Validator::text($post['tax_rate'] ?? '10'),
            'note' => Validator::text($post['note'] ?? ''),
            'is_active' => !empty($post['is_active']) ? 1 : 0,
        ];
        $v = new Validator($data);
        $v->maxLength('code', 30, '商品コード')
          ->required('name', '商品名')->maxLength('name', 200, '商品名')
          ->maxLength('unit', 10, '単位')
          ->in('tax_rate', ['10', '8', '0'], '税率')
          ->maxLength('note', 200, 'メモ');
        $price = Decimal::parse($data['unit_price'], 2);
        if ($data['unit_price'] === '') {
            $v->add('unit_price', '単価を入力してください。');
        } elseif ($price === null) {
            $v->add('unit_price', '単価は数値 (小数2桁まで) で入力してください。');
        } elseif (abs($price) > TaxCalculator::MAX_UNIT_PRICE) {
            $v->add('unit_price', '単価は ±99,999,999.99 円の範囲で入力してください。');
        } else {
            $data['unit_price'] = Decimal::format($price);
        }
        $data['tax_rate'] = (int) $data['tax_rate'];
        return [$data, $v->errors()];
    }
}
