<?php
declare(strict_types=1);

namespace App\Core;

/**
 * A versão dos documentos legais e quem responde por eles.
 *
 * A VERSÃO fica numa constante porque é parte do código: o registro de aceite
 * guarda esse número, e é ele que diz A QUE texto a pessoa disse sim. Mudou o
 * que a política promete, sobe a versão e os aceites antigos continuam
 * apontando para o documento que valia na época. Correção de redação que não
 * altera o que é coletado, por que, nem por quanto tempo NÃO muda a versão --
 * senão a versão vira contador de revisão e deixa de significar alguma coisa.
 *
 * Já o CONTROLADOR vem do .env, e não daqui, por dois motivos. É configuração
 * de quem publica, não código: duas instalações do mesmo programa têm
 * controladores diferentes. E o repositório é público -- nome, e-mail de
 * contato e comarca de uma pessoa real não têm por que entrar no histórico do
 * Git.
 */
final class Termos
{
    public const VERSAO = '1.0';

    /** Quando esta versão passou a valer, para o cabeçalho das páginas. */
    public const EM_VIGOR_DESDE = '2026-12-29';

    /** Nome ou razão social de quem responde pelos dados (LGPD, art. 9º, III). */
    public static function controlador(): string
    {
        return trim((string) Config::get('LEGAL_CONTROLADOR', ''));
    }

    /** Canal para o titular exercer os direitos do art. 18. */
    public static function contato(): string
    {
        return trim((string) Config::get('LEGAL_CONTATO', ''));
    }

    /** Comarca do foro de eleição. Em branco, vale a regra legal. */
    public static function foro(): string
    {
        return trim((string) Config::get('LEGAL_FORO', ''));
    }

    /**
     * Dá para identificar o controlador?
     *
     * Em branco, as páginas mostram um aviso em vez de inventar um nome: um
     * controlador fictício é pior que nenhum, porque dá aparência de
     * conformidade a um documento que não cumpre o art. 9º.
     */
    public static function identificado(): bool
    {
        return self::controlador() !== '' && self::contato() !== '';
    }
}
