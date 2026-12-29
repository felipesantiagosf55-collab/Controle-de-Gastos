<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuthMiddleware;
use App\Core\Csrf;
use App\Core\ExtratoCsv;
use App\Core\ExtratoPdf;
use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\PdoCartaoRepository;
use App\Repositories\PdoCategoryRepository;
use App\Services\ImportacaoService;

/**
 * Importar extrato em dois passos: analisar e confirmar.
 *
 * Entre um e outro as linhas ficam na sessão, não no formulário. Isso não é
 * só comodidade: o que o navegador devolve pode vir alterado, e aqui o que se
 * grava é exatamente o que foi lido do arquivo. Do formulário vêm apenas as
 * escolhas do usuário — quais linhas e em que categoria.
 *
 * O arquivo em si nunca é guardado. Ele é lido da pasta temporária, virado em
 * linhas e descartado: um extrato no disco é passivo sem contrapartida.
 */
final class ImportacaoController
{
    private const TAMANHO_MAXIMO = 5242880; // 5 MB: CSV é minúsculo, PDF de fatura tem ~100 KB
    private const CHAVE_NA_SESSAO = 'importacao_linhas';

    public function __construct(
        private readonly ImportacaoService $importacao,
        private readonly PdoCategoryRepository $categorias,
        private readonly PdoCartaoRepository $cartoes
    ) {}

    public function index(): void
    {
        AuthMiddleware::require();

        Response::view('importar', [
            'csrf' => Csrf::token(),
            'cartoes' => $this->cartoes->doUsuario((int) $_SESSION['user_id'], false),
            'categorias' => $this->categorias->doUsuario((int) $_SESSION['user_id'], 'variavel'),
            'linhas' => null,
            'problemas' => [],
            'conferencia' => null,
            'vindoDePdf' => false,
        ]);
    }

    public function analisar(Request $request): void
    {
        $userId = $this->iniciarEscrita($request);

        $arquivo = $_FILES['extrato'] ?? null;

        if (!is_array($arquivo) || ($arquivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $this->falhar('Escolha um arquivo para enviar: o CSV do banco ou a fatura em PDF.');
        }
        if (($arquivo['size'] ?? 0) <= 0 || $arquivo['size'] > self::TAMANHO_MAXIMO) {
            $this->falhar('O arquivo está vazio ou passa de 5 MB.');
        }
        if (!is_uploaded_file($arquivo['tmp_name'])) {
            $this->falhar('Envio inválido. Tente novamente.');
        }

        $conteudo = file_get_contents($arquivo['tmp_name']);

        if ($conteudo === false) {
            $this->falhar('Não consegui ler o arquivo enviado.');
        }

        // O tipo vem do conteúdo, não da extensão: um .csv pode ser PDF e
        // vice-versa, e quem decide o que fazer com os bytes é o que eles são.
        $ehPdf = str_starts_with($conteudo, '%PDF-');
        $conferencia = null;

        if ($ehPdf) {
            $lido = ExtratoPdf::ler($conteudo);

            if ($lido['linhas'] !== [] && $lido['total'] !== null) {
                $conferencia = sprintf(
                    'Conferido: somei R$ %s e a fatura diz R$ %s.',
                    number_format($lido['somado'], 2, ',', '.'),
                    number_format($lido['total'], 2, ',', '.')
                );
            }
        } else {
            // Byte nulo em arquivo que não é PDF: binário disfarçado de texto.
            if (str_contains($conteudo, "\0")) {
                $this->falhar('Isso não parece um CSV nem um PDF de fatura. Envie o extrato em um desses dois formatos.');
            }

            $lido = ExtratoCsv::ler($conteudo);
        }

        if ($lido['linhas'] === []) {
            Flash::erros($lido['problemas'] !== [] ? $lido['problemas'] : ['Não encontrei nenhum lançamento no arquivo.']);
            Response::redirect('/importar');
        }

        $_SESSION[self::CHAVE_NA_SESSAO] = $lido['linhas'];

        $mes = ImportacaoService::mesSugerido($lido['linhas']);

        Response::view('importar', [
            'csrf' => Csrf::token(),
            'cartoes' => $this->cartoes->doUsuario($userId, false),
            'categorias' => $this->categorias->doUsuario($userId, 'variavel'),
            'mesEscolhido' => $mes,
            'mesesPossiveis' => self::mesesPossiveis($lido['linhas']),
            'linhas' => $this->importacao->analisar($userId, $lido['linhas'], $mes),
            'problemas' => $lido['problemas'],
            'conferencia' => $conferencia,
            'vindoDePdf' => $ehPdf,
        ]);
    }

    public function confirmar(Request $request): void
    {
        $userId = $this->iniciarEscrita($request);

        /** @var list<array{data: string, descricao: string, valor: float, credito: bool}> $linhas */
        $linhas = $_SESSION[self::CHAVE_NA_SESSAO] ?? [];

        if ($linhas === []) {
            $this->falhar('A análise expirou. Envie o arquivo de novo.');
        }

        $escolhidas = $request->input('importar');
        $categorias = $request->input('categoria');

        if (!is_array($escolhidas) || $escolhidas === []) {
            $this->falhar('Marque pelo menos um lançamento para importar.');
        }

        $categoriaPorLinha = [];
        foreach ($escolhidas as $indice) {
            $i = (int) $indice;
            $categoria = is_array($categorias) ? (int) ($categorias[$i] ?? 0) : 0;

            if ($categoria > 0) {
                $categoriaPorLinha[$i] = $categoria;
            }
        }

        if ($categoriaPorLinha === []) {
            $this->falhar('Escolha uma categoria para os lançamentos marcados.');
        }

        $mes = self::mesValido($request->input('mes_competencia'))
            ?? ImportacaoService::mesSugerido($linhas);

        try {
            $resultado = $this->importacao->confirmar($userId, $linhas, $categoriaPorLinha, $mes);
        } catch (\RuntimeException $erro) {
            // Transação revertida: nada entrou. Dizer isso evita o usuário
            // reimportar achando que entrou pela metade.
            $this->falhar($erro->getMessage() . ' Nenhum lançamento foi importado.');
        }

        unset($_SESSION[self::CHAVE_NA_SESSAO]);

        if ($resultado['gravados'] > 0) {
            Flash::sucesso($resultado['gravados'] === 1
                ? '1 lançamento importado.'
                : $resultado['gravados'] . ' lançamentos importados.');
        }

        if ($resultado['recusados'] !== []) {
            Flash::erros(array_map(
                static fn (string $motivo): string => 'Não importado: ' . $motivo,
                $resultado['recusados']
            ));
        }

        Response::redirect('/dashboard');
    }

    private function falhar(string $mensagem): never
    {
        Flash::erro($mensagem);
        Response::redirect('/importar');
    }

    private function iniciarEscrita(Request $request): int
    {
        AuthMiddleware::require();

        if (!Csrf::valido($request)) {
            Flash::erro('A página ficou aberta tempo demais e o formulário expirou. Tente de novo.');
            Response::redirect('/importar');
        }

        return (int) $_SESSION['user_id'];
    }

    /**
     * Meses que a pessoa pode escolher para o arquivo.
     *
     * A faixa sai do próprio arquivo — um mês antes da primeira compra até um
     * depois da última — e vai pelo menos até o mês corrente. É o bastante
     * para qualquer fatura: a que fecha em 05/01 precisa de dezembro, que é o
     * mês da maioria das compras, e de janeiro, que é quando ela fechou.
     *
     * Lista fechada, e não um campo livre: o mês vai direto para uma consulta
     * de competência, então é melhor ele só poder ser um dos que oferecemos.
     *
     * @param list<array{data: string, descricao: string, valor: float, credito: bool}> $linhas
     * @return list<string> meses 'AAAA-MM', do mais recente para o mais antigo
     */
    public static function mesesPossiveis(array $linhas): array
    {
        $datas = array_column($linhas, 'data');
        $hoje = date('Y-m');

        $primeiro = $datas === [] ? $hoje : substr((string) min($datas), 0, 7);
        $ultimo = $datas === [] ? $hoje : substr((string) max($datas), 0, 7);

        $inicio = new \DateTimeImmutable($primeiro . '-01');
        $inicio = $inicio->modify('-1 month');

        $fim = new \DateTimeImmutable(max($ultimo, $hoje) . '-01');
        $fim = $fim->modify('+1 month');

        $meses = [];
        // Trava de sanidade: arquivo com data maluca não vira lista infinita.
        for ($i = 0; $i < 36 && $inicio <= $fim; $i++) {
            $meses[] = $inicio->format('Y-m');
            $inicio = $inicio->modify('+1 month');
        }

        return array_reverse($meses);
    }

    /** 'AAAA-MM' ou nada. Qualquer outra coisa vira null e cai no sugerido. */
    private static function mesValido(mixed $valor): ?string
    {
        if (!is_string($valor) || preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $valor) !== 1) {
            return null;
        }

        return $valor;
    }
}
