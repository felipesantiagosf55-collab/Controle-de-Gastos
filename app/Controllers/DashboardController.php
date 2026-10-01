<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\AuthMiddleware; use App\Core\Response; use App\Services\DashboardService; use App\Services\FechamentoMensalService; use App\Repositories\PdoTransactionRepository;
final class DashboardController
{
    public function __construct(private readonly DashboardService $dashboard, private readonly FechamentoMensalService $closing, private readonly PdoTransactionRepository $repo) {}
    public function index(): void { AuthMiddleware::require(); $id=(int)$_SESSION['user_id'];$this->closing->executar($id); Response::view('dashboard', $this->dashboard->data($id) + ['rendaAtual'=>$this->repo->currentIncome($id),'categoriasVariaveis'=>$this->repo->variableCategories(),'csrf'=>AuthController::csrf(), 'userName'=>$_SESSION['user_name'] ?? '']); }
}