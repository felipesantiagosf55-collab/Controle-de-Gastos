<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

/**
 * O registro de que alguém aceitou os termos, e de qual versão.
 *
 * A LGPD põe o ônus da prova no controlador (art. 8º, §1º): não basta ter
 * mostrado o checkbox, é preciso poder mostrar depois quem aceitou o quê e
 * quando. Daí guardar a versão junto -- sem ela o registro prova um "sim" a um
 * texto desconhecido.
 *
 * O IP entra pelo mesmo motivo, e só por ele. É dado pessoal: não serve para
 * perfil, para estatística, nem aparece em tela nenhuma.
 */
final class PdoAceiteRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function registrar(int $usuarioId, string $email, string $versao, string $ip): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO aceites_de_termos (usuario_id, email, versao, ip, aceito_em)
             VALUES (?, ?, ?, ?, NOW())'
        );
        $statement->execute([$usuarioId, $email, $versao, $ip]);
    }

    /**
     * O aceite mais recente de uma conta, ou null se não houver.
     *
     * @return array{versao: string, aceito_em: string}|null
     */
    public function ultimoDe(int $usuarioId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT versao, aceito_em FROM aceites_de_termos
              WHERE usuario_id = ? ORDER BY aceito_em DESC, id DESC LIMIT 1'
        );
        $statement->execute([$usuarioId]);
        $linha = $statement->fetch(PDO::FETCH_ASSOC);

        if ($linha === false) {
            return null;
        }

        return ['versao' => (string) $linha['versao'], 'aceito_em' => (string) $linha['aceito_em']];
    }

    /** Quantos aceites a conta tem. Serve para o titular conferir o próprio histórico. */
    public function quantosDe(int $usuarioId): int
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM aceites_de_termos WHERE usuario_id = ?');
        $statement->execute([$usuarioId]);

        return (int) $statement->fetchColumn();
    }
}
