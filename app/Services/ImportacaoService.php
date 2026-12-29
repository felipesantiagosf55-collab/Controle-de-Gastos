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
 *
 * O mês de competência vale para o ARQUIVO INTEIRO, e não linha a linha. Uma
 * fatura é paga de uma vez, com um salário só: a que fecha em 05/01 traz
 * compras de 06/12 a 05/01 e todas saem do salário de dezembro. Antes, cada
 * compra entrava com a data dela e a mesma fatura caía rachada em dois meses.
 * A data real de cada compra não se perde — vai em data_compra.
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
     * Mês que o arquivo provavelmente é, para já vir escolhido na tela.
     *
     * É o mês onde está a MAIORIA das compras, não o da última: a fatura que
     * fecha em 05/01 tem três ou quatro compras de janeiro contra um mês
     * inteiro de dezembro, e é dezembro que a paga. Empate vai para o mês mais
     * recente, que é a convenção mais comum.
     *
     * É só um palpite sobre o conteúdo do arquivo, e a pessoa troca na tela.
     * Quem vai acertar isto sem palpite é a regra por cartão, que ainda não
     * existe: cada cartão sabe com qual salário é pago.
     *
     * @param list<array{data: string, descricao: string, valor: float, credito: bool}> $linhas
     */
    public static function mesSugerido(array $linhas, ?string $padrao = null): string
    {
        $contagem = [];

        foreach ($linhas as $linha) {
            // Crédito é pagamento da fatura, não compra: deixá-lo votar
            // puxaria o palpite para o mês em que a fatura foi paga.
            if ($linha['credito']) {
                continue;
            }

            $mes = substr($linha['data'], 0, 7);
            $contagem[$mes] = ($contagem[$mes] ?? 0) + 1;
        }

        if ($contagem === []) {
            return $padrao ?? date('Y-m');
        }

        // Do mais recente para o mais antigo antes de ordenar por contagem:
        // arsort preserva a ordem de entrada no empate, então o mais recente
        // ganha sem precisar de comparação extra.
        krsort($contagem);
        arsort($contagem);

        return (string) array_key_first($contagem);
    }

    /**
     * @param list<array{data: string, descricao: string, valor: float, credito: bool}> $linhas
     * @param string $mesCompetencia mês 'AAAA-MM' em que o arquivo inteiro conta
     * @return list<array{data: string, descricao: string, valor: float, credito: bool, situacao: string}>
     */
    public function analisar(int $userId, array $linhas, string $mesCompetencia): array
    {
        if ($linhas === []) {
            return [];
        }

        $datas = array_column($linhas, 'data');
        $existentes = $this->lancamentos->chavesNoPeriodo($userId, min($datas), max($datas));

        // Uma pergunta só, e não uma por linha: o arquivo inteiro vai para o
        // mesmo mês, então ou ele aceita todas ou nenhuma.
        $mesFechado = $this->historico->mesEstaFechado($userId, $mesCompetencia);

        $analisadas = [];

        foreach ($linhas as $linha) {
            $analisadas[] = $linha + ['situacao' => match (true) {
                // Pagamento da fatura não é gasto: lançá-lo contaria duas vezes,
                // uma como compra e outra como o pagamento dela.
                $linha['credito'] => self::CREDITO,
                $mesFechado => self::MES_FECHADO,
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
     * @param string $mesCompetencia mês 'AAAA-MM' em que o arquivo inteiro conta
     * @return array{gravados: int, recusados: list<string>}
     */
    public function confirmar(
        int $userId,
        array $linhas,
        array $categoriaPorLinha,
        string $mesCompetencia,
        ?int $cartaoId = null
    ): array
    {
        // Antes de percorrer linha a linha: se o mês está fechado, TODAS caem
        // pelo mesmo motivo. Sem este atalho sai uma mensagem de recusa por
        // linha — numa fatura de cinquenta compras, cinquenta avisos dizendo a
        // mesma coisa. Efeito de o mês ter passado a valer para o arquivo
        // inteiro; linha a linha, isso quase nunca acontecia.
        if ($this->historico->mesEstaFechado($userId, $mesCompetencia)) {
            return [
                'gravados' => 0,
                'recusados' => [
                    'o mês escolhido está fechado — reabra ele no histórico e importe de novo',
                ],
            ];
        }

        $analisadas = $this->analisar($userId, $linhas, $mesCompetencia);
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
                // Dia 1 do mês escolhido como competência, e a data real da
                // compra ao lado. Linha importada SEMPRE grava data_compra,
                // mesmo quando cai no mesmo mês: assim "data_compra IS NULL"
                // quer dizer exatamente "foi digitado à mão", sem exceção que
                // alguém precise lembrar depois.
                $entrou = $this->lancamentos->adicionarGasto(
                    $userId,
                    $categoria,
                    $linha['descricao'],
                    $linha['valor'],
                    $mesCompetencia . '-01',
                    $linha['data'],
                    $cartaoId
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
            self::MES_FECHADO => 'o mês já foi fechado — dá para reabrir no histórico',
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
