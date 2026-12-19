<?php

declare(strict_types=1);

namespace App\Core;

/**
 * 小さなルーター。パスの {id} は数字だけに一致する。
 */
final class Router
{
    /** @var list<array{string,string,array{class-string,string},array<string,mixed>}> ルート (ハンドラーは [クラス名, メソッド名]) */
    private array $routes = [];

    /** @param array<string,mixed> $options auth: bool (既定 true), admin: bool */
    public function get(string $pattern, array $handler, array $options = []): void
    {
        $this->routes[] = ['GET', $pattern, $handler, $options];
    }

    /** @param array<string,mixed> $options */
    public function post(string $pattern, array $handler, array $options = []): void
    {
        $this->routes[] = ['POST', $pattern, $handler, $options];
    }

    /**
     * @return array{array{class-string,string}, array<string,string>, array<string,mixed>}
     */
    public function match(string $method, string $path): array
    {
        $methodMismatch = false;
        foreach ($this->routes as [$m, $pattern, $handler, $options]) {
            $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>\d+)', $pattern) . '$#';
            if (!preg_match($regex, $path, $matches)) {
                continue;
            }
            if ($m !== $method) {
                $methodMismatch = true;
                continue;
            }
            $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
            return [$handler, $params, $options];
        }
        throw new HttpException($methodMismatch ? 405 : 404);
    }
}
