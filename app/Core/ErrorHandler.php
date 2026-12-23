<?php
declare(strict_types=1);

namespace App\Core;

use ErrorException;
use Throwable;

/**
 * Captura tudo que escapar e decide o que o navegador pode ver.
 *
 * Sem isto, uma exceção não tratada (por exemplo o MySQL fora do ar) despejava
 * na página o stack trace completo: caminho absoluto dos arquivos, números de
 * linha e a cadeia de chamadas — um mapa do código entregue a quem acessasse.
 *
 * Em APP_ENV=local o detalhe continua aparecendo, que é o que serve para
 * desenvolver. Em qualquer outro valor, inclusive quando APP_ENV não está
 * definido, o navegador recebe só uma página genérica e o detalhe vai para o
 * log do servidor.
 */
final class ErrorHandler
{
    private static bool $registrado = false;

    public static function registrar(): void
    {
        if (self::$registrado) {
            return;
        }
        self::$registrado = true;

        $ambienteLocal = self::ambienteLocal();

        error_reporting(E_ALL);
        ini_set('log_errors', '1');
        ini_set('display_errors', $ambienteLocal ? '1' : '0');

        // Transforma avisos e notices em exceções, para que nada passe batido.
        set_error_handler(static function (int $severidade, string $mensagem, string $arquivo, int $linha): bool {
            if ((error_reporting() & $severidade) === 0) {
                return false;
            }

            throw new ErrorException($mensagem, 0, $severidade, $arquivo, $linha);
        });

        set_exception_handler(static function (Throwable $erro) use ($ambienteLocal): void {
            self::reportar($erro, $ambienteLocal);
        });

        register_shutdown_function(static function () use ($ambienteLocal): void {
            $erro = error_get_last();
            if ($erro === null || !in_array($erro['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
                return;
            }

            self::reportar(
                new ErrorException($erro['message'], 0, $erro['type'], $erro['file'], $erro['line']),
                $ambienteLocal
            );
        });
    }

    private static function ambienteLocal(): bool
    {
        return strtolower(trim((string) Config::get('APP_ENV', 'production'))) === 'local';
    }

    private static function reportar(Throwable $erro, bool $ambienteLocal): void
    {
        error_log(sprintf(
            '[%s] %s em %s:%d%s%s',
            $erro::class,
            $erro->getMessage(),
            $erro->getFile(),
            $erro->getLine(),
            PHP_EOL,
            $erro->getTraceAsString()
        ));

        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: text/html; charset=UTF-8');
        }

        $escapar = static fn (string $valor): string => htmlspecialchars($valor, ENT_QUOTES, 'UTF-8');

        echo '<!doctype html><html lang="pt-BR"><meta charset="UTF-8">';
        echo '<title>Erro inesperado</title>';
        echo '<h1>Algo deu errado</h1>';
        echo '<p>Não foi possível concluir a operação. Tente novamente em instantes.</p>';

        if ($ambienteLocal) {
            echo '<hr><p><strong>Detalhe (visível porque APP_ENV=local):</strong></p>';
            echo '<p>' . $escapar($erro::class . ': ' . $erro->getMessage()) . '</p>';
            echo '<p>' . $escapar($erro->getFile() . ':' . $erro->getLine()) . '</p>';
            echo '<pre>' . $escapar($erro->getTraceAsString()) . '</pre>';
        }

        echo '</html>';
    }
}
