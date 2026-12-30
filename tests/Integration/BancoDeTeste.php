<?php
declare(strict_types=1);

namespace Tests\Integration;

use PDO;
use PDOException;

/**
 * Banco só para os testes.
 *
 * Nunca toca o banco da aplicação: usa `<DB_NAME>_test`, recria do zero a
 * partir das migrações e é esvaziado entre os testes. Se o MySQL não estiver
 * de pé, devolve null e cada teste se marca como skipped — assim a suíte roda
 * numa máquina sem banco sem virar falha vermelha.
 */
final class BancoDeTeste
{
    private static ?PDO $pdo = null;
    private static bool $tentou = false;

    public static function conectar(): ?PDO
    {
        if (self::$tentou) {
            return self::$pdo;
        }
        self::$tentou = true;

        $env = self::lerEnv();
        $banco = ($env['DB_NAME'] ?? 'meus_gastos') . '_test';

        try {
            $dsn = sprintf(
                'mysql:host=%s;port=%s;charset=utf8mb4',
                $env['DB_HOST'] ?? '127.0.0.1',
                $env['DB_PORT'] ?? '3306'
            );
            $pdo = new PDO($dsn, $env['DB_USER'] ?? 'root', $env['DB_PASSWORD'] ?? '', [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);

            // O MySQL do XAMPP vem sem modo estrito; o do CI vem com ele. Sem isto
            // um valor fora de ENUM ou um texto longo demais é só aviso aqui e
            // erro lá, e o teste passa na máquina e quebra depois de subir.
            // Igualar o modo faz a diferença aparecer onde dá para consertar.
            $pdo->exec(
                "SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,"
                . "NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'"
            );

            // Mesmo motivo do sql_mode, e mesmo que Database faz em produção: sem
            // alinhar, data_competencia (do PHP) e criado_em (do MySQL) ficam em
            // fusos diferentes, e nenhum teste perceberia.
            $ajuste = $pdo->prepare('SET SESSION time_zone = ?');
            $ajuste->execute([\App\Core\Relogio::deslocamentoSql()]);

            $pdo->exec("DROP DATABASE IF EXISTS `{$banco}`");
            $pdo->exec("CREATE DATABASE `{$banco}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $pdo->exec("USE `{$banco}`");

            self::migrar($pdo);
            self::$pdo = $pdo;
        } catch (PDOException) {
            self::$pdo = null;
        }

        return self::$pdo;
    }

    private static function migrar(PDO $pdo): void
    {
        $arquivos = glob(dirname(__DIR__, 2) . '/app/Migrations/*.sql') ?: [];
        sort($arquivos);

        foreach ($arquivos as $arquivo) {
            $pdo->exec((string) file_get_contents($arquivo));
        }
    }

    public static function limpar(PDO $pdo): void
    {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        // tentativas_login vem antes de usuarios: a FK é ON DELETE CASCADE, mas
        // TRUNCATE não dispara cascade — tabela nova esquecida aqui vira teste
        // que passa sozinho e falha na suíte inteira.
        foreach (['historico_mensal', 'lancamentos', 'despesas_fixas', 'rendas', 'cartoes', 'categorias', 'aceites_de_termos', 'tentativas_login', 'usuarios'] as $tabela) {
            $pdo->exec("TRUNCATE TABLE `{$tabela}`");
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    /** @return array<string, string> */
    /**
     * Configuração do banco de teste, do `.env` ou do ambiente.
     *
     * A variável de ambiente ganha do arquivo, e é isso que faz o CI rodar:
     * lá não existe `.env`, e o banco é um serviço configurado por variável.
     *
     * @return array<string, string>
     */
    private static function lerEnv(): array
    {
        $valores = [];
        $caminho = dirname(__DIR__, 2) . '/.env';

        if (is_file($caminho)) {
            foreach (file($caminho, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $linha) {
                if (str_starts_with(trim($linha), '#') || !str_contains($linha, '=')) {
                    continue;
                }
                [$chave, $valor] = explode('=', $linha, 2);
                $valores[trim($chave)] = trim($valor);
            }
        }

        foreach (['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASSWORD'] as $chave) {
            $doAmbiente = getenv($chave);

            // === false, e não empty(): senha vazia é uma senha válida, e é
            // justamente a do serviço de banco no CI.
            if ($doAmbiente !== false) {
                $valores[$chave] = $doAmbiente;
            }
        }

        return $valores;
    }
}
