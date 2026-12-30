<?php
declare(strict_types=1);

namespace App\Core;

use App\Repositories\PdoAceiteRepository;

/**
 * Quem ainda não aceitou os termos -- ou aceitou uma versão que já não vale --
 * passa pela tela de aceite antes de usar o site.
 *
 * Existe por causa das contas criadas ANTES de o consentimento ser pedido: o
 * checkbox do cadastro só alcança quem se cadastra depois dele. Serve também à
 * promessa que a política faz: "alteração relevante sobe a versão, e o aceite é
 * pedido novamente no próximo acesso". Subir Termos::VERSAO basta.
 */
final class AceitePendente
{
    /**
     * Rotas que continuam abertas a quem ainda não aceitou.
     *
     * As três primeiras são óbvias: não dá para exigir leitura dos documentos e
     * bloquear o acesso a eles.
     *
     * As outras são a parte que importa. Um aviso que bloqueia TUDO transforma
     * "não concordo" em "perdi meus dados", e a LGPD não permite prender dado
     * pessoal atrás de um aceite: os direitos do art. 18 valem concordando ou
     * não. Então exportar e excluir a conta ficam de pé mesmo com o aceite
     * pendente. Quem discorda sai levando o que é seu, ou apaga tudo.
     */
    private const LIBERADAS = [
        '/privacidade',
        '/termos',
        '/cookies',
        '/aceite',
        '/logout',
        '/exportar',
        '/exportar/csv',
        '/perfil',
        '/perfil/excluir',
    ];

    /**
     * @param array{versao: string, aceito_em: string}|null $ultimoAceite
     */
    public static function precisa(?array $ultimoAceite): bool
    {
        if ($ultimoAceite === null) {
            return true;
        }

        return $ultimoAceite['versao'] !== Termos::VERSAO;
    }

    public static function rotaLiberada(string $caminho): bool
    {
        return in_array($caminho, self::LIBERADAS, true);
    }

    /**
     * Chamada uma vez por requisição, depois do guarda de sessão órfã.
     *
     * Recebe o Request já montado, em vez de reler $_SERVER: calcular o caminho
     * duas vezes convida a divergir numa barra final, e aí a rota liberada
     * deixaria de ser reconhecida bem na hora em que ela é necessária.
     */
    public static function exigir(PdoAceiteRepository $aceites, Request $request): void
    {
        $userId = $_SESSION['user_id'] ?? null;

        if ($userId === null || !is_numeric($userId) || (int) $userId <= 0) {
            return;
        }

        if (self::rotaLiberada($request->path)) {
            return;
        }

        if (!self::precisa($aceites->ultimoDe((int) $userId))) {
            return;
        }

        Response::redirect('/aceite');
    }
}
