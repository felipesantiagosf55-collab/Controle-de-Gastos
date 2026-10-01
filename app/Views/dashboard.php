<?php
$title = 'Dashboard';
require __DIR__ . '/partials/header.php';

/**
 * Variáveis esperadas pelo controller:
 *
 * @var string $userName
 * @var string $csrf
 * @var float|int $rendaAtual
 * @var array<int, array{id: int|string, nome: string}> $categoriasVariaveis
 * @var array<int, array{
 *     descricao: string,
 *     data: string|\DateTimeInterface,
 *     categoria: string,
 *     valor: float|int
 * }> $gastos
 */

$userName = $userName ?? '';
$csrf = $csrf ?? '';
$rendaAtual = (float) ($rendaAtual ?? 0);
$categoriasVariaveis = $categoriasVariaveis ?? [];
$gastos = $gastos ?? [];
$mesAtual = new DateTimeImmutable('now');

$formatarMoeda = static function (float|int $valor): string {
    return 'R$ ' . number_format((float) $valor, 2, ',', '.');
};

$escapar = static function (mixed $valor): string {
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
};

$formatarData = static function (mixed $data): string {
    if ($data instanceof DateTimeInterface) {
        return $data->format('d/m/Y');
    }

    return (string) $data;
};

$nomesDosMeses = [
    1 => 'janeiro',
    2 => 'fevereiro',
    3 => 'março',
    4 => 'abril',
    5 => 'maio',
    6 => 'junho',
    7 => 'julho',
    8 => 'agosto',
    9 => 'setembro',
    10 => 'outubro',
    11 => 'novembro',
    12 => 'dezembro',
];

// Texto singular usado na mensagem de lista vazia ("Nenhum gasto fixo neste mês.")
$semGasto = [
    'Fixos' => 'fixo',
    'Variáveis' => 'variável',
];

$gastosPorCategoria = [
    'Fixos' => [],
    'Variáveis' => [],
];

foreach ($gastos as $gasto) {
    $categoria = mb_strtolower(trim((string) ($gasto['categoria'] ?? '')));
    $categoria = $categoria === 'fixos' ? 'Fixos' : 'Variáveis';
    $gastosPorCategoria[$categoria][] = $gasto;
}

$totalGastos = array_sum(
    array_map(
        static fn (array $gasto): float => (float) ($gasto['valor'] ?? 0),
        $gastos
    )
);
$saldoMes = $rendaAtual - $totalGastos;
?>
    <main class="container">
        <header class="cabecalho">
            <h1>Dashboard financeiro</h1>
            <p class="subtitulo">
                Gastos de <?= $escapar($nomesDosMeses[(int) $mesAtual->format('n')]) ?>
                de <?= $escapar($mesAtual->format('Y')) ?>
            </p>
        </header>

        <section class="saldo-card" aria-label="Saldo atual">
            <p>Saldo do mês</p>
            <strong><?= $escapar($formatarMoeda($saldoMes)) ?></strong>
            <small>Renda atual: <?= $escapar($formatarMoeda($rendaAtual)) ?></small>
        </section>

        <form method="post" action="/gastos" class="form-card">
            <input type="hidden" name="_csrf" value="<?= $escapar($csrf) ?>">
            <label>Descrição
                <input name="descricao" required maxlength="255" placeholder="Ex.: Mercado">
            </label>
            <label>Categoria
                <select name="categoria_id" required>
                    <?php foreach ($categoriasVariaveis as $categoria): ?>
                        <option value="<?= $escapar($categoria['id']) ?>"><?= $escapar($categoria['nome']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Valor
                <input name="valor" inputmode="decimal" required placeholder="0,00">
            </label>
            <label>Data
                <input type="date" name="data" value="<?= $escapar(date('Y-m-d')) ?>" required>
            </label>
            <button type="submit">Adicionar gasto variável</button>
        </form>

        <section class="tabelas" aria-label="Gastos do mês atual">
            <?php foreach ($gastosPorCategoria as $categoria => $itens): ?>
                <?php
                $totalCategoria = array_sum(
                    array_map(
                        static fn (array $gasto): float => (float) ($gasto['valor'] ?? 0),
                        $itens
                    )
                );
                ?>
                <article class="tabela-card">
                    <header class="tabela-cabecalho">
                        <h2><?= $escapar($categoria) ?></h2>
                        <span class="tabela-total">
                            Total: <?= $escapar($formatarMoeda($totalCategoria)) ?>
                        </span>
                    </header>

                    <div class="tabela-wrapper">
                        <table>
                            <thead>
                                <tr>
                                    <th scope="col">Descrição</th>
                                    <th scope="col">Data</th>
                                    <th scope="col">Valor</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($itens === []): ?>
                                    <tr>
                                        <td class="vazio" colspan="3">
                                            Nenhum gasto <?= $escapar($semGasto[$categoria]) ?> neste mês.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($itens as $gasto): ?>
                                        <tr>
                                            <td><?= $escapar($gasto['descricao'] ?? '') ?></td>
                                            <td><?= $escapar($formatarData($gasto['data'] ?? '')) ?></td>
                                            <td class="valor">
                                                <?= $escapar($formatarMoeda($gasto['valor'] ?? 0)) ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </article>
            <?php endforeach; ?>
        </section>
    </main>
<?php require __DIR__ . '/partials/footer.php'; ?>