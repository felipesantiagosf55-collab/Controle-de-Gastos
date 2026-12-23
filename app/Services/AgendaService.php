<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\CicloDeFatura;
use App\Core\Ics;
use App\Repositories\PdoCartaoRepository;
use App\Repositories\PdoUserRepository;

/**
 * O feed de calendário das faturas.
 *
 * Existe porque é a única forma de o app avisar com o site fechado. A
 * hospedagem não tem cron, e-mail precisaria de SMTP externo e, pior, de algo
 * que dispare o envio; Web Push tem o mesmo problema. O calendário inverte a
 * direção: em vez de o site procurar o usuário, o celular dele vem buscar o
 * arquivo sozinho, de tempos em tempos, e o alarme é do próprio sistema.
 *
 * ## O link é a senha
 *
 * Um app de calendário não faz login: ele busca uma URL. Então o token na URL é
 * a credencial inteira, como nos feeds privados do Google Calendar. Daí as
 * decisões em volta dele:
 *
 * - 32 bytes aleatórios (64 hex). Não é exagero: a URL pode acabar num histórico
 *   de navegador, num print, num log de proxy. O custo de ser longa é zero.
 * - Só existe se o usuário pedir. Gerar para todo mundo criaria uma URL secreta
 *   válida que ninguém sabe que existe — pior que não ter.
 * - Revogável a qualquer momento, e revogar invalida na hora.
 * - **O feed não leva valor nenhum.** Nome do cartão e datas, só. Quem pegar o
 *   link descobre que existe um cartão chamado "Nubank" que fecha dia 26 — não
 *   quanto se gastou, nem em quê. O estrago possível é pequeno de propósito.
 *
 * O token fica em claro no banco, e não com hash como as senhas. É escolha, não
 * descuido: com hash, o usuário veria a URL uma única vez e não teria como
 * recuperá-la para um segundo aparelho. Dado que o feed não expõe valores, a
 * usabilidade ganha — e quem perder o link revoga e gera outro.
 */
final class AgendaService
{
    /** Quantos meses à frente o feed descreve. */
    private const MESES = 12;

    /** Com quantos dias de antecedência o alarme toca, igual ao aviso do painel. */
    private const AVISA_DIAS_ANTES = 3;

    public function __construct(
        private readonly PdoUserRepository $usuarios,
        private readonly PdoCartaoRepository $cartoes
    ) {
    }

    /** Gera (ou troca) o token e devolve o novo. */
    public function gerarToken(int $userId): string
    {
        $token = bin2hex(random_bytes(32));
        $this->usuarios->definirTokenAgenda($userId, $token);

        return $token;
    }

    public function revogar(int $userId): void
    {
        $this->usuarios->definirTokenAgenda($userId, null);
    }

    public function tokenDe(int $userId): ?string
    {
        $usuario = $this->usuarios->findById($userId);
        $token = $usuario['token_agenda'] ?? null;

        return is_string($token) && $token !== '' ? $token : null;
    }

    /**
     * O calendário de quem tem este token, ou null se o token não vale.
     *
     * Devolver null, e não um calendário vazio, é o que deixa a rota responder
     * 404 — um token revogado tem que parar de funcionar de forma visível.
     */
    public function calendarioPorToken(string $token, string $dominio): ?string
    {
        // Cortar pelo tamanho antes de ir ao banco: o token tem tamanho fixo, e
        // qualquer coisa fora disso é ruído, não uma tentativa plausível.
        if (strlen($token) !== 64 || !ctype_xdigit($token)) {
            return null;
        }

        $usuario = $this->usuarios->porTokenAgenda($token);

        if ($usuario === null) {
            return null;
        }

        return $this->calendarioDe((int) $usuario['id'], $dominio);
    }

    private function calendarioDe(int $userId, string $dominio): string
    {
        $ics = new Ics('Faturas dos cartões', $dominio);

        foreach ($this->cartoes->doUsuario($userId, false) as $cartao) {
            $nome = (string) $cartao['nome'];
            $id = (int) $cartao['id'];

            $ciclos = CicloDeFatura::proximosCiclos(
                (int) $cartao['dia_fechamento'],
                (int) $cartao['dia_vencimento'],
                self::MESES
            );

            foreach ($ciclos as $ciclo) {
                $competencia = $ciclo['fechamento']->format('Ym');

                // O alarme fica no fechamento, não no vencimento: é o fechamento
                // que tem ação antes da data (decidir de que lado da fatura uma
                // compra cai). O vencimento vira evento sem alarme, para a data
                // aparecer na agenda sem disputar atenção com o aviso útil.
                $ics->evento(
                    'fatura-' . $id . '-fecha-' . $competencia,
                    $ciclo['fechamento'],
                    'Fatura do ' . $nome . ' fecha',
                    'Compras a partir de amanhã entram na próxima fatura. '
                        . 'Vence em ' . $ciclo['vencimento']->format('d/m') . '.',
                    self::AVISA_DIAS_ANTES
                );

                $ics->evento(
                    'fatura-' . $id . '-vence-' . $competencia,
                    $ciclo['vencimento'],
                    'Vence a fatura do ' . $nome,
                    'Fechou em ' . $ciclo['fechamento']->format('d/m') . '.'
                );
            }
        }

        return $ics->render();
    }
}
