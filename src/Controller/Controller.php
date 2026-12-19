<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use PDO;

abstract class Controller
{
    public function __construct(protected PDO $pdo)
    {
    }

    /** @param array<string,mixed> $data */
    protected function view(string $template, array $data = [], int $status = 200): Response
    {
        return View::page($template, $data, $status);
    }

    protected function redirect(string $to, ?string $message = null, string $type = 'success'): Response
    {
        if ($message !== null) {
            Session::flash($type, $message);
        }
        return Response::redirect($to);
    }

    protected function orgId(): int
    {
        return Auth::orgId();
    }

    protected function userId(): int
    {
        return Auth::id();
    }

    protected function today(): string
    {
        return date('Y-m-d');
    }

    /** @param array<string,mixed>|null $row @return array<string,mixed> */
    protected function found(?array $row): array
    {
        if ($row === null) {
            throw HttpException::notFound();
        }
        return $row;
    }
}
