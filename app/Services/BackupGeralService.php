<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

/**
 * Backup de todas as contas, para quem administra a instalação.
 *
 * Não confundir com `ExportacaoService`: aquele é do usuário e só enxerga os
 * próprios dados. Este enxerga tudo, e por isso vive atrás de token e grava
 * fora da pasta pública.
 *
 * ## O arquivo é o ativo mais sensível da instalação
 *
 * Um export de usuário vaza os gastos de uma pessoa. Este vaza os de todas, de
 * uma vez, num arquivo só. Três coisas seguram isso:
 *
 * 1. Ele é gravado **fora do document root** (irmão de `public/`, não dentro).
 *    Mesmo que alguém adivinhe o nome, não há URL que chegue nele.
 * 2. O nome leva um sufixo aleatório, para o caso de a pasta acabar servida
 *    por configuração errada de servidor.
 * 3. A pasta recebe um `.htaccess` que nega tudo, como cinto e suspensório.
 *
 * ## O que fica de fora, de propósito
 *
 * O hash da senha. Com ele o arquivo deixa de ser "dados" e passa a ser
 * credencial: quem o pegasse levaria material para quebrar senhas offline. O
 * custo dessa escolha é real e precisa ser dito: **restaurar este backup
 * recria os dados, mas não os logins** — as contas voltam sem senha utilizável
 * e precisam de um novo cadastro ou de uma redefinição.
 */
final class BackupGeralService
{
    /** Quantos backups guardar. Hospedagem gratuita costuma limitar inodes. */
    private const QUANTOS_MANTER = 5;

    private const TABELAS = [
        'categorias',
        'lancamentos',
        'despesas_fixas',
        'rendas',
        'cartoes',
        'historico_mensal',
    ];

    public function __construct(
        private readonly PDO $pdo,
        private readonly string $pasta
    ) {}

    /**
     * Gera o backup e grava em disco.
     *
     * @return array{caminho: string, nome: string, bytes: int, usuarios: int, registros: int}
     */
    public function gerar(): array
    {
        $conteudo = $this->montar();
        $this->prepararPasta();

        // O sufixo aleatório não é segredo — é o que impede adivinhar a URL
        // caso a pasta um dia acabe exposta por engano de configuração.
        $nome = sprintf('backup-%s-%s.json', date('Y-m-d-His'), bin2hex(random_bytes(4)));
        $caminho = $this->pasta . '/' . $nome;

        if (file_put_contents($caminho, $conteudo['json'], LOCK_EX) === false) {
            throw new RuntimeException('Não consegui gravar o backup em ' . $this->pasta);
        }

        @chmod($caminho, 0600);
        $this->limparAntigos();

        return [
            'caminho' => $caminho,
            'nome' => $nome,
            'bytes' => strlen($conteudo['json']),
            'usuarios' => $conteudo['usuarios'],
            'registros' => $conteudo['registros'],
        ];
    }

    /** Quando foi o último backup, ou null se nunca houve. */
    public function ultimoEm(): ?int
    {
        $datas = [];

        foreach ($this->existentes() as $arquivo) {
            $quando = filemtime($arquivo);

            // false = o arquivo sumiu entre o glob e o filemtime. Raro, mas
            // ignorar é melhor que deixar um false virar data.
            if ($quando !== false) {
                $datas[] = $quando;
            }
        }

        return $datas === [] ? null : max($datas);
    }

    /** Idade do último backup em dias; null quando não há nenhum. */
    public function diasDesdeOUltimo(): ?float
    {
        $quando = $this->ultimoEm();

        return $quando === null ? null : (time() - $quando) / 86400;
    }

    /** @return array{json: string, usuarios: int, registros: int} */
    private function montar(): array
    {
        $contas = [];
        $registros = 0;

        foreach ($this->usuarios() as $usuario) {
            $id = (int) $usuario['id'];
            $dados = [];

            foreach (self::TABELAS as $tabela) {
                $linhas = $this->linhasDe($tabela, $id);
                $dados[$tabela] = $linhas;
                $registros += count($linhas);
            }

            $contas[] = [
                'nome' => $usuario['nome'],
                'email' => $usuario['email'],
                'criado_em' => $usuario['criado_em'],
                'dados' => $dados,
            ];
        }

        $json = json_encode([
            'gerado_em' => date('c'),
            'formato' => 1,
            'observacao' => 'Sem hash de senha: restaurar recria os dados, não os logins.',
            'contas' => $contas,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($json === false) {
            throw new RuntimeException('Não consegui montar o JSON do backup.');
        }

        return ['json' => $json, 'usuarios' => count($contas), 'registros' => $registros];
    }

    /** @return list<array<string, mixed>> */
    private function usuarios(): array
    {
        // Colunas nomeadas uma a uma: um SELECT * passaria a levar o hash da
        // senha no dia em que alguém acrescentasse uma coluna.
        $statement = $this->pdo->query('SELECT id, nome, email, criado_em FROM usuarios ORDER BY id');

        return $statement === false ? [] : array_values($statement->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @return list<array<string, mixed>> */
    private function linhasDe(string $tabela, int $usuarioId): array
    {
        // O nome da tabela vem da constante acima, nunca de fora.
        $statement = $this->pdo->prepare("SELECT * FROM {$tabela} WHERE usuario_id = ? ORDER BY id");
        $statement->execute([$usuarioId]);

        return array_values(array_map(
            static fn (array $linha): array => array_diff_key($linha, array_flip(['usuario_id'])),
            $statement->fetchAll(PDO::FETCH_ASSOC)
        ));
    }

    private function prepararPasta(): void
    {
        // @ de propósito: o retorno é checado logo abaixo e vira exceção com
        // mensagem útil. Sem o @, o PHP ainda cospe um "mkdir(): No such file
        // or directory" cru no log, que não acrescenta nada.
        if (!is_dir($this->pasta) && !@mkdir($this->pasta, 0700, true) && !is_dir($this->pasta)) {
            throw new RuntimeException('Não consegui criar a pasta de backup: ' . $this->pasta);
        }

        // Cinto e suspensório: a pasta já fica fora do document root, mas se um
        // dia for parar dentro dele por engano, o Apache nega mesmo assim.
        $htaccess = $this->pasta . '/.htaccess';

        if (!is_file($htaccess)) {
            file_put_contents($htaccess, "Require all denied\n<IfModule !mod_authz_core.c>\n    Deny from all\n</IfModule>\n");
        }
    }

    /** @return list<string> */
    private function existentes(): array
    {
        $achados = glob($this->pasta . '/backup-*.json');

        return $achados === false ? [] : $achados;
    }

    private function limparAntigos(): void
    {
        $arquivos = $this->existentes();

        if (count($arquivos) <= self::QUANTOS_MANTER) {
            return;
        }

        usort($arquivos, static fn (string $a, string $b): int => filemtime($b) <=> filemtime($a));

        foreach (array_slice($arquivos, self::QUANTOS_MANTER) as $velho) {
            @unlink($velho);
        }
    }
}
