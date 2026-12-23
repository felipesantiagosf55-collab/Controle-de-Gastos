<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuthMiddleware;
use App\Core\Csrf;
use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Services\AgendaService;

final class AgendaController
{
    public function __construct(private readonly AgendaService $agenda)
    {
    }

    /**
     * O feed. **Única rota do app sem sessão** — e tem que ser.
     *
     * Um app de calendário não faz login nem guarda cookie: ele busca a URL e
     * pronto. Quem autentica aqui é o token, e só ele. Por isso o token é a
     * credencial inteira, com as consequências documentadas em AgendaService.
     */
    public function feed(Request $request): void
    {
        // query, e não input(): input() lê só o corpo do POST, e isto é um GET.
        $token = (string) ($request->query['t'] ?? '');
        $calendario = $this->agenda->calendarioPorToken($token, $this->dominio());

        if ($calendario === null) {
            // 404, e não 403: um 403 confirmaria que o endereço existe e que só
            // faltou o token certo. O 404 não conta nada a quem está tentando.
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            echo "Calendário não encontrado.\n";
            return;
        }

        header('Content-Type: text/calendar; charset=utf-8');
        header('Content-Disposition: inline; filename="faturas.ics"');
        header('Content-Length: ' . strlen($calendario));

        // O feed é pessoal: nenhum proxy no caminho deve guardar uma cópia.
        header('Cache-Control: private, no-store');

        echo $calendario;
    }

    public function gerar(Request $request): void
    {
        AuthMiddleware::require();

        if (!Csrf::valido($request)) {
            Flash::erro('Sessão expirada. Tente de novo.');
            Response::back('/perfil');
        }

        $this->agenda->gerarToken((int) $_SESSION['user_id']);
        Flash::sucesso('Link do calendário gerado. O anterior, se existia, parou de funcionar.');
        Response::back('/perfil');
    }

    public function revogar(Request $request): void
    {
        AuthMiddleware::require();

        if (!Csrf::valido($request)) {
            Flash::erro('Sessão expirada. Tente de novo.');
            Response::back('/perfil');
        }

        $this->agenda->revogar((int) $_SESSION['user_id']);
        Flash::sucesso('Link revogado. O calendário parou de atualizar nos aparelhos.');
        Response::back('/perfil');
    }

    /** Só para compor UIDs estáveis; não é usado para decidir nada. */
    private function dominio(): string
    {
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'controle-de-gastos.local');

        return preg_replace('/[^A-Za-z0-9.\-]/', '', $host) ?: 'controle-de-gastos.local';
    }
}
