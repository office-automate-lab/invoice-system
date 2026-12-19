<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Repository\UserRepository;

final class AuthController extends Controller
{
    public const MIN_PASSWORD = 10;

    public function showLogin(Request $req): Response
    {
        if (Auth::check()) {
            return $this->redirect('/');
        }
        return Response::html(View::render('auth/login', ['title' => 'ログイン', 'email' => '', 'error' => null], 'layout-guest'));
    }

    public function login(Request $req): Response
    {
        $email = mb_strtolower($req->input('email'));
        $password = (string) ($req->post['password'] ?? '');
        $users = new UserRepository($this->pdo);
        $user = $email !== '' ? $users->findByEmail($email) : null;
        $error = 'メールアドレスまたはパスワードが正しくありません。';

        if ($user !== null && $user['locked_until'] !== null && $user['locked_until'] > date('Y-m-d H:i:s')) {
            $error = 'ログインに連続して失敗したため、一時的にロックしています。' . UserRepository::LOCK_MINUTES . '分後にお試しください。';
        } elseif ($user !== null && password_verify($password, $user['password_hash'])) {
            $rehash = password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT) ? password_hash($password, PASSWORD_DEFAULT) : null;
            $users->recordSuccess((int) $user['id'], $rehash);
            Auth::login((int) $user['id']);
            return $this->redirect('/', 'ログインしました。');
        } else {
            if ($user !== null) {
                $users->recordFailure((int) $user['id']);
            } else {
                // 存在しないメールアドレスでも処理時間をそろえる (アカウントの有無を推測されないように)
                password_hash($password, PASSWORD_DEFAULT);
            }
        }

        return Response::html(View::render('auth/login', [
            'title' => 'ログイン', 'email' => $email, 'error' => $error,
        ], 'layout-guest'), 422);
    }

    public function logout(Request $req): Response
    {
        Auth::logout();
        return Response::redirect('/login');
    }

    public function showPassword(Request $req): Response
    {
        return $this->view('auth/password', ['title' => 'パスワード変更', 'errors' => []]);
    }

    public function changePassword(Request $req): Response
    {
        $current = (string) ($req->post['current_password'] ?? '');
        $new = (string) ($req->post['new_password'] ?? '');
        $confirm = (string) ($req->post['new_password_confirmation'] ?? '');
        $users = new UserRepository($this->pdo);
        $errors = [];

        $hash = $users->passwordHash($this->userId());
        if ($hash === null || !password_verify($current, $hash)) {
            $errors['current_password'] = '現在のパスワードが正しくありません。';
        }
        $policy = self::passwordPolicyError($new);
        if ($policy !== null) {
            $errors['new_password'] = $policy;
        } elseif ($new !== $confirm) {
            $errors['new_password_confirmation'] = '確認用のパスワードが一致しません。';
        }
        if ($errors !== []) {
            return $this->view('auth/password', ['title' => 'パスワード変更', 'errors' => $errors], 422);
        }
        $users->updatePassword($this->userId(), $new);
        return $this->redirect('/', 'パスワードを変更しました。');
    }

    public static function passwordPolicyError(string $password): ?string
    {
        if (strlen($password) < self::MIN_PASSWORD || strlen($password) > 72) {
            return 'パスワードは' . self::MIN_PASSWORD . '〜72文字で入力してください。';
        }
        if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
            return 'パスワードには英字と数字を両方含めてください。';
        }
        return null;
    }
}
