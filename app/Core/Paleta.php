<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Paleta categórica dos gráficos e das categorias.
 *
 * Não é uma escolha estética: esta ordem de matizes é validada para daltonismo
 * (separação CVD Delta E >= 8 e visão normal >= 15 entre pares vizinhos). Por
 * isso o usuário escolhe a cor de uma categoria DENTRO desta lista, em vez de
 * um seletor livre — assim nenhum gráfico acaba com duas fatias que parte das
 * pessoas não consegue distinguir.
 */
final class Paleta
{
    /** Ordem fixa. Nunca reordenar nem ciclar: a ordem é o mecanismo de segurança. */
    public const CATEGORICAS = [
        '#257de0' => 'Azul',
        '#f47230' => 'Laranja',
        '#00b894' => 'Água',
        '#f2a600' => 'Amarelo',
        '#ee7fac' => 'Rosa',
        '#008a17' => 'Verde',
        '#6a4ce2' => 'Violeta',
        '#ec4647' => 'Vermelho',
    ];

    /**
     * O mesmo matiz, re-escalonado para a superfície escura — NÃO é outra
     * paleta, nem um clareamento automático das cores claras. Cada passo foi
     * validado contra o cartão escuro (#232120) com o mesmo script: banda de
     * luminosidade, piso de croma, separação CVD >= 8 e contraste >= 3:1.
     */
    public const CATEGORICAS_ESCURAS = [
        '#257de0' => '#338ced',
        '#f47230' => '#e76624',
        '#00b894' => '#00a888',
        '#f2a600' => '#d28e05',
        '#ee7fac' => '#e24d8b',
        '#008a17' => '#0aac23',
        '#6a4ce2' => '#9887ef',
        '#ec4647' => '#eb6263',
    ];

    /** Cinza neutro, para "Outros" e para o agrupamento de resto nos gráficos. */
    public const NEUTRA = '#6b7280';

    /** O neutro precisa clarear para continuar visível no escuro. */
    public const NEUTRA_ESCURA = '#8b9099';

    /** Nome da variável CSS de cada matiz, na ordem fixa. */
    private const VARIAVEIS = [
        '#257de0' => 'azul',
        '#f47230' => 'laranja',
        '#00b894' => 'agua',
        '#f2a600' => 'amarelo',
        '#ee7fac' => 'rosa',
        '#008a17' => 'verde',
        '#6a4ce2' => 'violeta',
        '#ec4647' => 'vermelho',
    ];

    public static function valida(string $cor): bool
    {
        return isset(self::CATEGORICAS[strtolower($cor)]) || strtolower($cor) === self::NEUTRA;
    }

    public static function ouPadrao(string $cor): string
    {
        $cor = strtolower(trim($cor));

        return self::valida($cor) ? $cor : self::NEUTRA;
    }

    /**
     * A cor como o SVG deve escrevê-la: uma variável CSS com o tom claro de
     * reserva. O gráfico é montado no servidor e não tem como saber o tema de
     * quem está olhando — quem troca de tom é a folha de estilo.
     *
     * O valor devolvido sai SEMPRE das constantes acima, nunca da string
     * recebida: isto entra num atributo `style`, e ali não se injeta entrada
     * de usuário. Cor desconhecida vira o neutro.
     */
    public static function corCss(string $cor): string
    {
        $cor = strtolower(trim($cor));
        $nome = self::VARIAVEIS[$cor] ?? null;

        if ($nome === null) {
            return 'var(--c-neutra, ' . self::NEUTRA . ')';
        }

        return 'var(--c-' . $nome . ', ' . $cor . ')';
    }
}
