<?php
$title = 'Despesas fixas';
require __DIR__ . '/partials/header.php';

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$csrf = $csrf ?? '';
$categories = $categories ?? [];
$items = $items ?? [];
?>
<main class="container">
    <h1>Despesas fixas</h1>

    <form method="post" action="/despesas-fixas">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <label>Descrição
            <input name="descricao" required placeholder="Ex.: Aluguel">
        </label>
        <label>Categoria
            <select name="categoria_id" required>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= $e($cat['id']) ?>"><?= $e($cat['nome']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Valor
            <input name="valor" inputmode="decimal" required placeholder="0,00">
        </label>
        <label>Dia de vencimento
            <input type="number" name="dia_vencimento" min="1" max="31" value="1" required>
        </label>
        <label>
            <input type="checkbox" name="ativo" value="1" checked> Ativa
        </label>
        <button type="submit">Adicionar despesa fixa</button>
    </form>

    <?php if ($items === []): ?>
        <p>Nenhuma despesa fixa cadastrada ainda.</p>
    <?php endif; ?>

    <?php foreach ($items as $item): ?>
        <article>
            <form method="post" action="/despesas-fixas/<?= $e($item['id']) ?>/editar">
                <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                <input type="hidden" name="id" value="<?= $e($item['id']) ?>">
                <input name="descricao" value="<?= $e($item['descricao']) ?>" aria-label="Descrição" required>
                <select name="categoria_id" aria-label="Categoria">
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= $e($cat['id']) ?>" <?= $cat['id'] == $item['categoria_id'] ? 'selected' : '' ?>><?= $e($cat['nome']) ?></option>
                    <?php endforeach; ?>
                </select>
                <input name="valor" value="<?= $e($item['valor']) ?>" inputmode="decimal" aria-label="Valor" required>
                <input type="number" name="dia_vencimento" min="1" max="31" value="<?= $e($item['dia_vencimento']) ?>" aria-label="Dia de vencimento" required>
                <label>
                    <input type="checkbox" name="ativo" value="1" <?= $item['ativo'] ? 'checked' : '' ?>> Ativa
                </label>
                <button type="submit">Salvar</button>
            </form>

            <form method="post" action="/despesas-fixas/<?= $e($item['id']) ?>/excluir">
                <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                <input type="hidden" name="id" value="<?= $e($item['id']) ?>">
                <button type="submit" onclick="return confirm('Excluir esta despesa fixa?')">Excluir</button>
            </form>
        </article>
    <?php endforeach; ?>
</main>
<?php require __DIR__ . '/partials/footer.php'; ?>