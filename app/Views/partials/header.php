<?php $escapar = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); ?>
<!doctype html>
<html lang="pt-BR">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title><?= $escapar($title ?? 'Meus Gastos') ?></title>
        <link rel="stylesheet" href="/css/style.css">
    </head>
    <body>
<?php if (!empty($_SESSION['user_id'])): ?>
        <div class="app-shell">
            <?php require __DIR__ . '/sidebar.php'; ?>
            <div class="app-content">
<?php endif; ?>