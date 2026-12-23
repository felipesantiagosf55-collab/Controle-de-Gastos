<?php
$title = 'Entrar';
require __DIR__ . '/partials/header.php';

$escapar = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$csrf = $csrf ?? '';
?>
<main class="entrada">
    <p class="marca">Meus Gastos</p>
    <p class="marca-nota">Para onde o seu dinheiro foi este mês.</p>

    <div class="login">
        <h1>Entrar</h1>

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
    </div>
</main>
<?php require __DIR__ . '/partials/footer.php'; ?>