<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Os cabeçalhos de segurança das respostas do app.
 *
 * Três, não mais. Content-Security-Policy ficou de fora de propósito: o app tem
 * <script> inline no header e no footer, então uma CSP honesta exigiria nonce
 * por requisição. Uma CSP frouxa o bastante para aceitar inline (unsafe-inline)
 * não protege contra quase nada e ainda dá a impressão de proteger — pior que
 * não ter. Quando os scripts saírem para arquivo, vale a pena.
 *
 * Strict-Transport-Security também ficou fora: ele diz ao navegador para nunca
 * mais usar HTTP neste domínio, e isso não se desfaz pelo servidor. Num app que
 * roda em http://localhost e numa hospedagem gratuita, é fácil se trancar do
 * lado de fora.
 */
final class CabecalhosDeSeguranca
{
    /**
     * @return array<string, string>
     */
    public static function lista(): array
    {
        return [
            // O navegador respeita o Content-Type que o servidor declarou em vez
            // de adivinhar pelo conteúdo. Importa aqui porque a pasta de uploads
            // recebe arquivo de usuário: sem isto, um "JPEG" com HTML dentro pode
            // ser tratado como página e rodar script na origem do app.
            'X-Content-Type-Options' => 'nosniff',

            // Contra clickjacking. DENY, e não SAMEORIGIN, porque o app não se
            // coloca dentro de iframe em lugar nenhum — conferido. Permitir o
            // mesmo domínio seria deixar aberta uma porta que ninguém usa.
            'X-Frame-Options' => 'DENY',

            // Nenhuma URL deste app sai no Referer de requisição para fora. As
            // URLs daqui carregam contexto financeiro, e "same-origin" é viável
            // porque o app não tem link externo nenhum — também conferido.
            'Referrer-Policy' => 'same-origin',
        ];
    }

    public static function enviar(): void
    {
        // No CLI (testes, scripts) não há resposta HTTP, e tentar mandar
        // cabeçalho depois de qualquer saída é aviso do PHP.
        if (headers_sent()) {
            return;
        }

        foreach (self::lista() as $nome => $valor) {
            header($nome . ': ' . $valor);
        }
    }
}
