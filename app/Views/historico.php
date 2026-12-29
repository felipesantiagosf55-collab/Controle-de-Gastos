<?php
$title = 'Histórico';
require __DIR__ . '/partials/header.php';

/**
 * @var array<int, array<string, mixed>> $historico
 * @var string $csrf
 */

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$moeda = static fn (mixed $v): string => 'R$ ' . number_format((float) $v, 2, ',', '.');

/** "2026-11" é como o banco guarda, não como alguém lê. */
$mesPorExtenso = static fn (mixed $mes): string => \App\Core\Mes::porExtenso($mes);

$historico = $historico ?? [];
$csrf = $csrf ?? '';
?>
<main class="container">
    <h1>Histórico mensal</h1>
    <p class="nota">
        Cada mês é fechado uma vez e guarda os valores que valiam na época.
        Mudar a renda ou uma despesa fixa hoje não altera o que já passou.
        Clique num mês para ver os lançamentos dele.
    </p>
    <p class="nota">
        Precisa lançar algo num mês que já fechou — a fatura do cartão que só
        fecha depois da virada, por exemplo? <strong>Reabra o mês</strong>, lance,
        e feche de novo. Os valores são recalculados no fechamento, então nada
        se perde no caminho.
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
                        <th scope="col" class="acoes">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($historico === []): ?>
                        <tr>
                            <td class="vazio" colspan="5">
                                Nenhum mês fechado ainda. Um mês entra aqui sozinho
                                quando o seguinte começa.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($historico as $h): ?>
                            <?php
                            $negativo = (float) $h['saldo'] < 0;
                            $reaberto = ($h['reaberto_em'] ?? null) !== null;
                            ?>
                            <tr>
                                <td class="principal">
                                    <?php // O mês leva ao painel daquele mês: era a tabela inteira sem saída. ?>
                                    <a href="/dashboard?mes=<?= $e($h['mes_referencia']) ?>">
                                        <?= $e($mesPorExtenso($h['mes_referencia'])) ?>
                                    </a>
                                    <?php if ($reaberto): ?>
                                        <span class="etiqueta">reaberto</span>
                                    <?php endif; ?>
                                </td>
                                <?php if ($reaberto): ?>
                                    <?php /* Nada de número velho: o mês está aceitando lançamento,
                                             então o retrato guardado não vale mais. Mostrar o valor
                                             antigo seria pior que não mostrar valor nenhum. */ ?>
                                    <td class="valor" colspan="3">
                                        <small class="dica">Aceitando lançamento. Os valores são refeitos ao fechar.</small>
                                    </td>
                                <?php else: ?>
                                    <td class="valor"><?= $e($moeda($h['renda_no_mes'])) ?></td>
                                    <td class="valor"><?= $e($moeda($h['total_gastos'])) ?></td>
                                    <?php /* O sinal do saldo já diz o que a coluna "Status" dizia de novo. */ ?>
                                    <td class="valor <?= $negativo ? 'negativo' : '' ?>">
                                        <?= $e($moeda($h['saldo'])) ?>
                                    </td>
                                <?php endif; ?>
                                <td class="acoes">
                                    <form method="post" action="/historico/<?= $reaberto ? 'refechar' : 'reabrir' ?>">
                                        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                                        <input type="hidden" name="mes" value="<?= $e($h['mes_referencia']) ?>">
                                        <button type="submit"><?= $reaberto ? 'Fechar de novo' : 'Reabrir' ?></button>
                                    </form>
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
