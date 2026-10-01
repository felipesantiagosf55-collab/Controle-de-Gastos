<?php
$title = 'Renda';
require __DIR__ . '/partials/header.php';

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$csrf = $csrf ?? '';
$income = (float) ($income ?? 0);
?>
<main class="container">
    <h1>Nova renda vigente</h1>
    <p>Renda atual: <strong>R$ <?= number_format($income, 2, ',', '.') ?></strong></p>

    <form method="post">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <label>Valor
            <input name="valor" inputmode="decimal" required placeholder="0,00">
        </label>
        <button type="submit">Adicionar renda</button>
    </form>
</main>
<?php require __DIR__ . '/partials/footer.php'; ?>