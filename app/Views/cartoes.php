<?php
$title = 'Cartões';
require __DIR__ . '/partials/header.php';

use App\Core\CicloDeFatura;

/**
 * @var string $csrf
 * @var array<int, array<string, mixed>> $cartoes
 */

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$csrf = $csrf ?? '';
$cartoes = $cartoes ?? [];

$diaEMes = static fn (DateTimeImmutable $d): string => $d->format('d/m');

/** "hoje", "amanhã", "em 4 dias", "há 3 dias" — número nenhum solto na tela. */
$quando = static function (int $dias): string {
    return match (true) {
        $dias === 0 => 'hoje',
        $dias === 1 => 'amanhã',
        $dias === -1 => 'ontem',
        $dias > 1 => 'em ' . $dias . ' dias',
        default => 'há ' . abs($dias) . ' dias',
    };
};
?>
<main class="container">
    <h1>Cartões</h1>
    <p class="nota">
        Cadastre o dia em que cada cartão fecha e vence. O sistema avisa no painel
        quando a fatura fechar. Não é preciso informar número, bandeira ou limite —
        nada disso é necessário para saber a data, e o que não é guardado não vaza.
    </p>

<?php
// Depois de um erro o formulário volta com o que foi digitado: a mensagem
// aponta o campo errado, e os certos continuam preenchidos.
$velho = static fn (string $campo, string $padrao = ''): string
    => \App\Core\Digitado::de($campo, $padrao);
?>
    <form method="post" action="/cartoes" class="form-card">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <label>Nome
            <input name="nome" required maxlength="60" placeholder="Ex.: Nubank"
                   value="<?= $e($velho('nome')) ?>">
        </label>
        <label>Fecha no dia
            <input name="dia_fechamento" type="number" min="1" max="31" required inputmode="numeric"
                   placeholder="5" value="<?= $e($velho('dia_fechamento')) ?>">
        </label>
        <label>Vence no dia
            <input name="dia_vencimento" type="number" min="1" max="31" required inputmode="numeric"
                   placeholder="10" value="<?= $e($velho('dia_vencimento')) ?>">
        </label>
        <label>Pago com o salário do
            <select name="competencia">
                <?php foreach (\App\Core\CompetenciaDaFatura::regras() as $valor => $rotulo): ?>
                    <option value="<?= $e($valor) ?>"
                        <?= $velho('competencia', \App\Core\CompetenciaDaFatura::MES_DO_FECHAMENTO) === $valor ? 'selected' : '' ?>>
                        <?= $e($rotulo) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <small class="dica">
            É isto que decide em que mês a fatura importada vai contar. Um cartão
            que fecha dia 05 costuma ser pago com o salário do mês anterior.
        </small>
        <button type="submit">Cadastrar cartão</button>
    </form>

    <section class="tabelas-lista">
        <article class="tabela-card">
            <header class="tabela-cabecalho">
                <h2>Seus cartões</h2>
                <span class="tabela-total"><?= count($cartoes) ?> <?= count($cartoes) === 1 ? 'cartão' : 'cartões' ?></span>
            </header>
            <div class="tabela-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th scope="col" class="principal">Cartão</th>
                            <th scope="col">Fatura</th>
                            <th scope="col">Ciclo</th>
                            <th scope="col">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if ($cartoes === []): ?>
                        <tr><td class="vazio" colspan="4">Nenhum cartão ainda — cadastre o primeiro acima.</td></tr>
                    <?php else: ?>
                        <?php foreach ($cartoes as $cartao): ?>
                            <?php
                            /** @var CicloDeFatura $ciclo */
                            $ciclo = $cartao['ciclo'];
                            $ativo = (bool) $cartao['ativo'];
                            ?>
                            <tr class="<?= $ativo ? '' : 'arquivada' ?>">
                                <td class="principal"><?= $e($cartao['nome']) ?></td>
                                <td>
                                    <?php if (!$ativo): ?>
                                        <span class="etiqueta">Desativado</span>
                                    <?php elseif ($ciclo->fechada): ?>
                                        <span class="etiqueta fechada">Fechada</span>
                                    <?php else: ?>
                                        <span class="etiqueta">Aberta</span>
                                    <?php endif; ?>
                                </td>
                                <td class="ciclo">
                                    <?php if ($ciclo->fechada): ?>
                                        Fechou <?= $e($diaEMes($ciclo->fechamento)) ?>,
                                        vence <?= $e($diaEMes($ciclo->vencimento)) ?>
                                        <small>(<?= $e($quando($ciclo->diasAteVencer)) ?>)</small>
                                    <?php else: ?>
                                        Fecha <?= $e($diaEMes($ciclo->proximoFechamento)) ?>
                                        <small>(<?= $e($quando($ciclo->diasAteFechar)) ?>)</small>
                                    <?php endif; ?>
                                </td>
                                <td class="acoes">
                                    <details>
                                        <summary>Editar</summary>
                                        <form method="post" action="/cartoes/<?= $e($cartao['id']) ?>/editar" class="form-linha">
                                            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                                            <label>Nome
                                                <input name="nome" required maxlength="60" value="<?= $e($cartao['nome']) ?>">
                                            </label>
                                            <label>Fecha no dia
                                                <input name="dia_fechamento" type="number" min="1" max="31" required
                                                       value="<?= $e($cartao['dia_fechamento']) ?>">
                                            </label>
                                            <label>Vence no dia
                                                <input name="dia_vencimento" type="number" min="1" max="31" required
                                                       value="<?= $e($cartao['dia_vencimento']) ?>">
                                            </label>
                                            <label>Pago com o salário do
                                                <select name="competencia">
                                                    <?php foreach (\App\Core\CompetenciaDaFatura::regras() as $valor => $rotulo): ?>
                                                        <option value="<?= $e($valor) ?>"
                                                            <?= ($cartao['competencia'] ?? '') === $valor ? 'selected' : '' ?>>
                                                            <?= $e($rotulo) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </label>
                                            <button type="submit">Salvar</button>
                                        </form>
                                    </details>

                                    <form method="post" action="/cartoes/<?= $e($cartao['id']) ?>/ativar" class="form-linha">
                                        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                                        <input type="hidden" name="ativar" value="<?= $ativo ? '0' : '1' ?>">
                                        <button type="submit">
                                            <?= $ativo ? 'Desativar' : 'Reativar' ?>
                                        </button>
                                    </form>

                                    <?php // O nome sai por data-, e não por string de JavaScript: $e() vira
                                          // apóstrofo em &#039;, o HTML decodifica de volta para ' e isso
                                          // fechava a string — "Pai's cartão" apagava no primeiro clique,
                                          // sem diálogo nenhum. Medido, não suposto. ?>
                                    <form method="post" action="/cartoes/<?= $e($cartao['id']) ?>/excluir" class="form-linha"
                                          data-confirmar="Excluir o cartão &quot;<?= $e($cartao['nome']) ?>&quot;? Os lançamentos importados dele continuam.">
                                        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                                        <?php // class="perigo" como nas outras telas: sem ela o Excluir
                                          // do cartão era visualmente igual ao Desativar. ?>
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
    </section>
</main>
<?php require __DIR__ . '/partials/footer.php'; ?>
