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
 */

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$moeda = static fn (float $v): string => 'R$ ' . number_format($v, 2, ',', '.');
$csrf = $csrf ?? '';
$categorias = $categorias ?? [];
$linhas = $linhas ?? null;
$problemas = $problemas ?? [];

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
        Envie o CSV que o banco exporta e confira o que será lançado antes de salvar.
        Nada entra no sistema sem a sua conferência, e o arquivo não fica guardado —
        ele é lido e descartado.
    </p>

    <?php if ($categorias === []): ?>
        <p class="aviso">
            Você ainda não tem categorias de gasto variável.
            <a href="/categorias">Crie uma primeiro</a> — é nela que os lançamentos entram.
        </p>
    <?php else: ?>
        <form method="post" action="/importar" enctype="multipart/form-data" class="form-card">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <label>Arquivo CSV
                <input type="file" name="extrato" accept=".csv,text/csv,text/plain" required>
            </label>
            <button type="submit">Analisar arquivo</button>
        </form>
    <?php endif; ?>

    <p class="nota">
        Por enquanto só CSV. A fatura em PDF ainda não é lida — o formato não traz
        as colunas alinhadas, e importar valor no estabelecimento errado seria pior
        que não importar.
    </p>

<?php else: ?>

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
                <div class="tabela-wrapper">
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
                                <td><?= $e(implode('/', array_reverse(explode('-', $linha['data'])))) ?></td>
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
