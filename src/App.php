<?php

declare(strict_types=1);

namespace App;

use App\Controller\AuthController;
use App\Controller\ClientController;
use App\Controller\DashboardController;
use App\Controller\DocumentController;
use App\Controller\ItemController;
use App\Controller\PaymentController;
use App\Controller\SettingsController;
use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Session;
use App\Core\View;
use App\Repository\UserRepository;

final class App
{
    private Router $router;

    public function __construct()
    {
        date_default_timezone_set(Config::get('APP_TIMEZONE', 'Asia/Tokyo') ?? 'Asia/Tokyo');
        mb_internal_encoding('UTF-8');
        $this->router = self::routes();
    }

    public static function routes(): Router
    {
        $r = new Router();
        $public = ['auth' => false];
        $admin = ['admin' => true];

        $r->get('/login', [AuthController::class, 'showLogin'], $public);
        $r->post('/login', [AuthController::class, 'login'], $public);
        $r->post('/logout', [AuthController::class, 'logout']);
        $r->get('/account/password', [AuthController::class, 'showPassword']);
        $r->post('/account/password', [AuthController::class, 'changePassword']);

        $r->get('/', [DashboardController::class, 'index']);

        $r->get('/documents', [DocumentController::class, 'index']);
        $r->get('/documents/export', [DocumentController::class, 'export']);
        $r->get('/documents/new', [DocumentController::class, 'create']);
        $r->post('/documents', [DocumentController::class, 'store']);
        $r->post('/documents/preview', [DocumentController::class, 'preview']);
        $r->get('/documents/{id}', [DocumentController::class, 'show']);
        $r->get('/documents/{id}/edit', [DocumentController::class, 'edit']);
        $r->post('/documents/{id}', [DocumentController::class, 'update']);
        $r->get('/documents/{id}/pdf', [DocumentController::class, 'pdf']);
        $r->post('/documents/{id}/issue', [DocumentController::class, 'issue']);
        $r->post('/documents/{id}/cancel', [DocumentController::class, 'cancel']);
        $r->post('/documents/{id}/duplicate', [DocumentController::class, 'duplicate']);
        $r->post('/documents/{id}/convert', [DocumentController::class, 'convert']);
        $r->post('/documents/{id}/delete', [DocumentController::class, 'delete']);
        $r->post('/documents/{id}/payments', [PaymentController::class, 'store']);

        $r->get('/payments', [PaymentController::class, 'index']);
        $r->post('/payments/{id}/delete', [PaymentController::class, 'delete']);

        $r->get('/clients', [ClientController::class, 'index']);
        $r->get('/clients/export', [ClientController::class, 'export']);
        $r->get('/clients/new', [ClientController::class, 'create']);
        $r->post('/clients', [ClientController::class, 'store']);
        $r->get('/clients/{id}', [ClientController::class, 'show']);
        $r->get('/clients/{id}/edit', [ClientController::class, 'edit']);
        $r->post('/clients/{id}', [ClientController::class, 'update']);
        $r->post('/clients/{id}/delete', [ClientController::class, 'delete']);

        $r->get('/items', [ItemController::class, 'index']);
        $r->get('/items/new', [ItemController::class, 'create']);
        $r->post('/items', [ItemController::class, 'store']);
        $r->get('/items/{id}/edit', [ItemController::class, 'edit']);
        $r->post('/items/{id}', [ItemController::class, 'update']);
        $r->post('/items/{id}/delete', [ItemController::class, 'delete']);

        $r->get('/settings/company', [SettingsController::class, 'company'], $admin);
        $r->post('/settings/company', [SettingsController::class, 'saveCompany'], $admin);
        $r->post('/settings/company/image', [SettingsController::class, 'uploadImage'], $admin);
        $r->get('/settings/users', [SettingsController::class, 'users'], $admin);
        $r->post('/settings/users', [SettingsController::class, 'createUser'], $admin);
        $r->post('/settings/users/{id}/unlock', [SettingsController::class, 'unlockUser'], $admin);
        // 画像は権限チェック付きで配信する (storage は公開ディレクトリの外)
        $r->get('/company-image/logo', [SettingsController::class, 'logo']);
        $r->get('/company-image/seal', [SettingsController::class, 'seal']);
        return $r;
    }

    public function handle(Request $request): Response
    {
        try {
            Session::start();
            $this->loadUser();
            [$handler, $params, $options] = $this->router->match($request->method, $request->path);

            if (($options['auth'] ?? true) && !Auth::check()) {
                return Response::redirect('/login');
            }
            if (($options['admin'] ?? false) && !Auth::isAdmin()) {
                throw HttpException::forbidden();
            }
            if ($request->isPost() && !Csrf::verify($request->post['_token'] ?? null)) {
                throw new HttpException(419);
            }
            [$class, $method] = $handler;
            $controller = new $class(Database::connection());
            return $controller->{$method}($request, array_map('intval', $params));
        } catch (HttpException $e) {
            return $this->errorPage($e->status, $e->getMessage());
        } catch (\Throwable $e) {
            error_log('[invoice-system] ' . $e::class . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            $message = Config::get('APP_ENV') === 'development'
                ? 'システムエラー: ' . $e->getMessage()
                : 'システムエラーが発生しました。時間をおいて再度お試しください。';
            return $this->errorPage(500, $message);
        }
    }

    private function loadUser(): void
    {
        $id = Auth::sessionUserId();
        if ($id === null) {
            Auth::setUser(null);
            return;
        }
        $user = (new UserRepository(Database::connection()))->find($id);
        Auth::setUser($user);
        if ($user === null) {
            Session::destroy();
        }
    }

    private function errorPage(int $status, string $message): Response
    {
        $layout = Auth::check() ? 'layout' : 'layout-guest';
        return Response::html(View::render('error', ['title' => 'エラー', 'status' => $status, 'message' => $message], $layout), $status);
    }
}
