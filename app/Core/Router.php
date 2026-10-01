<?php
declare(strict_types=1);
namespace App\Core;
final class Router
{
    private array $routes = [];
    public function get(string $path, callable $handler): void { $this->routes['GET'][$path] = $handler; }
    public function post(string $path, callable $handler): void { $this->routes['POST'][$path] = $handler; }
    public function dispatch(Request $request): void
    {
        $handler = $this->routes[$request->method][$request->path] ?? null;
        if (!$handler) foreach ($this->routes[$request->method] ?? [] as $pattern=>$candidate) {
            $regex = preg_replace('/\{[a-zA-Z_][a-zA-Z0-9_]*\}/', '([^/]+)', $pattern);
            if ($regex && preg_match('#^'.$regex.'$#', $request->path, $matches)) { $request = new Request($request->method,$request->path,$request->query,$request->body+['id'=>(int)end($matches)]);$handler=$candidate;break; }
        }
        if (!$handler) { Response::text('Página não encontrada', 404); return; }
        $handler($request);
    }
}