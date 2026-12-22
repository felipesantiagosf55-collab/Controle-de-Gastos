<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\PdoHistoricoRepository;
use App\Repositories\PdoLancamentoRepository;
use PDO;

/**
 * Decide o que fazer com cada linha de um extrato, e grava o que for aprovado.
 *
 * A regra que organiza tudo aqui: **analisar não grava**. A tela mostra o que
 * entraria, o usuário confere, e só então `confirmar()` escreve. Importação de
 * arquivo erra calada — valor no lugar errado parece plausível e ninguém
 * percebe meses depois —, então a conferência humana é parte do desenho, não
 * um enfeite.
 *
 * `confirmar()` refaz a análise em vez de confiar no que voltou do formulário:
 * entre ver a tela e clicar, o mês pode ter fechado e a linha pode ter entrado
 * por outro caminho.
 */
final class ImportacaoService
{
    public const NOVA = 'nova';
    public const DUPLICADA = 'duplicada';
    public const MES_FECHADO = 'mes_fechado';
    public const CREDITO = 'credito';

    public function __construct(
        private readonly PDO $pdo,
        private readonly PdoLancamentoRepository $lancamentos,
        private readonly PdoHistoricoRepository $historico
    ) {}

    /**
     * @param list<array{data: string, descricao: string, valor: float, credito: bool}> $linhas
     * @return list<array{data: string, descricao: string, valor: float, credito: bool, situacao: string}>
     */
    public function analisar(int $userId, array $linhas): array
    {
        if ($linhas === []) {
            return [];
        }

        $datas = array_column($linhas, 'data');
        $existentes = $this->lancamentos->chavesNoPeriodo($userId, min($datas), max($datas));
        $fechados = [];

        $analisadas = [];

        foreach ($linhas as $linha) {
            $mes = substr($linha['data'], 0, 7);
            $fechados[$mes] ??= $this->historico->mesEstaFechado($userId, $mes);

            $analisadas[] = $linha + ['situacao' => match (true) {
                // Pagamento da fatura não é gasto: lançá-lo contaria duas vezes,
                // uma como compra e outra como o pagamento dela.
                $linha['credito'] => self::CREDITO,
                $fechados[$mes] => self::MES_FECHADO,
                isset($existentes[$this->chave($linha)]) => self::DUPLICADA,
                default => self::NOVA,
            }];
        }

        return $analisadas;
    }

    /**
     * Grava as linhas escolhidas, tudo ou nada.
     *
     * @param list<array{data: string, descricao: string, valor: float, credito: bool}> $linhas
     * @param array<int, int> $categoriaPorLinha índice da linha => id da categoria
     * @return array{gravados: int, recusados: list<string>}
     */
    public function confirmar(int $userId, array $linhas, array $categoriaPorLinha): array
    {
        $analisadas = $this->analisar($userId, $linhas);
        $recusados = [];
        $aGravar = [];

        foreach ($categoriaPorLinha as $indice => $categoria) {
            $linha = $analisadas[$indice] ?? null;

            if ($linha === null) {
                continue;
            }

            if ($linha['situacao'] !== self::NOVA) {
                $recusados[] = $linha['descricao'] . ' — ' . self::motivo($linha['situacao']);
                continue;
            }

            $aGravar[] = [$linha, $categoria];
        }

        if ($aGravar === []) {
            return ['gravados' => 0, 'recusados' => $recusados];
        }

        $this->pdo->beginTransaction();

        try {
            foreach ($aGravar as [$linha, $categoria]) {
                // O repositório só insere se a categoria for variável E do dono.
                // Um id trocado no formulário não vira gasto de outra conta.
                $entrou = $this->lancamentos->adicionarGasto(
                    $userId,
                    $categoria,
                    $linha['descricao'],
                    $linha['valor'],
                    $linha['data']
                );

                if (!$entrou) {
                    throw new \RuntimeException(
                        'A categoria escolhida para "' . $linha['descricao'] . '" não é sua ou não é de gasto variável.'
                    );
                }
            }

            $this->pdo->commit();
        } catch (\Throwable $erro) {
            $this->pdo->rollBack();

            throw $erro;
        }

        return ['gravados' => count($aGravar), 'recusados' => $recusados];
    }

    public static function motivo(string $situacao): string
    {
        return match ($situacao) {
            self::DUPLICADA => 'já estava lançado',
            self::MES_FECHADO => 'o mês já foi fechado',
            self::CREDITO => 'é pagamento da fatura, não gasto',
            default => '',
        };
    }

    /** @param array{data: string, descricao: string, valor: float} $linha */
    private function chave(array $linha): string
    {
        return $linha['data'] . '|' . $linha['descricao'] . '|' . number_format($linha['valor'], 2, '.', '');
    }
}
