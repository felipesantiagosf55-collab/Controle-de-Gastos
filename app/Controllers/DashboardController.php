<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuthMiddleware;
use App\Core\CicloDeFatura;
use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\PdoCartaoRepository;
use App\Repositories\PdoCategoryRepository;
use App\Repositories\PdoRendaRepository;
use App\Services\BackupAutomatico;
use App\Services\RelatorioService;
use App\Services\DashboardService;
use App\Services\FechamentoMensalService;

final class DashboardController
{
    /**
     * Com quantos dias de antecedência avisar que a fatura vai fechar.
     *
     * Três porque o aviso serve para decidir de que lado do fechamento uma
     * compra cai, e isso é decisão de poucos dias. Uma semana transformaria o
     * aviso em paisagem: ele ficaria no dashboard um quarto do mês.
     */
    private const AVISA_DIAS_ANTES = 3;

    public function __construct(
        private readonly DashboardService $dashboard,
        private readonly FechamentoMensalService $closing,
        private readonly PdoRendaRepository $rendas,
        private readonly RelatorioService $relatorios,
        private readonly PdoCategoryRepository $categorias,
        private readonly PdoCartaoRepository $cartoes,
        private readonly BackupAutomatico $backup
    ) {}

    public function index(Request $request): void
    {
        AuthMiddleware::require();

        // Sem cron na hospedagem, o backup pega carona aqui. Ele se decide
        // sozinho pela idade do último e nunca propaga erro: ver BackupAutomatico.
        $this->backup->talvezGerar();

        $userId = (int) $_SESSION['user_id'];
        $this->closing->executar($userId);

        // ?mes=AAAA-MM abre um mês passado. Vem da query e não do corpo
        // porque é um endereço: dá para guardar, compartilhar e voltar nele.
        // Quem valida é o DashboardService — isto aqui só repassa.
        $dados = $this->dashboard->data($userId, $request->query['mes'] ?? null);

        Response::view('dashboard', $dados + [
            'rendaAtual' => $this->rendas->vigenteEm($userId),
            'categoriasVariaveis' => $this->categorias->doUsuario($userId, 'variavel'),
            'porCategoria' => $this->relatorios->gastoPorCategoria($userId, (string) $dados['mes']),
            'porCartao' => $this->relatorios->gastoPorCartao($userId, (string) $dados['mes']),
            'evolucao' => $this->relatorios->evolucaoMensal($userId, 6),
            'csrf' => Csrf::token(),
            'userName' => $_SESSION['user_name'] ?? '',
            'avisosDeFatura' => $this->avisosDeFatura($userId),
        ]);
    }

    /**
     * Cartões ativos que pedem atenção: a fatura fechou e espera pagamento, ou
     * está a poucos dias de fechar.
     *
     * Cartão desativado não entra: desativar existe justamente para calar o
     * aviso de um cartão que o usuário não usa mais, sem apagar o cadastro.
     *
     * @return list<array{nome: string, ciclo: CicloDeFatura, fechada: bool}>
     */
    private function avisosDeFatura(int $userId): array
    {
        $avisos = [];

        foreach ($this->cartoes->doUsuario($userId, false) as $cartao) {
            $ciclo = CicloDeFatura::de(
                (int) $cartao['dia_fechamento'],
                (int) $cartao['dia_vencimento']
            );

            // Um cartão rende um aviso só. Qual deles, prestesAFechar() decide.
            if ($ciclo->fechada) {
                $avisos[] = ['nome' => (string) $cartao['nome'], 'ciclo' => $ciclo, 'fechada' => true];
            } elseif ($ciclo->prestesAFechar(self::AVISA_DIAS_ANTES)) {
                $avisos[] = ['nome' => (string) $cartao['nome'], 'ciclo' => $ciclo, 'fechada' => false];
            }
        }

        return $avisos;
    }
}
