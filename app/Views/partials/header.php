<?php $escapar = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); ?>
<!doctype html>
<html lang="pt-BR">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title><?= $escapar($title ?? 'Meus Gastos') ?></title>
        <link rel="stylesheet" href="/css/style.css">
        <script>
            /* Antes da pintura, senão a página pisca no tema errado ao abrir.
               Só lê o que foi escolhido: sem nada guardado, manda o sistema. */
            (function () {
                try {
                    var tema = localStorage.getItem('tema');
                    if (tema === 'dark' || tema === 'light') {
                        document.documentElement.setAttribute('data-theme', tema);
                    }
                    /* Mesma razão: o menu expandido não pode encolher depois
                       que a página já apareceu. */
                    if (localStorage.getItem('menu') === 'expandido') {
                        document.documentElement.setAttribute('data-menu', 'expandido');
                    }
                } catch (erro) { /* navegação privada pode bloquear; segue o SO */ }
            })();
        </script>
    </head>
    <body>
<?php if (!empty($_SESSION['user_id'])): ?>
        <div class="app-shell">
            <?php require __DIR__ . '/sidebar.php'; ?>
            <div class="app-content">
<?php endif; ?>
<?php require __DIR__ . '/flash.php'; ?>
