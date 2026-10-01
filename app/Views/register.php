<?php
$title = 'Criar conta';
require __DIR__ . '/partials/header.php';

$escapar = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$csrf = $csrf ?? '';
$erros = $erros ?? [];
$old = $old ?? [];
?>
<main class="container login">
    <h1>Meus Gastos</h1>
    <h2>Criar conta</h2>

    <?php if (!empty($erros)): ?>
        <ul class="erro" role="alert">
            <?php foreach ($erros as $erro): ?>
                <li><?= $escapar($erro) ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <form method="post" action="/registrar">
        <input type="hidden" name="_csrf" value="<?= $escapar($csrf) ?>">
        <label>Nome
            <input type="text" name="nome" required autocomplete="name" autofocus value="<?= $escapar($old['nome'] ?? '') ?>">
        </label>
        <label>E-mail
            <input type="email" name="email" required autocomplete="email" value="<?= $escapar($old['email'] ?? '') ?>">
        </label>
        <label>Senha
            <input type="password" name="senha" required autocomplete="new-password" minlength="8">
        </label>
        <label>Confirmar senha
            <input type="password" name="confirmar_senha" required autocomplete="new-password" minlength="8">
        </label>
        <button type="submit">Criar conta</button>
    </form>

    <p><a href="/login">Já tenho conta, entrar</a></p>
</main>
<?php require __DIR__ . '/partials/footer.php'; ?>