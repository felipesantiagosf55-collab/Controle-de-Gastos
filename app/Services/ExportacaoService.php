<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Planilha;
use App\Repositories\PdoLancamentoRepository;

/**
 * Tira os dados do sistema.
 *
 * O sistema passou a importar antes de saber exportar, e isso é uma dívida: um
 * app de finanças que só aceita dados prende quem o usa.
 *
 * Aqui fica a saída do **usuário**: o CSV dos próprios lançamentos, para abrir
 * numa planilha e conferir. Sai no formato que `ExtratoCsv` lê, então o arquivo
 * exportado volta a entrar pelo /importar.
 *
 * O backup de todas as contas é outra coisa, com outro dono e outro risco:
 * está em `BackupGeralService`, fora do alcance de quem só usa o site.
 */
final class ExportacaoService
{
    public function __construct(private readonly PdoLancamentoRepository $lancamentos) {}

    /** @return array{nome: string, conteudo: string, linhas: int} */
    public function lancamentosEmCsv(int $userId, ?int $ano = null): array
    {
        $de = $ano === null ? null : sprintf('%04d-01-01', $ano);
        $ate = $ano === null ? null : sprintf('%04d-12-31', $ano);

        $registros = $this->lancamentos->paraExportar($userId, $de, $ate);
        $linhas = [];

        foreach ($registros as $registro) {
            $linhas[] = [
                Planilha::data((string) $registro['data']),
                Planilha::data((string) $registro['mes_competencia']),
                (string) $registro['tipo'],
                (string) $registro['categoria'],
                (string) $registro['categoria_tipo'],
                (string) $registro['descricao'],
                Planilha::dinheiro((float) $registro['valor']),
                ((int) $registro['de_despesa_fixa']) === 1 ? 'sim' : 'nao',
            ];
        }

        return [
            // "Data", "Descrição" e "Valor" são nomes que o ExtratoCsv
            // reconhece: é o que deixa o arquivo voltar pelo /importar.
            'nome' => 'lancamentos-' . ($ano === null ? 'tudo' : (string) $ano) . '-' . date('Y-m-d') . '.csv',
            'conteudo' => Planilha::csv(
                // "Mês de competência" é coluna nova e fica DEPOIS de "Data":
                // o ExtratoCsv acha as colunas pelo nome, então acrescentar uma
                // não atrapalha o arquivo voltar pelo /importar.
                ['Data', 'Mês de competência', 'Tipo', 'Categoria', 'Tipo da categoria', 'Descrição', 'Valor', 'De despesa fixa'],
                $linhas
            ),
            'linhas' => count($linhas),
        ];
    }

    /** @return list<int> */
    public function anosDisponiveis(int $userId): array
    {
        return $this->lancamentos->anosComLancamento($userId);
    }
}
