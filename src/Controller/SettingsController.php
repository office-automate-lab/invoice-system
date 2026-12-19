<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\HttpException;
use App\Core\ImageUpload;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Repository\CompanyRepository;
use App\Repository\UserRepository;

final class SettingsController extends Controller
{
    private function repo(): CompanyRepository
    {
        return new CompanyRepository($this->pdo);
    }

    public function company(Request $req): Response
    {
        return $this->view('settings/company', [
            'title' => '自社情報',
            'company' => $this->repo()->get($this->orgId()),
            'errors' => [],
        ]);
    }

    public function saveCompany(Request $req): Response
    {
        [$data, $errors] = self::validateCompany($req->post);
        if ($errors !== []) {
            $current = $this->repo()->get($this->orgId());
            return $this->view('settings/company', [
                'title' => '自社情報', 'company' => $data + $current, 'errors' => $errors,
            ], 422);
        }
        $this->repo()->update($this->orgId(), $data);
        return $this->redirect('/settings/company', '自社情報を保存しました。発行済みの書類には影響しません。');
    }

    /** ロゴ・印影のアップロード / 削除 */
    public function uploadImage(Request $req): Response
    {
        $kind = $req->input('kind');
        if (!in_array($kind, ['logo', 'seal'], true)) {
            throw new HttpException(400, '画像の種類が不正です。');
        }
        $label = $kind === 'logo' ? 'ロゴ' : '印影';
        if ($req->input('remove') === '1') {
            // 発行済み書類が参照している可能性があるのでファイルは消さず、設定だけ外す
            $this->repo()->setImage($this->orgId(), $kind, null);
            return $this->redirect('/settings/company', "{$label}画像を外しました。");
        }
        $file = $req->files['image'] ?? null;
        if (!is_array($file) || is_array($file['error'] ?? null)) {
            return $this->redirect('/settings/company', '画像ファイルを選択してください。', 'error');
        }
        try {
            $path = ImageUpload::store($file, $this->orgId(), $kind);
        } catch (\InvalidArgumentException $e) {
            return $this->redirect('/settings/company', "{$label}画像: " . $e->getMessage(), 'error');
        }
        $this->repo()->setImage($this->orgId(), $kind, $path);
        return $this->redirect('/settings/company', "{$label}画像を登録しました。");
    }

    public function logo(Request $req): Response
    {
        return $this->image('logo_path');
    }

    public function seal(Request $req): Response
    {
        return $this->image('seal_path');
    }

    private function image(string $column): Response
    {
        $path = ImageUpload::absolutePath($this->repo()->get($this->orgId())[$column] ?? null);
        if ($path === null) {
            throw HttpException::notFound();
        }
        return new Response((string) file_get_contents($path), 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, max-age=60',
        ]);
    }

    public function users(Request $req): Response
    {
        return $this->view('settings/users', [
            'title' => 'ユーザー管理',
            'users' => (new UserRepository($this->pdo))->listByOrg($this->orgId()),
            'errors' => [],
            'input' => ['role' => 'member'],
        ]);
    }

    public function createUser(Request $req): Response
    {
        $users = new UserRepository($this->pdo);
        $input = [
            'name' => Validator::text($req->input('name')),
            'email' => mb_strtolower(Validator::text($req->input('email'))),
            'role' => $req->input('role'),
        ];
        $password = (string) ($req->post['password'] ?? '');
        $v = new Validator($input);
        $v->required('name', '氏名')->maxLength('name', 50, '氏名')
          ->required('email', 'メールアドレス')->email('email')
          ->in('role', ['admin', 'member'], '権限');
        $errors = $v->errors();
        if (!isset($errors['email']) && $users->emailExists($input['email'])) {
            $errors['email'] = 'このメールアドレスは既に登録されています。';
        }
        $policy = AuthController::passwordPolicyError($password);
        if ($policy !== null) {
            $errors['password'] = $policy;
        }
        if ($errors !== []) {
            return $this->view('settings/users', [
                'title' => 'ユーザー管理', 'users' => $users->listByOrg($this->orgId()), 'errors' => $errors, 'input' => $input,
            ], 422);
        }
        $users->create($this->orgId(), $input['email'], $input['name'], $password, $input['role']);
        return $this->redirect('/settings/users', 'ユーザーを追加しました。');
    }

    public function unlockUser(Request $req, array $p): Response
    {
        (new UserRepository($this->pdo))->unlock($this->orgId(), $p['id']);
        return $this->redirect('/settings/users', 'ロックを解除しました。');
    }

    /**
     * @param array<string,mixed> $post
     * @return array{array<string,mixed>, array<string,string>}
     */
    public static function validateCompany(array $post): array
    {
        $t = static fn (string $k) => Validator::text($post[$k] ?? '');
        $data = [
            'company_name' => $t('company_name'),
            'trade_name' => $t('trade_name'),
            'representative' => $t('representative'),
            'postal_code' => Validator::digits($post['postal_code'] ?? ''),
            'address1' => $t('address1'),
            'address2' => $t('address2'),
            'tel' => Validator::digits($post['tel'] ?? ''),
            'fax' => Validator::digits($post['fax'] ?? ''),
            'email' => mb_strtolower($t('email')),
            'website' => $t('website'),
            'registration_number' => strtoupper(Validator::digits($post['registration_number'] ?? '')),
            'show_registration_number' => !empty($post['show_registration_number']) ? 1 : 0,
            'show_tax_breakdown' => !empty($post['show_tax_breakdown']) ? 1 : 0,
            'show_reduced_rate_mark' => !empty($post['show_reduced_rate_mark']) ? 1 : 0,
            'bank_name' => $t('bank_name'),
            'bank_branch' => $t('bank_branch'),
            'bank_account_type' => $t('bank_account_type'),
            'bank_account_number' => Validator::digits($post['bank_account_number'] ?? ''),
            'bank_account_holder' => mb_convert_kana($t('bank_account_holder'), 'KVC', 'UTF-8'),
            'rounding_mode' => $t('rounding_mode'),
            'price_mode' => $t('price_mode'),
            'payment_terms_days' => Validator::digits($post['payment_terms_days'] ?? ''),
            'quote_valid_days' => Validator::digits($post['quote_valid_days'] ?? ''),
            'default_note' => $t('default_note'),
        ];
        $data['registration_number'] = str_replace('-', '', $data['registration_number']);
        if (preg_match('/^(\d{3})(\d{4})$/', $data['postal_code'], $m)) {
            $data['postal_code'] = $m[1] . '-' . $m[2];
        }
        $v = new Validator($data);
        $v->maxLength('company_name', 100, '会社名')->maxLength('trade_name', 100, '屋号')
          ->maxLength('representative', 50, '代表者名')
          ->postalCode('postal_code')
          ->maxLength('address1', 150, '住所')->maxLength('address2', 150, '建物名')
          ->tel('tel')->tel('fax', 'FAX 番号')->email('email')
          ->maxLength('website', 190, 'Web サイト')
          ->regex('website', '#^https?://#', 'Web サイトは http:// または https:// から入力してください。')
          ->regex('registration_number', '/^T\d{13}$/', '登録番号は T と 13 桁の数字で入力してください (例: T1234567890123)。')
          ->maxLength('bank_name', 50, '銀行名')->maxLength('bank_branch', 50, '支店名')
          ->in('bank_account_type', ['普通', '当座', '貯蓄'], '口座種別')
          ->regex('bank_account_number', '/^\d{1,8}$/', '口座番号は 8 桁以内の数字で入力してください。')
          ->maxLength('bank_account_holder', 100, '口座名義')
          ->in('rounding_mode', ['floor', 'round', 'ceil'], '端数処理')
          ->in('price_mode', ['exclusive', 'inclusive'], '単価の税区分')
          ->integer('payment_terms_days', 0, 365, '支払期限の日数')
          ->integer('quote_valid_days', 0, 365, '見積の有効日数')
          ->maxLength('default_note', 2000, '備考の初期値');
        if ($data['company_name'] === '' && $data['trade_name'] === '') {
            $v->add('company_name', '会社名または屋号のどちらかを入力してください。');
        }
        $data['payment_terms_days'] = (int) $data['payment_terms_days'];
        $data['quote_valid_days'] = (int) $data['quote_valid_days'];
        return [$data, $v->errors()];
    }
}
