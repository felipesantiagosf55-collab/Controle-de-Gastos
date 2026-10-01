<?php
$title = 'Entrar';
require __DIR__ . '/partials/header.php';

$escapar = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$csrf = $csrf ?? '';
?>
<main class="container login">
    <h1>Meus Gastos</h1>
    <h2>Entrar</h2>

    <?php if (!empty($error)): ?>
        <p class="erro" role="alert"><?= $escapar($error) ?></p>
    <?php endif; ?>

    <form method="post" action="/login">
        <input type="hidden" name="_csrf" value="<?= $escapar($csrf) ?>">
        <label>E-mail
            <input type="text" name="login" required autocomplete="username" autofocus>
        </label>
        <label>Senha
            <input type="password" name="password" required autocomplete="current-password">
        </label>
        <button type="submit">Entrar</button>
    </form>

    <p><a href="/registrar">Criar conta</a></p>
</main>
<?php require __DIR__ . '/partials/footer.php'; ?>