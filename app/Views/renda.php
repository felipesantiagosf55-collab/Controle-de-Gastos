<?php
$title = 'Renda';
require __DIR__ . '/partials/header.php';

/**
 * @var string $csrf
 * @var float $income
 * @var array<int, array{id: int|string, valor: string|float, vigente_desde: string}> $incomes
 * @var string $hoje
 */

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$moeda = static fn (float|int $v): string => 'R$ ' . number_format((float) $v, 2, ',', '.');
$dataBr = static function (mixed $data): string {
    $partes = explode('-', substr((string) $data, 0, 10));

    return count($partes) === 3 ? "{$partes[2]}/{$partes[1]}/{$partes[0]}" : (string) $data;
};

$csrf = $csrf ?? '';
$income = (float) ($income ?? 0);
$incomes = $incomes ?? [];
$hoje = $hoje ?? date('Y-m-d');
?>
<main class="container">
    <h1>Renda</h1>
    <p>Renda vigente hoje: <strong><?= $e($moeda($income)) ?></strong></p>

<?php
// Depois de um erro o formulário volta com o que foi digitado: a mensagem
// aponta o campo errado, e os certos continuam preenchidos.
$velho = static fn (string $campo, string $padrao = ''): string
    => \App\Core\Digitado::de($campo, $padrao);
?>
    <form method="post" action="/renda" class="form-card">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <label>Valor
            <input name="valor" inputmode="decimal" required placeholder="0,00"
                   value="<?= $e($velho('valor')) ?>">
        </label>
        <label>Vigente desde
            <input type="date" name="vigente_desde" required
                   value="<?= $e($velho('vigente_desde', $hoje)) ?>">
        </label>
        <button type="submit">Registrar renda</button>
    </form>

    <article class="tabela-card">
        <header class="tabela-cabecalho">
            <h2>Histórico de rendas</h2>
        </header>

        <div class="tabela-wrapper">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Vigente desde</th>
                        <th scope="col">Valor</th>
                        <th scope="col">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($incomes === []): ?>
                        <tr><td class="vazio" colspan="3">Nenhuma renda registrada ainda.</td></tr>
                    <?php else: ?>
                        <?php foreach ($incomes as $renda): ?>
                            <tr>
                                <td><?= $e($dataBr($renda['vigente_desde'])) ?></td>
                                <td class="valor"><?= $e($moeda($renda['valor'])) ?></td>
                                <td class="acoes">
                                    <details>
                                        <summary>Editar</summary>
                                        <form method="post" action="/renda/<?= $e($renda['id']) ?>/editar" class="form-linha">
                                            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                                            <label>Valor
                                                <input name="valor" inputmode="decimal" required
                                                       value="<?= $e(number_format((float) $renda['valor'], 2, ',', '')) ?>">
                                            </label>
                                            <label>Vigente desde
                                                <input type="date" name="vigente_desde" required
                                                       value="<?= $e(substr((string) $renda['vigente_desde'], 0, 10)) ?>">
                                            </label>
                                            <button type="submit">Salvar</button>
                                        </form>
                                    </details>
                                    <form method="post" action="/renda/<?= $e($renda['id']) ?>/excluir"
                                          data-confirmar="Excluir a renda de <?= $e($moeda($renda['valor'])) ?>, vigente desde <?= $e($dataBr($renda['vigente_desde'])) ?>? Os meses já fechados continuam como estão.">
                                        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                                        <button type="submit" class="perigo">Excluir</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </article>

    <p class="nota">
        A renda vale a partir da data de vigência até a próxima. Meses já fechados no
        histórico guardam o valor que estava valendo na época e não mudam.
    </p>
</main>
<?php require __DIR__ . '/partials/footer.php'; ?>
