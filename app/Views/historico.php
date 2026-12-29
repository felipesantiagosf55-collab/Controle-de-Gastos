<?php
$title = 'Histórico';
require __DIR__ . '/partials/header.php';

/** @var array<int, array<string, mixed>> $historico */

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$moeda = static fn (mixed $v): string => 'R$ ' . number_format((float) $v, 2, ',', '.');

/** "2026-11" é como o banco guarda, não como alguém lê. */
$mesPorExtenso = static function (mixed $mes): string {
    $nomes = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho',
              'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
    $partes = explode('-', (string) $mes);

    if (count($partes) < 2 || !isset($nomes[(int) $partes[1]])) {
        return (string) $mes;
    }

    return $nomes[(int) $partes[1]] . ' de ' . $partes[0];
};

$historico = $historico ?? [];
?>
<main class="container">
    <h1>Histórico mensal</h1>
    <p class="nota">
        Cada mês é fechado uma vez e guarda os valores que valiam na época.
        Mudar a renda ou uma despesa fixa hoje não altera o que já passou.
    Clique num mês para ver os lançamentos dele.
    </p>

    <div class="tabela-card">
        <div class="tabela-wrapper">
            <table>
                <thead>
                    <tr>
                        <th scope="col" class="principal">Mês</th>
                        <th scope="col" class="valor">Renda</th>
                        <th scope="col" class="valor">Gastos</th>
                        <th scope="col" class="valor">Saldo</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($historico === []): ?>
                        <tr>
                            <td class="vazio" colspan="4">
                                Nenhum mês fechado ainda. Um mês entra aqui sozinho
                                quando o seguinte começa.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($historico as $h): ?>
                            <?php $negativo = (float) $h['saldo'] < 0; ?>
                            <tr>
                                <td class="principal">
                                    <?php // O mês leva ao painel daquele mês: era a tabela inteira sem saída. ?>
                                    <a href="/dashboard?mes=<?= $e($h['mes_referencia']) ?>">
                                        <?= $e($mesPorExtenso($h['mes_referencia'])) ?>
                                    </a>
                                </td>
                                <td class="valor"><?= $e($moeda($h['renda_no_mes'])) ?></td>
                                <td class="valor"><?= $e($moeda($h['total_gastos'])) ?></td>
                                <?php /* O sinal do saldo já diz o que a coluna "Status" dizia de novo. */ ?>
                                <td class="valor <?= $negativo ? 'negativo' : '' ?>">
                                    <?= $e($moeda($h['saldo'])) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>
<?php require __DIR__ . '/partials/footer.php'; ?>
