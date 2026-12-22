<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuthMiddleware;
use App\Core\Csrf;
use App\Core\Response;
use App\Repositories\PdoCategoryRepository;
use App\Repositories\PdoRendaRepository;
use App\Services\RelatorioService;
use App\Services\DashboardService;
use App\Services\FechamentoMensalService;

final class DashboardController
{
    public function __construct(
        private readonly DashboardService $dashboard,
        private readonly FechamentoMensalService $closing,
        private readonly PdoRendaRepository $rendas,
        private readonly RelatorioService $relatorios,
        private readonly PdoCategoryRepository $categorias
    ) {}

    public function index(): void
    {
        AuthMiddleware::require();

        $userId = (int) $_SESSION['user_id'];
        $this->closing->executar($userId);

        $dados = $this->dashboard->data($userId);

        Response::view('dashboard', $dados + [
            'rendaAtual' => $this->rendas->vigenteEm($userId),
            'categoriasVariaveis' => $this->categorias->doUsuario($userId, 'variavel'),
            'porCategoria' => $this->relatorios->gastoPorCategoria($userId, (string) $dados['mes']),
            'evolucao' => $this->relatorios->evolucaoMensal($userId, 6),
            'csrf' => Csrf::token(),
            'userName' => $_SESSION['user_name'] ?? '',
        ]);
    }
}
