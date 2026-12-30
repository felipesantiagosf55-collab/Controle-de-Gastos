<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\ExtratoCsv;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * CSV de banco não tem padrão. Cada caso aqui é um formato que aparece na
 * prática e que quebraria uma leitura ingênua com explode(',').
 */
final class ExtratoCsvTest extends TestCase
{
    /** O arquivo real do Nubank, byte por byte como ele sai. */
    public function testLeOArquivoDoNubank(): void
    {
        $resultado = ExtratoCsv::ler(
            "date,title,amount\n"
            . "2026-12-22,Posto Wenceslau,\"50,08\"\n"
            . "2026-12-16,Pagamento recebido,\"- 340,34\"\n"
            . "2026-12-16,Kelve Supermercado,\"86,88\"\n"
        );

        self::assertSame([], $resultado['problemas']);
        self::assertCount(3, $resultado['linhas']);
        self::assertSame(
            ['data' => '2026-12-22', 'descricao' => 'Posto Wenceslau', 'valor' => 50.08, 'credito' => false],
            $resultado['linhas'][0]
        );
    }

    /**
     * O pagamento da fatura vem negativo e não é gasto. Entrada::dinheiro()
     * devolve null para negativo, então ler o extrato com ela perderia a linha
     * calada — foi por isso que a leitura do valor mora aqui.
     */
    public function testValorNegativoViraCreditoEmVezDeSumir(): void
    {
        $resultado = ExtratoCsv::ler("date,title,amount\n2026-12-16,Pagamento recebido,\"- 340,34\"\n");

        self::assertCount(1, $resultado['linhas']);
        self::assertTrue($resultado['linhas'][0]['credito']);
        self::assertSame(340.34, $resultado['linhas'][0]['valor'], 'o valor fica positivo; quem diz o sinal é o campo');
    }

    public function testSeparadorPontoEVirgulaEVirgulaDecimal(): void
    {
        $resultado = ExtratoCsv::ler("data;descrição;valor\n22/12/2026;Padaria;\"1.008,23\"\n");

        self::assertSame([], $resultado['problemas']);
        self::assertSame('2026-12-22', $resultado['linhas'][0]['data']);
        self::assertSame(1008.23, $resultado['linhas'][0]['valor']);
    }

    public function testBomDoExcelNaoAtrapalhaOCabecalho(): void
    {
        $resultado = ExtratoCsv::ler("\xEF\xBB\xBFdate,title,amount\n2026-12-22,Posto,\"50,08\"\n");

        self::assertSame([], $resultado['problemas']);
        self::assertCount(1, $resultado['linhas']);
    }

    public function testArquivoEmLatin1EConvertido(): void
    {
        $latin1 = mb_convert_encoding("data,descrição,valor\n22/12/2026,Farmácia,\"10,00\"\n", 'ISO-8859-1', 'UTF-8');
        $resultado = ExtratoCsv::ler($latin1);

        self::assertSame('Farmácia', $resultado['linhas'][0]['descricao'] ?? null);
    }

    public function testLinhaEmBrancoNoFimNaoViraProblema(): void
    {
        $resultado = ExtratoCsv::ler("date,title,amount\n2026-12-22,Posto,\"50,08\"\n\n\n");

        self::assertCount(1, $resultado['linhas']);
        self::assertSame([], $resultado['problemas']);
    }

    public function testCabecalhoDesconhecidoEhRecusadoComExplicacao(): void
    {
        $resultado = ExtratoCsv::ler("coluna1,coluna2\nx,y\n");

        self::assertSame([], $resultado['linhas']);
        self::assertStringContainsString('coluna de data', $resultado['problemas'][0]);
        self::assertStringContainsString('coluna1', $resultado['problemas'][0], 'a mensagem mostra o que foi lido');
    }

    public function testArquivoVazio(): void
    {
        self::assertSame([], ExtratoCsv::ler("   ")['linhas']);
        self::assertNotSame([], ExtratoCsv::ler("   ")['problemas']);
    }

    /** Linha ruim não derruba o arquivo: ela é pulada e relatada. */
    public function testLinhaInvalidaEhPuladaComONumeroDaLinha(): void
    {
        $resultado = ExtratoCsv::ler(
            "date,title,amount\n"
            . "2026-12-22,Bom,\"10,00\"\n"
            . "data-ruim,Quebrado,\"10,00\"\n"
            . "2026-12-23,Bom tambem,\"20,00\"\n"
        );

        self::assertCount(2, $resultado['linhas']);
        self::assertStringContainsString('Linha 3', $resultado['problemas'][0]);
    }

    /**
     * createFromFormat aceita 31/02 e devolve 03/03 sem reclamar. Se isso
     * passar, um gasto vai parar no mês errado.
     */
    public function testDataQueNaoExisteEhRecusada(): void
    {
        $resultado = ExtratoCsv::ler("date,title,amount\n31/02/2026,Impossível,\"10,00\"\n");

        self::assertSame([], $resultado['linhas']);
        self::assertStringContainsString('data inválida', $resultado['problemas'][0]);
    }

    #[DataProvider('valores')]
    public function testFormatosDeValor(string $bruto, ?float $esperado, bool $credito = false): void
    {
        $resultado = ExtratoCsv::ler("date,title,amount\n2026-12-22,X,\"{$bruto}\"\n");

        if ($esperado === null) {
            self::assertSame([], $resultado['linhas'], "deveria recusar: {$bruto}");

            return;
        }

        self::assertSame($esperado, $resultado['linhas'][0]['valor'], "falhou em: {$bruto}");
        self::assertSame($credito, $resultado['linhas'][0]['credito']);
    }

    /** @return array<string, array{string, float|null, 2?: bool}> */
    public static function valores(): array
    {
        return [
            'vírgula decimal'     => ['50,08', 50.08],
            'ponto decimal'       => ['50.08', 50.08],
            'milhar e decimal'    => ['1.008,23', 1008.23],
            'com R$'              => ['R$ 1.008,23', 1008.23],
            'negativo com espaço' => ['- 340,34', 340.34, true],
            'negativo colado'     => ['-340,34', 340.34, true],
            'negativo no fim'     => ['340,34-', 340.34, true],
            'inteiro'             => ['42', 42.0],
            'zero é recusado'     => ['0,00', null],
            'vazio é recusado'    => ['', null],
            'texto é recusado'    => ['abc', null],
        ];
    }

    public function testDescricaoMuitoLongaEhCortadaNoLimiteDaColuna(): void
    {
        $longa = str_repeat('a', 400);
        $resultado = ExtratoCsv::ler("date,title,amount\n2026-12-22,{$longa},\"10,00\"\n");

        self::assertSame(255, mb_strlen($resultado['linhas'][0]['descricao']));
    }
}
