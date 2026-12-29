<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Nome de mês em português.
 *
 * Existia copiado em dashboard.php e historico.php, e a tela de importar seria
 * a terceira cópia — por isso virou um lugar só. Não usa IntlDateFormatter de
 * propósito: a extensão intl não é garantida na hospedagem, e um nome de mês
 * errado numa tela seria um jeito bobo de descobrir isso em produção.
 */
final class Mes
{
    /** @var array<int, string> */
    private const NOMES = [
        1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho',
        'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro',
    ];

    /** "2026-12" vira "dezembro de 2026". O que não for mês volta como veio. */
    public static function porExtenso(mixed $aaaamm): string
    {
        $texto = (string) $aaaamm;
        $partes = explode('-', $texto);

        if (count($partes) < 2 || !isset(self::NOMES[(int) $partes[1]])) {
            return $texto;
        }

        return self::NOMES[(int) $partes[1]] . ' de ' . $partes[0];
    }

    /** Só o nome: "dezembro". Fora de 1..12 volta o número como texto. */
    public static function nome(int $numero): string
    {
        return self::NOMES[$numero] ?? (string) $numero;
    }
}
