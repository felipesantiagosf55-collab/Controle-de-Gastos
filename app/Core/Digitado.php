<?php
declare(strict_types=1);

namespace App\Core;

/**
 * O que o usuário digitou, de uma requisição para a seguinte.
 *
 * Irmã do Flash, e pelo mesmo motivo: no padrão post/redirect/get a resposta
 * do erro é um redirect, e um redirect joga fora o corpo do POST. Sem isto, a
 * mensagem "informe um valor maior que zero" chega num formulário vazio — o
 * usuário lê o que errou e descobre que precisa redigitar o que acertou também.
 *
 * ## A lista é de permissão, não de proibição
 *
 * `guardar()` recebe os campos escolhidos pelo controller, nunca o $_POST
 * inteiro. A diferença importa: com uma lista de proibição, o dia em que
 * alguém acrescentar um campo sensível a um formulário, ele passa a ser
 * guardado por padrão — e ninguém vai notar. Aqui o padrão é não guardar.
 *
 * Mesmo assim há uma segunda tranca contra senha, abaixo. Ela é redundante
 * por enquanto, e é de propósito: o custo é três linhas e o erro que ela evita
 * é senha em texto puro na sessão.
 */
final class Digitado
{
    private const CHAVE = 'digitado';

    /**
     * Teto por campo. Os formulários já têm maxlength, mas maxlength é do
     * navegador: quem posta na mão passa por cima. Sem teto, um valor enorme
     * entra na sessão e fica lá até a próxima página.
     */
    private const LIMITE = 500;

    /** @var array<string, string>|null */
    private static ?array $carregado = null;

    /**
     * Guarda os campos informados para a próxima requisição.
     *
     * @param array<string, mixed> $valores
     */
    public static function guardar(array $valores): void
    {
        $guardar = [];

        foreach ($valores as $campo => $valor) {
            if (self::pareceSegredo($campo) || !is_scalar($valor)) {
                continue;
            }

            $guardar[$campo] = mb_substr((string) $valor, 0, self::LIMITE);
        }

        if ($guardar !== []) {
            $_SESSION[self::CHAVE] = $guardar;
        }
    }

    /**
     * O valor digitado para este campo, ou o padrão.
     *
     * A view chama isto uma vez por campo, então a leitura carrega tudo e
     * limpa a sessão no primeiro acesso — não a cada chamada, senão o segundo
     * campo já viria vazio.
     */
    public static function de(string $campo, string $padrao = ''): string
    {
        return self::carregar()[$campo] ?? $padrao;
    }

    /** Houve erro na requisição anterior? Serve para a view decidir o que focar. */
    public static function existe(): bool
    {
        return self::carregar() !== [];
    }

    /**
     * Senha nunca, em hipótese nenhuma.
     *
     * Guardar senha em texto puro na sessão a deixaria no disco do servidor,
     * em arquivo de sessão, por tempo indeterminado — e ela ainda voltaria
     * preenchida no HTML da página seguinte.
     */
    private static function pareceSegredo(string $campo): bool
    {
        $campo = strtolower($campo);

        foreach (['senha', 'password', 'token', '_csrf', 'secret'] as $palavra) {
            if (str_contains($campo, $palavra)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, string> */
    private static function carregar(): array
    {
        if (self::$carregado === null) {
            $guardado = $_SESSION[self::CHAVE] ?? [];
            unset($_SESSION[self::CHAVE]);

            self::$carregado = [];
            if (is_array($guardado)) {
                foreach ($guardado as $campo => $valor) {
                    if (is_string($campo) && is_scalar($valor)) {
                        self::$carregado[$campo] = (string) $valor;
                    }
                }
            }
        }

        return self::$carregado;
    }
}
