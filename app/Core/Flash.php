<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Mensagens de uma requisição para a seguinte (padrão post/redirect/get).
 *
 * Antes cada controller escrevia direto em $_SESSION['flash'] e só a tela de
 * login lia essa chave — as mensagens de erro do dashboard e do upload de foto
 * nunca apareciam e vazavam para o próximo login. Agora quem exibe é o partial
 * partials/flash.php, incluído no header, então vale para todas as telas.
 */
final class Flash
{
    private const CHAVE = 'flash';

    public static function erro(string $mensagem): void
    {
        self::adicionar('erro', $mensagem);
    }

    public static function sucesso(string $mensagem): void
    {
        self::adicionar('sucesso', $mensagem);
    }

    /** @param iterable<string> $mensagens */
    public static function erros(iterable $mensagens): void
    {
        foreach ($mensagens as $mensagem) {
            self::adicionar('erro', (string) $mensagem);
        }
    }

    /**
     * Devolve as mensagens pendentes e as remove da sessão.
     *
     * @return list<array{tipo: string, mensagem: string}>
     */
    public static function consumir(): array
    {
        $mensagens = $_SESSION[self::CHAVE] ?? [];
        unset($_SESSION[self::CHAVE]);

        return is_array($mensagens) ? array_values($mensagens) : [];
    }

    private static function adicionar(string $tipo, string $mensagem): void
    {
        if (trim($mensagem) === '') {
            return;
        }

        $_SESSION[self::CHAVE][] = ['tipo' => $tipo, 'mensagem' => $mensagem];
    }
}
