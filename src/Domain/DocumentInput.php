<?php

declare(strict_types=1);

namespace App\Domain;

use App\Core\Validator;

/**
 * 書類フォームの入力を検証し、保存できる形に整える。
 * DB に依存しない (取引先の存在確認はコントローラーで行う) ので単体テストできる。
 */
final class DocumentInput
{
    /** @var array<string,string> */
    public array $errors = [];
    /** @var array<string,mixed> 整形済みのヘッダー項目 */
    public array $header = [];
    /** @var list<array<string,mixed>> 整形済みの明細 (quantity/unit_price は DB 保存用の文字列) */
    public array $lines = [];
    public ?TaxResult $result = null;
    /** @var list<array<string,string>> 画面に再表示する入力値 */
    public array $rawLines = [];

    /** @param array<string,mixed> $post */
    public static function fromPost(DocumentType $type, array $post): self
    {
        $in = new self();
        $in->parse($type, $post);
        return $in;
    }

    public function isValid(): bool
    {
        return $this->errors === [];
    }

    /** @param array<string,mixed> $post */
    private function parse(DocumentType $type, array $post): void
    {
        $data = [
            'client_id' => Validator::text($post['client_id'] ?? ''),
            'title' => Validator::text($post['title'] ?? ''),
            'issue_date' => Validator::text($post['issue_date'] ?? ''),
            'due_date' => Validator::text($post['due_date'] ?? ''),
            'valid_until' => Validator::text($post['valid_until'] ?? ''),
            'delivery_date' => Validator::text($post['delivery_date'] ?? ''),
            'receipt_purpose' => Validator::text($post['receipt_purpose'] ?? ''),
            'price_mode' => Validator::text($post['price_mode'] ?? 'exclusive'),
            'rounding_mode' => Validator::text($post['rounding_mode'] ?? 'floor'),
            'notes' => Validator::text($post['notes'] ?? ''),
        ];

        $v = new Validator($data);
        $v->required('client_id', '取引先')->regex('client_id', '/^[1-9]\d{0,9}$/', '取引先を選択してください。');
        $v->maxLength('title', 200, '件名');
        $v->date('issue_date', $type === DocumentType::Receipt ? '受領日' : '発行日');
        $v->in('price_mode', ['exclusive', 'inclusive'], '単価の税区分');
        $v->in('rounding_mode', ['floor', 'round', 'ceil'], '端数処理');
        $v->maxLength('notes', 2000, '備考');

        switch ($type) {
            case DocumentType::Invoice:
                $v->date('due_date', '支払期限');
                if (Validator::isValidDate($data['due_date']) && Validator::isValidDate($data['issue_date'])
                    && $data['due_date'] < $data['issue_date']) {
                    $v->add('due_date', '支払期限は発行日以降の日付にしてください。');
                }
                break;
            case DocumentType::Quote:
                $v->date('valid_until', '有効期限', false);
                if ($data['valid_until'] !== '' && Validator::isValidDate($data['valid_until'])
                    && Validator::isValidDate($data['issue_date']) && $data['valid_until'] < $data['issue_date']) {
                    $v->add('valid_until', '有効期限は発行日以降の日付にしてください。');
                }
                break;
            case DocumentType::Delivery:
                $v->date('delivery_date', '納品日', false);
                break;
            case DocumentType::Receipt:
                $v->required('receipt_purpose', '但し書き')->maxLength('receipt_purpose', 100, '但し書き');
                break;
        }
        $this->errors = $v->errors();

        // 種類ごとに不要な日付は保存しない
        $this->header = [
            'doc_type' => $type->value,
            'client_id' => (int) $data['client_id'],
            'title' => $data['title'],
            'issue_date' => $data['issue_date'],
            'due_date' => $type === DocumentType::Invoice ? ($data['due_date'] ?: null) : null,
            'valid_until' => $type === DocumentType::Quote ? ($data['valid_until'] ?: null) : null,
            'delivery_date' => $type === DocumentType::Delivery ? ($data['delivery_date'] ?: null) : null,
            'receipt_purpose' => $type === DocumentType::Receipt ? $data['receipt_purpose'] : '',
            'price_mode' => $data['price_mode'],
            'rounding_mode' => $data['rounding_mode'],
            'notes' => $data['notes'],
        ];

        $this->parseLines($post['lines'] ?? []);

        if ($this->errors === []) {
            $this->result = (new TaxCalculator())->calculate(
                array_map(static fn ($l) => [
                    'unit_price' => $l['unit_price_scaled'],
                    'quantity' => $l['quantity_scaled'],
                    'tax_rate' => $l['tax_rate'],
                ], $this->lines),
                PriceMode::from($this->header['price_mode']),
                Rounding::from($this->header['rounding_mode'])
            );
            if ($this->result->total < 0) {
                $this->errors['lines'] = '合計金額がマイナスになっています。値引きの金額を確認してください。';
            } elseif ($this->result->total > TaxCalculator::MAX_TOTAL) {
                $this->errors['lines'] = '合計金額が上限 (' . number_format(TaxCalculator::MAX_TOTAL) . ' 円) を超えています。';
            }
            foreach ($this->result->lineAmounts as $i => $amount) {
                $this->lines[$i]['amount'] = $amount;
            }
        }
    }

    private function parseLines(mixed $rawLines): void
    {
        if (!is_array($rawLines)) {
            $rawLines = [];
        }
        $no = 0;
        foreach (array_values($rawLines) as $raw) {
            if (!is_array($raw)) {
                continue;
            }
            $row = [
                'item_id' => Validator::text($raw['item_id'] ?? ''),
                'description' => Validator::text($raw['description'] ?? ''),
                'quantity' => Validator::text($raw['quantity'] ?? ''),
                'unit' => Validator::text($raw['unit'] ?? ''),
                'unit_price' => Validator::text($raw['unit_price'] ?? ''),
                'tax_rate' => Validator::text($raw['tax_rate'] ?? '10'),
            ];
            // 品名・数量・単価がすべて空の行は無視する (入力途中の空行)
            if ($row['description'] === '' && $row['quantity'] === '' && $row['unit_price'] === '') {
                continue;
            }
            $this->rawLines[] = $row;
            $no++;
            if ($no > TaxCalculator::MAX_LINES) {
                continue;
            }
            $key = 'lines.' . ($no - 1);
            $line = ['line_no' => $no];

            $line['item_id'] = preg_match('/^[1-9]\d{0,9}$/', $row['item_id']) ? (int) $row['item_id'] : null;

            if ($row['description'] === '') {
                $this->errors[$key . '.description'] = "{$no}行目: 品名を入力してください。";
            } elseif (mb_strlen($row['description']) > 200) {
                $this->errors[$key . '.description'] = "{$no}行目: 品名は200文字以内にしてください。";
            }
            $line['description'] = $row['description'];

            $qty = Decimal::parse($row['quantity'], 2);
            if ($qty === null) {
                $this->errors[$key . '.quantity'] = "{$no}行目: 数量は数値 (小数2桁まで) で入力してください。";
            } elseif ($qty <= 0 || $qty > TaxCalculator::MAX_QUANTITY) {
                $this->errors[$key . '.quantity'] = "{$no}行目: 数量は 0.01〜99,999.99 の範囲で入力してください。";
            }
            $line['quantity_scaled'] = $qty ?? 0;
            $line['quantity'] = Decimal::format($qty ?? 0);

            if (mb_strlen($row['unit']) > 10) {
                $this->errors[$key . '.unit'] = "{$no}行目: 単位は10文字以内にしてください。";
            }
            $line['unit'] = $row['unit'];

            $price = Decimal::parse($row['unit_price'], 2);
            if ($price === null) {
                $this->errors[$key . '.unit_price'] = "{$no}行目: 単価は数値 (小数2桁まで) で入力してください。";
            } elseif (abs($price) > TaxCalculator::MAX_UNIT_PRICE) {
                $this->errors[$key . '.unit_price'] = "{$no}行目: 単価は ±99,999,999.99 円の範囲で入力してください。";
            }
            $line['unit_price_scaled'] = $price ?? 0;
            $line['unit_price'] = Decimal::format($price ?? 0);

            if (!in_array($row['tax_rate'], ['10', '8', '0'], true)) {
                $this->errors[$key . '.tax_rate'] = "{$no}行目: 税率を選択してください。";
            }
            $line['tax_rate'] = (int) $row['tax_rate'];
            $line['amount'] = 0;
            $this->lines[] = $line;
        }

        if ($no === 0) {
            $this->errors['lines'] = '明細を1行以上入力してください。';
        } elseif ($no > TaxCalculator::MAX_LINES) {
            $this->errors['lines'] = '明細は' . TaxCalculator::MAX_LINES . '行までです (' . $no . '行入力されています)。';
        }
    }
}
