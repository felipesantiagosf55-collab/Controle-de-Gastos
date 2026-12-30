<?php
declare(strict_types=1);

namespace App\Core;

final class Router
{
    /** @var array<string, array<string, callable>> */
    private array $routes = [];

    public function get(string $path, callable $handler): void { $this->routes['GET'][$path] = $handler; }
    public function post(string $path, callable $handler): void { $this->routes['POST'][$path] = $handler; }

    public function dispatch(Request $request): void
    {
        $handler = $this->routes[$request->method][$request->path] ?? null;

        if ($handler === null) {
            foreach ($this->routes[$request->method] ?? [] as $padrao => $candidato) {
                $parametros = $this->casar($padrao, $request->path);

                if ($parametros === null) {
                    continue;
                }

                // Os parâmetros da URL vêm PRIMEIRO de propósito: em "+" de arrays
                // a chave da esquerda vence, então /despesas-fixas/7/editar manda
                // mesmo que o POST traga outro "id". Antes era o contrário.
                $request = new Request(
                    $request->method,
                    $request->path,
                    $request->query,
                    $parametros + $request->body
                );
                $handler = $candidato;
                break;
            }
        }

        if ($handler === null) {
            // Tela, e não texto puro: quem chega aqui normalmente é alguém que
            // errou o endereço ou seguiu link velho, e precisa de um caminho de
            // volta. O 404 no cabeçalho continua -- página de erro que responde
            // 200 engana robô e monitoramento, e é o engano mais comum deste
            // tipo de tela.
            Response::view('404', [], 404);
            return;
        }

        $handler($request);
    }

    /**
     * Confere a rota contra o caminho e devolve os parâmetros nomeados.
     * Suporta mais de um parâmetro — antes só o último era lido, via end().
     *
     * @return array<string, string>|null null quando não casa
     */
    private function casar(string $padrao, string $caminho): ?array
    {
        if (!str_contains($padrao, '{')) {
            return null;
        }

        preg_match_all('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', $padrao, $nomes);
        $regex = preg_replace('/\{[a-zA-Z_][a-zA-Z0-9_]*\}/', '([^/]+)', $padrao);

        if (!is_string($regex) || preg_match('#^' . $regex . '$#', $caminho, $valores) !== 1) {
            return null;
        }

        array_shift($valores);

        $parametros = [];
        foreach ($nomes[1] as $posicao => $nome) {
            $parametros[$nome] = $valores[$posicao] ?? '';
        }

        return $parametros;
    }
}
