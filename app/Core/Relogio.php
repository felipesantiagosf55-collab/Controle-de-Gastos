<?php
declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;

/**
 * O fuso da aplicação, em um lugar só.
 *
 * Sem isto o PHP usa o fuso do php.ini, que no XAMPP vem "Europe/Berlin" e
 * numa hospedagem costuma vir UTC. Nenhum dos dois é onde o usuário está, e a
 * diferença não é acadêmica: a partir das 20h em São Paulo o PHP de Berlim já
 * virou o dia, então o gasto lançado à noite nasce com a data de amanhã, o
 * painel pula de mês na virada e a fatura avisa um dia adiantado.
 *
 * O banco é o outro lado do mesmo problema. `data_competencia` vem do PHP e
 * `criado_em` vem do CURRENT_TIMESTAMP do MySQL: sem alinhar os dois, a mesma
 * linha guarda dois fusos. Quem alinha é Database::connection(), com o
 * deslocamento que esta classe calcula.
 */
final class Relogio
{
    /**
     * Onde o usuário está, não onde o servidor está. É o default porque este
     * app é de uma pessoa só, no Brasil; quem hospedar em outro lugar muda
     * APP_TIMEZONE sem tocar em código.
     */
    public const PADRAO = 'America/Sao_Paulo';

    public static function aplicar(): void
    {
        date_default_timezone_set(self::escolhido());
    }

    /**
     * O identificador válido a usar: o do .env, ou o padrão se ele não servir.
     *
     * O parâmetro existe para o teste: Config lê o .env uma vez e guarda, então
     * sem ele não haveria como exercitar o caminho do valor inválido — que é
     * justamente o que não pode derrubar o app nem deixá-lo no fuso do php.ini.
     */
    public static function escolhido(?string $pedido = null): string
    {
        $pedido ??= (string) Config::get('APP_TIMEZONE', self::PADRAO);

        // Validar antes de aplicar: date_default_timezone_set() com um
        // identificador inválido só devolve false e emite aviso, e o app
        // seguiria com o fuso do php.ini — exatamente o que queremos evitar.
        if ($pedido !== '' && in_array($pedido, timezone_identifiers_list(), true)) {
            return $pedido;
        }

        if ($pedido !== '' && $pedido !== self::PADRAO) {
            error_log('APP_TIMEZONE inválido (' . $pedido . '); usando ' . self::PADRAO . '.');
        }

        return self::PADRAO;
    }

    /**
     * O deslocamento de agora, no formato que o MySQL aceita: "-03:00".
     *
     * Nome de fuso ("America/Sao_Paulo") exigiria as tabelas de fuso
     * carregadas no servidor, o que boa parte das instalações não tem — e o
     * SET falharia calado. O deslocamento numérico funciona em qualquer uma.
     * Ele é calculado a cada conexão, então acompanha horário de verão onde
     * existe, em vez de ficar cravado.
     */
    public static function deslocamentoSql(): string
    {
        return (new DateTimeImmutable('now'))->format('P');
    }
}
