<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Todo formulário que recusa o que foi enviado devolve o que foi digitado.
 *
 * Isto não é testável pelo comportamento sem subir cada tela, mas o
 * acoplamento é real: quem acrescentar um formulário novo amanhã copia um
 * controller existente, e sem este teste descobre a falha pelo usuário.
 */
final class DigitadoEmTodoFormularioTest extends TestCase
{
    /**
     * As exceções, cada uma com motivo. Esta lista é curta de propósito:
     * crescer nela é o sinal de que alguém está escapando da regra.
     */
    private const DISPENSADOS = [
        // Só campos de senha. Digitado recusaria todos, e devolver a senha
        // atual preenchida é exatamente o que não se quer.
        'ProfileController' => 'formulários de senha e de upload de foto',
        // O que foi "digitado" é um arquivo. Nenhum navegador aceita
        // repreencher um <input type="file"> por HTML, por segurança.
        'ImportacaoController' => 'upload de arquivo, que o navegador nunca repreenche',
    ];

    /**
     * Só os controllers que recusam envio. Quem não chama Flash::erros() não
     * tem formulário a devolver, e um caso sem asserção de verdade seria
     * barulho — phpunit.xml roda com failOnRisky.
     *
     * @return array<string, array{string}>
     */
    public static function controllers(): array
    {
        $casos = [];

        foreach (glob(__DIR__ . '/../../app/Controllers/*.php') ?: [] as $caminho) {
            $fonte = file_get_contents($caminho);

            if (is_string($fonte) && str_contains($fonte, 'Flash::erros(')) {
                $casos[basename($caminho)] = [$caminho];
            }
        }

        return $casos;
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('controllers')]
    public function testQuemRecusaDevolveODigitado(string $caminho): void
    {
        $fonte = file_get_contents($caminho);
        self::assertIsString($fonte);

        $nome = basename($caminho, '.php');
        if (isset(self::DISPENSADOS[$nome])) {
            self::assertStringNotContainsString(
                'Digitado::guardar(',
                $fonte,
                $nome . ' está dispensado (' . self::DISPENSADOS[$nome] . '); '
                . 'se passou a guardar digitado, tire-o da lista de dispensados'
            );

            return;
        }

        self::assertStringContainsString(
            'Digitado::guardar(',
            $fonte,
            $nome . ' recusa envio com Flash::erros mas não devolve o que foi digitado. '
            . 'Chame Digitado::guardar() com os campos do formulário, ou, se houver '
            . 'motivo para não devolver, acrescente-o a DISPENSADOS com o porquê.'
        );
    }

    /**
     * Guardar no controller não adianta se a view não ler de volta.
     *
     * O que se exige é o resultado — o campo sai com value preenchido —, não
     * o caminho. A maioria das views chama Digitado::de() ali mesmo; o
     * registro recebe os valores prontos do controller, que é até melhor
     * (a view não alcança um global). Os dois valem, então cada view declara
     * por qual marca é conferida.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('viewsComFormulario')]
    public function testAViewLeODigitadoDeVolta(string $view, string $marca): void
    {
        $caminho = __DIR__ . '/../../app/Views/' . $view . '.php';
        $fonte = file_get_contents($caminho);
        self::assertIsString($fonte);

        self::assertStringContainsString(
            $marca,
            $fonte,
            $view . '.php tem formulário cujo controller guarda o digitado, mas a '
            . 'view não devolve nada ao campo — ele volta vazio do mesmo jeito.'
        );
    }

    /** @return array<string, array{string, string}> */
    public static function viewsComFormulario(): array
    {
        return [
            'dashboard' => ['dashboard', 'Digitado::de('],
            'categorias' => ['categorias', 'Digitado::de('],
            'cartoes' => ['cartoes', 'Digitado::de('],
            'despesas fixas' => ['despesas-fixas', 'Digitado::de('],
            'renda' => ['renda', 'Digitado::de('],
            // Recebe nome e e-mail prontos do RegisterController, em $old.
            'registro' => ['register', '$old[\'email\']'],
        ];
    }
}
