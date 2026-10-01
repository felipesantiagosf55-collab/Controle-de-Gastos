<?php
$title = 'Histórico';
require __DIR__ . '/partials/header.php';

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$moeda = static fn (mixed $v): string => 'R$ ' . number_format((float) $v, 2, ',', '.');
$historico = $historico ?? [];
?>
<main class="container">
    <h1>Histórico mensal</h1>

    <div class="tabela-card">
        <div class="tabela-wrapper">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Mês</th>
                        <th scope="col">Renda</th>
                        <th scope="col">Gastos</th>
                        <th scope="col">Saldo</th>
                        <th scope="col">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($historico === []): ?>
                        <tr>
                            <td class="vazio" colspan="5">Nenhum mês fechado ainda.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($historico as $h): ?>
                            <tr class="<?= $e($h['status']) ?>">
                                <td><?= $e($h['mes_referencia']) ?></td>
                                <td><?= $e($moeda($h['renda_no_mes'])) ?></td>
                                <td><?= $e($moeda($h['total_gastos'])) ?></td>
                                <td><?= $e($moeda($h['saldo'])) ?></td>
                                <td><?= $e($h['status']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>
<?php require __DIR__ . '/partials/footer.php'; ?>