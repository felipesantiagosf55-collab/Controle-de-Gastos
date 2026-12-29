<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

/**
 * Tentativas de login erradas, contadas por (conta, IP).
 *
 * Antes isso morava em duas colunas de `usuarios`, e o contador era da conta
 * inteira: quem soubesse o e-mail errava cinco senhas e trancava o dono. Ver
 * o porquê da troca em app/Migrations/009_tentativas_por_ip.sql.
 */
final class PdoTentativaLoginRepository
{
    /** Erros seguidos, do mesmo IP, antes de bloquear. */
    public const MAX_TENTATIVAS = 5;

    /** Quanto dura o bloqueio daquele IP. */
    public const BLOQUEIO_MINUTOS = 15;

    /**
     * Depois de quantos dias uma linha parada é lixo.
     *
     * Ela só serve enquanto o contador significa alguma coisa; guardada além
     * disso vira registro de quem acessou de onde, que não é o que esta
     * tabela existe para fazer.
     */
    private const DIAS_ATE_LIMPAR = 7;

    public function __construct(private readonly PDO $pdo) {}

    /** Até quando este IP está bloqueado nesta conta, ou null. */
    public function bloqueadoAte(int $usuarioId, string $ip): ?\DateTimeImmutable
    {
        $s = $this->pdo->prepare(
            'SELECT bloqueado_ate FROM tentativas_login
              WHERE usuario_id = ? AND ip = ? AND bloqueado_ate > NOW()'
        );
        $s->execute([$usuarioId, $ip]);
        $ate = $s->fetchColumn();

        return is_string($ate) ? new \DateTimeImmutable($ate) : null;
    }

    /**
     * Conta mais um erro e, chegando ao teto, bloqueia este IP.
     *
     * Um INSERT ... ON DUPLICATE KEY UPDATE em vez de SELECT-depois-UPDATE:
     * duas tentativas simultâneas do mesmo IP não podem fazer o contador
     * perder uma delas.
     *
     * ATENÇÃO à ordem do SET. No ON DUPLICATE KEY UPDATE as atribuições valem
     * da esquerda para a direita, e cada uma já enxerga as anteriores
     * aplicadas. Como `tentativas` é incrementada na linha de cima, o IF
     * abaixo lê o valor NOVO — por isso compara `tentativas >= MAX`, sem
     * somar de novo. A primeira versão escrevia `tentativas + 1 >= MAX` e
     * trancava um erro cedo demais; o teste de integração pega isso.
     */
    public function registrarErro(int $usuarioId, string $ip): void
    {
        $this->pdo->prepare(
            'INSERT INTO tentativas_login (usuario_id, ip, tentativas, atualizado_em)
                  VALUES (?, ?, 1, NOW())
             ON DUPLICATE KEY UPDATE
                  tentativas = tentativas + 1,
                  atualizado_em = NOW(),
                  bloqueado_ate = IF(tentativas >= ?, NOW() + INTERVAL ? MINUTE, bloqueado_ate)'
        )->execute([$usuarioId, $ip, self::MAX_TENTATIVAS, self::BLOQUEIO_MINUTOS]);
    }

    /** Acertou a senha: aquele IP volta a zero naquela conta. */
    public function limpar(int $usuarioId, string $ip): void
    {
        $this->pdo->prepare('DELETE FROM tentativas_login WHERE usuario_id = ? AND ip = ?')
            ->execute([$usuarioId, $ip]);
    }

    /** Trocar a senha perdoa a conta inteira: quem provou ser o dono não espera. */
    public function limparConta(int $usuarioId): void
    {
        $this->pdo->prepare('DELETE FROM tentativas_login WHERE usuario_id = ?')
            ->execute([$usuarioId]);
    }

    /**
     * Apaga o que já não conta nem bloqueia.
     *
     * Pega carona no login errado, que é raro, em vez de pedir um cron que
     * esta hospedagem não tem.
     */
    public function limparAntigas(): void
    {
        $this->pdo->prepare(
            'DELETE FROM tentativas_login
              WHERE atualizado_em < NOW() - INTERVAL ? DAY
                AND (bloqueado_ate IS NULL OR bloqueado_ate < NOW())'
        )->execute([self::DIAS_ATE_LIMPAR]);
    }
}
