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
<?php
    /* $semNavegacao: a tela pede o layout nu, sem barra lateral nem barra de
       baixo, mesmo com a pessoa logada. Serve ao aviso de aceite, onde quase
       toda rota volta para o próprio aviso -- um menu cujos itens não levam a
       lugar nenhum parece saída e não é. As saídas que funcionam ficam no
       corpo da página. */
?>
<?php if (!empty($_SESSION['user_id']) && empty($semNavegacao)): ?>
        <div class="app-shell">
            <?php require __DIR__ . '/sidebar.php'; ?>
            <div class="app-content">
<?php
    /* No celular a barra lateral some, e a foto ia junto com ela. Esta linha
       devolve o rosto ao alto da tela, como no desktop. Ela rola com a
       página de propósito: fixa, custaria uma faixa permanente numa tela que
       já é pequena, e o que precisa estar sempre ao alcance é a navegação —
       essa está embaixo. Valores lidos aqui, e não herdados do sidebar.php,
       para esta linha não quebrar se aquele arquivo mudar. */
    $nomeNoTopo = (string)($_SESSION['user_name'] ?? '');
    $fotoNoTopo = $_SESSION['user_foto'] ?? null;
?>
                <a class="topo-celular" href="/perfil">
                    <span class="avatar">
                        <?php if ($fotoNoTopo): ?>
                            <img src="<?= $escapar($fotoNoTopo) ?>" alt="">
                        <?php else: ?>
                            <span aria-hidden="true"><?= $escapar(mb_strtoupper(mb_substr($nomeNoTopo, 0, 1))) ?></span>
                        <?php endif; ?>
                    </span>
                    <span class="topo-celular-nome"><?= $escapar($nomeNoTopo) ?></span>
                </a>
<?php endif; ?>
<?php require __DIR__ . '/flash.php'; ?>
