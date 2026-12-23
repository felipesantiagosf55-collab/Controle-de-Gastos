<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuthMiddleware;
use App\Core\Csrf;
use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Services\ExportacaoService;

final class ExportacaoController
{
    public function __construct(private readonly ExportacaoService $exportacao) {}

    public function index(): void
    {
        $userId = $this->autenticar();

        Response::view('exportar', [
            'csrf' => Csrf::token(),
            'anos' => $this->exportacao->anosDisponiveis($userId),
        ]);
    }

    /**
     * Baixar é POST, não GET, e com CSRF.
     *
     * Um GET que devolve todos os gastos da pessoa é um link: bastaria alguém
     * fazê-la abrir `<img src=".../exportar/csv">` para o arquivo sair. Não dá
     * para roubar o conteúdo assim, mas também não há motivo para deixar a
     * porta encostada quando o custo de fechá-la é um formulário.
     */
    public function csv(Request $request): void
    {
        $userId = $this->autenticarEscrita($request);

        $ano = $request->input('ano');
        $arquivo = $this->exportacao->lancamentosEmCsv(
            $userId,
            $ano === null || $ano === '' || $ano === 'tudo' ? null : (int) $ano
        );

        $this->baixar($arquivo['nome'], 'text/csv; charset=utf-8', $arquivo['conteudo']);
    }

    private function baixar(string $nome, string $tipo, string $conteudo): never
    {
        // O nome é montado aqui dentro, mas passa pelo filtro assim mesmo: um
        // CR ou LF escapando para o cabeçalho deixaria injetar outros.
        $nomeSeguro = preg_replace('/[^A-Za-z0-9._-]/', '', $nome) ?: 'export.txt';

        header('Content-Type: ' . $tipo);
        header('Content-Disposition: attachment; filename="' . $nomeSeguro . '"');
        header('Content-Length: ' . strlen($conteudo));
        header('X-Content-Type-Options: nosniff');
        // Dado financeiro não deve ficar no cache do navegador nem de proxy.
        header('Cache-Control: no-store, no-cache, must-revalidate');

        echo $conteudo;
        exit;
    }

    private function autenticar(): int
    {
        AuthMiddleware::require();

        return (int) $_SESSION['user_id'];
    }

    private function autenticarEscrita(Request $request): int
    {
        AuthMiddleware::require();

        if (!Csrf::valido($request)) {
            http_response_code(419);
            Flash::erro('Sua sessão expirou. Tente novamente.');
            Response::redirect('/exportar');
        }

        return (int) $_SESSION['user_id'];
    }
}
