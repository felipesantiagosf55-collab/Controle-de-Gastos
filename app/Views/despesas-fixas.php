<?php
$title = 'Despesas fixas';
require __DIR__ . '/partials/header.php';

/**
 * @var string $csrf
 * @var array<int, array<string, mixed>> $categories
 * @var array<int, array<string, mixed>> $items
 */

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$moeda = static fn (float|int $v): string => 'R$ ' . number_format((float) $v, 2, ',', '.');

$csrf = $csrf ?? '';
$categories = $categories ?? [];
$items = $items ?? [];

$ativas = array_filter($items, static fn (array $i): bool => (bool) $i['ativo']);
$totalMensal = array_sum(array_map(static fn (array $i): float => (float) $i['valor'], $ativas));
?>
<main class="container">
    <h1>Despesas fixas</h1>
    <p class="nota">
        Toda despesa ativa vira um lançamento automático nos meses ainda abertos.
        Meses já fechados no histórico não mudam.
    </p>

<?php
// Depois de um erro o formulário volta com o que foi digitado: a mensagem
// aponta o campo errado, e os certos continuam preenchidos.
$velho = static fn (string $campo, string $padrao = ''): string
    => \App\Core\Digitado::de($campo, $padrao);
?>
    <form method="post" action="/despesas-fixas" class="form-card">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <label>Descrição
            <input name="descricao" required placeholder="Ex.: Aluguel"
                   value="<?= $e($velho('descricao')) ?>">
        </label>
        <label>Categoria
            <select name="categoria_id" required>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= $e($cat['id']) ?>"
                            <?= $velho('categoria_id') === (string) $cat['id'] ? 'selected' : '' ?>><?= $e($cat['nome']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Valor
            <input name="valor" inputmode="decimal" required placeholder="0,00"
                   value="<?= $e($velho('valor')) ?>">
        </label>
        <label class="estreito">Vence dia
            <input type="number" name="dia_vencimento" min="1" max="31" required
                   value="<?= $e($velho('dia_vencimento', '1')) ?>">
        </label>
        <label class="caixa">
            <input type="checkbox" name="ativo" value="1" checked>
            Lançar todo mês
        </label>
        <button type="submit">Adicionar despesa fixa</button>
    </form>

    <article class="tabela-card">
        <header class="tabela-cabecalho">
            <h2>Suas despesas fixas</h2>
            <?php if ($ativas !== []): ?>
                <span class="tabela-total">
                    <?= count($ativas) ?> ativa<?= count($ativas) === 1 ? '' : 's' ?>,
                    <?= $e($moeda($totalMensal)) ?> por mês
                </span>
            <?php endif; ?>
        </header>

        <div class="tabela-wrapper">
            <table>
                <thead>
                    <tr>
                        <th scope="col" class="principal">Descrição</th>
                        <th scope="col">Categoria</th>
                        <th scope="col" class="dia">Vence dia</th>
                        <th scope="col" class="valor">Valor</th>
                        <th scope="col" class="acoes">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($items === []): ?>
                        <tr>
                            <td class="vazio" colspan="5">
                                Nenhuma despesa fixa ainda. Cadastre o aluguel, as contas de casa
                                e as assinaturas acima para não precisar lançá-las todo mês.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($items as $item): ?>
                            <tr<?= $item['ativo'] ? '' : ' class="arquivada"' ?>>
                                <td>
                                    <?= $e($item['descricao']) ?>
                                    <?= $item['ativo'] ? '' : ' <small>(pausada)</small>' ?>
                                </td>
                                <td><?= $e($item['categoria'] ?? '—') ?></td>
                                <td class="dia"><?= $e($item['dia_vencimento']) ?></td>
                                <td class="valor"><?= $e($moeda($item['valor'])) ?></td>
                                <td class="acoes">
                                    <details>
                                        <summary>Editar</summary>
                                        <form method="post" action="/despesas-fixas/<?= $e($item['id']) ?>/editar" class="form-linha">
                                            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                                            <input type="hidden" name="id" value="<?= $e($item['id']) ?>">
                                            <label>Descrição
                                                <input name="descricao" value="<?= $e($item['descricao']) ?>" required>
                                            </label>
                                            <label>Categoria
                                                <select name="categoria_id">
                                                    <?php foreach ($categories as $cat): ?>
                                                        <option value="<?= $e($cat['id']) ?>" <?= $cat['id'] == $item['categoria_id'] ? 'selected' : '' ?>>
                                                            <?= $e($cat['nome']) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </label>
                                            <label>Valor
                                                <input name="valor" inputmode="decimal" required
                                                       value="<?= $e(number_format((float) $item['valor'], 2, ',', '')) ?>">
                                            </label>
                                            <label>Vence dia
                                                <input type="number" name="dia_vencimento" min="1" max="31" required
                                                       value="<?= $e($item['dia_vencimento']) ?>">
                                            </label>
                                            <label class="caixa">
                                                <input type="checkbox" name="ativo" value="1" <?= $item['ativo'] ? 'checked' : '' ?>>
                                                Lançar automaticamente todo mês
                                            </label>
                                            <button type="submit">Salvar</button>
                                        </form>
                                    </details>
                                    <?php // "continuam" é verdade conferida, não suposição: excluir é um
                                          // DELETE só em despesas_fixas, e lancamentos.despesa_fixa_id é
                                          // ON DELETE SET NULL — o lançamento fica, só perde o vínculo. ?>
                                    <form method="post" action="/despesas-fixas/<?= $e($item['id']) ?>/excluir"
                                          data-confirmar="Excluir a despesa fixa &quot;<?= $e($item['descricao']) ?>&quot;, de <?= $e($moeda($item['valor'])) ?>? Os lançamentos que ela já gerou continuam.">
                                        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                                        <input type="hidden" name="id" value="<?= $e($item['id']) ?>">
                                        <button type="submit" class="perigo">Excluir</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </article>
</main>
<?php require __DIR__ . '/partials/footer.php'; ?>
