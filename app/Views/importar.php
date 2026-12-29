<?php
$title = 'Importar extrato';
require __DIR__ . '/partials/header.php';

use App\Services\ImportacaoService;

/**
 * @var string $csrf
 * @var array<int, array<string, mixed>> $cartoes
 * @var array<int, array<string, mixed>> $categorias
 * @var list<array{data: string, descricao: string, valor: float, credito: bool, situacao: string}>|null $linhas
 * @var list<string> $problemas
 * @var string $mesEscolhido
 * @var list<string> $mesesPossiveis
 * @var int|null $cartaoEscolhido
 * @var string|null $cartaoNome
 */

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$moeda = static fn (float $v): string => 'R$ ' . number_format($v, 2, ',', '.');
$csrf = $csrf ?? '';
$categorias = $categorias ?? [];
$linhas = $linhas ?? null;
$problemas = $problemas ?? [];
$mesEscolhido = $mesEscolhido ?? date('Y-m');
$mesesPossiveis = $mesesPossiveis ?? [$mesEscolhido];
$cartoes = $cartoes ?? [];
$cartaoEscolhido = $cartaoEscolhido ?? null;
$cartaoNome = $cartaoNome ?? null;

// Rótulo curto para a etiqueta, e singular/plural para a frase do resumo.
$situacoes = [
    ImportacaoService::NOVA => 'Novo',
    ImportacaoService::DUPLICADA => 'Já lançado',
    ImportacaoService::MES_FECHADO => 'Mês fechado',
    ImportacaoService::CREDITO => 'Pagamento',
];
$porExtenso = [
    ImportacaoService::NOVA => ['novo', 'novos'],
    ImportacaoService::DUPLICADA => ['já lançado', 'já lançados'],
    ImportacaoService::MES_FECHADO => ['de mês fechado', 'de meses fechados'],
    ImportacaoService::CREDITO => ['pagamento', 'pagamentos'],
];

$contagem = [];
foreach ($linhas ?? [] as $linha) {
    $contagem[$linha['situacao']] = ($contagem[$linha['situacao']] ?? 0) + 1;
}
$novas = $contagem[ImportacaoService::NOVA] ?? 0;
?>
<main class="container">
    <h1>Importar extrato</h1>

<?php if ($linhas === null): ?>

    <p class="nota">
        Envie o CSV que o banco exporta ou a fatura do cartão em PDF, e confira o
        que será lançado antes de salvar. Nada entra no sistema sem a sua
        conferência, e o arquivo não fica guardado — ele é lido e descartado.
    </p>

    <?php if ($categorias === []): ?>
        <p class="aviso">
            Você ainda não tem categorias de gasto variável.
            <a href="/categorias">Crie uma primeiro</a> — é nela que os lançamentos entram.
        </p>
    <?php else: ?>
        <form method="post" action="/importar" enctype="multipart/form-data" class="form-card">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <label>Extrato em CSV ou fatura em PDF
                <input type="file" name="extrato" accept=".csv,.pdf,text/csv,text/plain,application/pdf" required>
            </label>
            <?php if ($cartoes !== []): ?>
                <label>De qual cartão
                    <select name="cartao_id">
                        <option value="">Não é de cartão</option>
                        <?php foreach ($cartoes as $cartao): ?>
                            <option value="<?= $e($cartao['id']) ?>"><?= $e($cartao['nome']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <small class="dica">
                    Dizendo o cartão, o mês da fatura já vem certo pela regra dele —
                    sem isso, o mês é adivinhado pelas datas do arquivo.
                </small>
            <?php endif; ?>
            <button type="submit">Analisar arquivo</button>
        </form>
    <?php endif; ?>

    <p class="nota">
        No PDF a leitura só passa se a soma dos lançamentos bater com o total que a
        própria fatura imprime. Não batendo, nada é importado: uma linha lida errado
        vira um número plausível, e é melhor falhar alto do que lançar errado em
        silêncio. O leitor foi escrito para a fatura do Mercado Pago; outro banco
        provavelmente usa outro layout — nesse caso, use o CSV.
    </p>

<?php else: ?>

    <?php if ($conferencia !== null): ?>
        <p class="aviso aviso-ok"><?= $e($conferencia) ?></p>
    <?php endif; ?>

    <?php if ($vindoDePdf): ?>
        <p class="nota">
            Tudo entra na data de vencimento da fatura, porque é quando o dinheiro
            sai. As parcelas são de compras antigas; lançar cada uma no mês da compra
            espalharia esta fatura por vários meses já fechados.
        </p>
    <?php endif; ?>

    <p class="nota">
        <strong><?= count($linhas) ?> <?= count($linhas) === 1 ? 'linha lida' : 'linhas lidas' ?></strong><?php
        $partes = [];
        foreach ($porExtenso as $chave => [$um, $varios]) {
            $quantos = $contagem[$chave] ?? 0;
            if ($quantos > 0) {
                $partes[] = $quantos . ' ' . ($quantos === 1 ? $um : $varios);
            }
        }
        echo $partes === [] ? '' : ' — ' . $e(implode(', ', $partes)); ?>.
        Confira antes de salvar: nada foi gravado ainda.
    </p>

    <?php if ($problemas !== []): ?>
        <div class="aviso">
            <?php foreach ($problemas as $problema): ?>
                <p><?= $e($problema) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" action="/importar/confirmar">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">

        <?php if ($cartaoEscolhido !== null): ?>
            <input type="hidden" name="cartao_id" value="<?= $e($cartaoEscolhido) ?>">
        <?php endif; ?>

        <div class="form-card">
            <label>Lançar tudo no mês de
                <select name="mes_competencia">
                    <?php foreach ($mesesPossiveis as $opcao): ?>
                        <option value="<?= $e($opcao) ?>"<?= $opcao === $mesEscolhido ? ' selected' : '' ?>>
                            <?= $e(\App\Core\Mes::porExtenso($opcao)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <small class="dica">
                A fatura inteira conta neste mês, mesmo quando as compras são de
                meses diferentes — é o salário que paga ela. O dia de cada compra
                continua guardado e aparece na lista de gastos.
                <?php if ($cartaoNome !== null): ?>
                    <br>Mês calculado pela regra do <strong><?= $e($cartaoNome) ?></strong>.
                <?php endif; ?>
            </small>
        </div>

        <?php if ($novas > 0 && count($categorias) > 1): ?>
            <div class="form-card">
                <label>Categoria para todos
                    <select id="categoria-para-todos">
                        <?php foreach ($categorias as $categoria): ?>
                            <option value="<?= $e($categoria['id']) ?>"><?= $e($categoria['nome']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <small class="dica">Dá para mudar linha a linha depois.</small>
            </div>
        <?php endif; ?>

        <section class="tabelas-lista">
            <article class="tabela-card">
                <header class="tabela-cabecalho">
                    <h2>O que será lançado</h2>
                    <span class="tabela-total"><?= $novas ?> de <?= count($linhas) ?></span>
                </header>
                <div class="tabela-wrapper tabela-revisao">
                    <table>
                        <thead>
                            <tr>
                                <th scope="col">Importar</th>
                                <th scope="col" class="principal">Descrição</th>
                                <th scope="col">Data</th>
                                <th scope="col">Valor</th>
                                <th scope="col">Categoria</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($linhas as $indice => $linha): ?>
                            <?php $nova = $linha['situacao'] === ImportacaoService::NOVA; ?>
                            <tr class="<?= $nova ? '' : 'arquivada' ?>">
                                <td>
                                    <?php if ($nova): ?>
                                        <input type="checkbox" name="importar[]" value="<?= $indice ?>" checked
                                               aria-label="Importar <?= $e($linha['descricao']) ?>">
                                    <?php else: ?>
                                        <span class="etiqueta" title="<?= $e(ImportacaoService::motivo($linha['situacao'])) ?>">
                                            <?= $e($situacoes[$linha['situacao']] ?? '—') ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="principal"><?= $e($linha['descricao']) ?></td>
                                <td class="data"><?= $e(implode('/', array_reverse(explode('-', $linha['data'])))) ?></td>
                                <td class="valor"><?= $e($moeda($linha['valor'])) ?></td>
                                <td>
                                    <?php if ($nova): ?>
                                        <select name="categoria[<?= $indice ?>]" class="categoria-da-linha" required>
                                            <?php foreach ($categorias as $categoria): ?>
                                                <option value="<?= $e($categoria['id']) ?>"><?= $e($categoria['nome']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    <?php else: ?>
                                        <span class="dica"><?= $e(ImportacaoService::motivo($linha['situacao'])) ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </article>
        </section>

        <div class="acoes-do-rodape">
            <?php if ($novas > 0): ?>
                <button type="submit">Importar <?= $novas ?> <?= $novas === 1 ? 'lançamento' : 'lançamentos' ?></button>
            <?php else: ?>
                <p class="nota">Nada novo para importar neste arquivo.</p>
            <?php endif; ?>
            <a href="/importar" class="dica">Enviar outro arquivo</a>
        </div>
    </form>

    <script>
        (function () {
            var todos = document.getElementById('categoria-para-todos');
            if (!todos) { return; }
            todos.addEventListener('change', function () {
                document.querySelectorAll('.categoria-da-linha').forEach(function (select) {
                    select.value = todos.value;
                });
            });
        })();
    </script>

<?php endif; ?>
</main>
<?php require __DIR__ . '/partials/footer.php'; ?>
