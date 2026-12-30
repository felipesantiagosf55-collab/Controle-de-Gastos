<?php
$title = 'Este mês | Meus Gastos';
require __DIR__ . '/partials/header.php';

use App\Core\Grafico;
use App\Core\Paleta;

/**
 * @var string $mes
 * @var bool $mesFechado
 * @var bool $somenteLeitura
 * @var ?string $mesAnterior
 * @var ?string $mesSeguinte
 * @var array<int, array<string, mixed>> $gastos
 * @var float $rendaAtual
 * @var array<int, array<string, mixed>> $categoriasVariaveis
 * @var array<int, array{nome: string, cor: string, total: float}> $porCategoria
 * @var array<int, array{mes: string, renda: float, gastos: float}> $evolucao
 * @var string $csrf
 * @var array<int, array{nome: string, ciclo: \App\Core\CicloDeFatura, fechada: bool}> $avisosDeFatura
 */

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$moeda = static fn (float $v): string => 'R$ ' . number_format($v, 2, ',', '.');

$mes = $mes ?? date('Y-m');
$categoriaSugerida = $categoriaSugerida ?? null;
$mesFechado = $mesFechado ?? false;
$somenteLeitura = $somenteLeitura ?? false;
$mesAnterior = $mesAnterior ?? null;
$mesSeguinte = $mesSeguinte ?? null;
$gastos = $gastos ?? [];
$rendaAtual = (float) ($rendaAtual ?? 0);
$categoriasVariaveis = $categoriasVariaveis ?? [];
$porCategoria = $porCategoria ?? [];
$evolucao = $evolucao ?? [];
$csrf = $csrf ?? '';
$avisosDeFatura = $avisosDeFatura ?? [];

// Os dois baldes vêm do TIPO da categoria no banco, não de um nome cravado no
// código: é isso que faz uma categoria nova cair no lugar certo.
$fixos = array_values(array_filter($gastos, static fn (array $g): bool => ($g['categoria_tipo'] ?? '') === 'fixo'));
$variaveis = array_values(array_filter($gastos, static fn (array $g): bool => ($g['categoria_tipo'] ?? '') !== 'fixo'));

$totalFixos = array_sum(array_map(static fn (array $g): float => (float) $g['valor'], $fixos));
$totalVariaveis = array_sum(array_map(static fn (array $g): float => (float) $g['valor'], $variaveis));
$totalGasto = $totalFixos + $totalVariaveis;
$saldo = $rendaAtual - $totalGasto;

// Função, e não uma variável só: as setas precisam dizer para onde levam,
// e "Ver novembro de 2026" é melhor rótulo que "anterior".
$porExtenso = static fn (string $aaaamm): string => \App\Core\Mes::porExtenso($aaaamm);
$mesPorExtenso = $porExtenso($mes);

/** Tabela de gastos, reaproveitada para fixos e variáveis. */
$tabela = static function (string $titulo, array $linhas, float $total, bool $editavel)
    use ($e, $moeda, $csrf, $categoriasVariaveis, $somenteLeitura): void { ?>
    <article class="tabela-card">
        <header class="tabela-cabecalho">
            <h2><?= $e($titulo) ?></h2>
            <span class="tabela-total"><?= $e($moeda($total)) ?></span>
        </header>
        <div class="tabela-wrapper">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Categoria</th>
                        <th scope="col">Descrição</th>
                        <th scope="col">Data</th>
                        <th scope="col">Valor</th>
                        <?php if ($editavel && !$somenteLeitura): ?><th scope="col">Ações</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($linhas === []): ?>
                        <tr><td class="vazio" colspan="<?= $editavel && !$somenteLeitura ? 5 : 4 ?>">Nada lançado neste mês.</td></tr>
                    <?php else: ?>
                        <?php foreach ($linhas as $linha): ?>
                            <tr>
                                <td>
                                    <span class="bolinha" style="background: <?= Paleta::corCss((string) ($linha['categoria_cor'] ?? '')) ?>"></span>
                                    <?= $e($linha['categoria']) ?>
                                </td>
                                <td><?= $e($linha['descricao']) ?></td>
                                <td><?= $e(date('d/m/Y', strtotime((string) $linha['data']))) ?></td>
                                <td class="valor"><?= $e($moeda((float) $linha['valor'])) ?></td>
                                <?php if ($editavel && !$somenteLeitura): ?>
                                    <td class="acoes">
                                        <details>
                                            <summary>Editar</summary>
                                            <form method="post" action="/gastos/<?= $e($linha['id']) ?>/editar" class="form-linha">
                                                <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                                                <label>Categoria
                                                    <select name="categoria_id" required>
                                                        <?php foreach ($categoriasVariaveis as $categoria): ?>
                                                            <option value="<?= $e($categoria['id']) ?>" <?= (int) $categoria['id'] === (int) ($linha['categoria_id'] ?? 0) ? 'selected' : '' ?>>
                                                                <?= $e($categoria['nome']) ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </label>
                                                <label>Descrição
                                                    <input name="descricao" required maxlength="150" value="<?= $e($linha['descricao']) ?>">
                                                </label>
                                                <label>Valor
                                                    <input name="valor" required inputmode="decimal"
                                                           value="<?= $e(number_format((float) $linha['valor'], 2, ',', '')) ?>">
                                                </label>
                                                <label>Data
                                                    <input type="date" name="data" required value="<?= $e($linha['data']) ?>">
                                                </label>
                                                <button type="submit">Salvar</button>
                                            </form>
                                        </details>
                                        <form method="post" action="/gastos/<?= $e($linha['id']) ?>/excluir"
                                              data-confirmar="Excluir &quot;<?= $e($linha['descricao']) ?>&quot;, de <?= $e($moeda((float) $linha['valor'])) ?>?">
                                            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                                            <button type="submit" class="perigo">Excluir</button>
                                        </form>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </article>
<?php };
?>
<main class="container">
    <?php
    /**
     * As setas levam o rótulo do destino, não "anterior" e "seguinte": quem
     * ouve a página precisa saber para onde vai antes de ir.
     *
     * Quando não há destino sai um <span> vazio do mesmo tamanho, e não nada:
     * sem ele o título escorrega para o lado ao trocar de mês, e a página
     * parece ter pulado.
     */
    $seta = static function (?string $destino, string $glifo, string $rel) use ($e, $porExtenso): void {
        if ($destino === null) {
            echo '<span class="mes-passo sem-destino" aria-hidden="true"></span>';
            return;
        }
        printf(
            '<a class="mes-passo" href="/dashboard?mes=%s" rel="%s" title="Ver %s">'
            . '<span aria-hidden="true">%s</span>'
            . '<span class="apenas-leitor">Ver %s</span></a>',
            $e($destino), $e($rel), $e($porExtenso($destino)), $glifo, $e($porExtenso($destino))
        );
    };
    ?>
    <div class="mes-nav">
        <?php $seta($mesAnterior, '&lsaquo;', 'prev'); ?>
        <h1><?= $e($mesPorExtenso) ?></h1>
        <?php $seta($mesSeguinte, '&rsaquo;', 'next'); ?>
    </div>

    <?php if ($mesFechado): ?>
        <p class="aviso">Este mês já foi fechado no histórico e não aceita mais alterações.
            Para lançar, volte para <a href="/dashboard">este mês</a>.</p>
    <?php elseif ($somenteLeitura): ?>
        <p class="aviso">Mês já encerrado: dá para consultar, não para alterar.
            Para lançar, volte para <a href="/dashboard">este mês</a>.</p>
    <?php endif; ?>

    <?php foreach ($avisosDeFatura as $fatura): ?>
        <?php $ciclo = $fatura['ciclo']; ?>
        <?php if ($fatura['fechada']): ?>
            <?php $dias = $ciclo->diasAteVencer; ?>
            <p class="aviso aviso-fatura">
                <strong>Fatura do <?= $e($fatura['nome']) ?> fechada</strong>
                em <?= $e($ciclo->fechamento->format('d/m')) ?>.
                <?= $dias === 0
                        ? 'Vence hoje.'
                        : 'Vence ' . $e($ciclo->vencimento->format('d/m'))
                          . ($dias === 1 ? ', amanhã.' : ', em ' . $dias . ' dias.') ?>
            </p>
        <?php else: ?>
            <?php $dias = $ciclo->diasAteFechar; ?>
            <p class="aviso aviso-fatura aviso-previa">
                <strong>Fatura do <?= $e($fatura['nome']) ?>
                    fecha <?= $dias === 1 ? 'amanhã' : 'em ' . $dias . ' dias' ?></strong>,
                em <?= $e($ciclo->proximoFechamento->format('d/m')) ?>.
                Compras depois dessa data entram na fatura seguinte.
            </p>
        <?php endif; ?>
    <?php endforeach; ?>

    <?php $semNada = $rendaAtual <= 0 && $totalGasto <= 0; ?>
    <section class="saldo-card <?= $saldo < 0 ? 'negativo' : '' ?><?= $semNada ? ' vazio-convite' : '' ?>">
        <?php if ($semNada): ?>
            <span>Comece por aqui</span>
            <strong class="convite">Registre a sua renda do mês</strong>
            <small>
                Depois cadastre as <a href="/despesas-fixas">despesas fixas</a> — aluguel, contas,
                assinaturas — e elas passam a ser lançadas sozinhas todo mês.
                <a href="/renda">Registrar renda</a>
            </small>
        <?php else: ?>
        <span><?= $saldo < 0 ? 'Faltou este mês' : 'Sobrou este mês' ?></span>
        <strong><span class="cifra">R$</span><?= $e(number_format(abs($saldo), 2, ',', '.')) ?></strong>
        <small>
            Renda <?= $e($moeda($rendaAtual)) ?>
            − gastos <?= $e($moeda($totalGasto)) ?>
            (<?= $e($moeda($totalFixos)) ?> fixos + <?= $e($moeda($totalVariaveis)) ?> variáveis)
        </small>
        <?php endif; ?>
    </section>

    <section class="graficos">
        <article class="grafico-card">
            <h2>Gasto por categoria</h2>
            <p class="grafico-legenda">Onde o dinheiro foi neste mês, da maior fatia para a menor.</p>
            <div class="grafico-rolagem"><?= Grafico::porCategoria($porCategoria) ?></div>
        </article>

        <?php
        $temEvolucao = false;
        foreach ($evolucao as $ponto) {
            if ($ponto['renda'] > 0 || $ponto['gastos'] > 0) {
                $temEvolucao = true;
                break;
            }
        }
        ?>
        <article class="grafico-card">
            <h2>Renda e gastos por mês</h2>
            <?php if ($temEvolucao): ?>
                <p class="grafico-legenda">
                    <span class="chave"><span class="bolinha" style="background: <?= Paleta::corCss('#257de0') ?>"></span> Renda</span>
                    <span class="chave"><span class="bolinha" style="background: <?= Paleta::corCss('#f47230') ?>"></span> Gastos</span>
                </p>
            <?php endif; ?>
            <div class="grafico-rolagem"><?= Grafico::evolucao($evolucao) ?></div>

            <?php if ($temEvolucao): ?>
            <details class="tabela-do-grafico">
                <summary>Ver os números</summary>
                <table>
                    <thead><tr><th scope="col">Mês</th><th scope="col">Renda</th><th scope="col">Gastos</th><th scope="col">Saldo</th></tr></thead>
                    <tbody>
                        <?php foreach ($evolucao as $ponto): ?>
                            <tr>
                                <?php [$a, $m] = array_pad(explode('-', $ponto['mes']), 2, '01'); ?>
                                <td><?= $e(\App\Core\Mes::nome((int) $m) . '/' . $a) ?></td>
                                <td><?= $e($moeda($ponto['renda'])) ?></td>
                                <td><?= $e($moeda($ponto['gastos'])) ?></td>
                                <td><?= $e($moeda($ponto['renda'] - $ponto['gastos'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </details>
            <?php endif; ?>
        </article>
    </section>

    <?php if ($porCartao !== []): ?>
        <?php $totalDoBloco = array_sum(array_column($porCartao, 'total')); ?>
        <section class="por-cartao" aria-labelledby="titulo-por-cartao">
            <h2 id="titulo-por-cartao">Gasto por cartão</h2>
            <p class="nota">
                Onde o gasto do mês foi parar. A fatura conta no mês que a regra do
                cartão manda, por isso um cartão pode aparecer aqui com compras
                feitas no mês passado.
            </p>
            <ul class="lista-cartoes">
                <?php foreach ($porCartao as $faixa): ?>
                    <?php
                    $semCartao = $faixa['nome'] === null;
                    // Divisão protegida: HAVING total > 0 garante que cada faixa é
                    // positiva, então a soma só seria zero com a lista vazia — que
                    // o if lá em cima já barrou. A guarda fica porque o custo é
                    // nenhum e um 0/0 aqui derruba a tela inteira.
                    $fatia = $totalDoBloco > 0 ? ($faixa['total'] / $totalDoBloco) * 100 : 0;
                    ?>
                    <li class="<?= $semCartao ? 'sem-cartao' : '' ?>">
                        <span class="rotulo"><?= $e($semCartao ? 'Sem cartão' : $faixa['nome']) ?></span>
                        <span class="valor"><?= $e($moeda($faixa['total'])) ?></span>
                        <span class="fatia"><?= $e(number_format($fatia, 0)) ?>%</span>
                        <span class="trilho-barra" aria-hidden="true">
                            <span style="width: <?= $e(number_format($fatia, 1, '.', '')) ?>%"></span>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>


    <?php if (!$somenteLeitura): ?>
        <?php
        // Depois de um erro, o formulário volta com o que foi digitado. Sem
        // isto a mensagem "informe um valor maior que zero" chega num
        // formulário em branco, e quem errou um campo redigita os quatro.
        $digitado = \App\Core\Digitado::existe();
        $velho = static fn (string $campo, string $padrao = ''): string
            => \App\Core\Digitado::de($campo, $padrao);
        $categoriaMarcada = $digitado
            ? (int) $velho('categoria_id')
            : (int) $categoriaSugerida;

        // Voltando de um erro, o cursor NÃO vai para a Descrição. Ela costuma
        // estar certa — quem errou foi outro campo —, e levar o cursor para
        // longe do problema faz a pessoa tabular por cima do que já acertou.
        // Depois de um lançamento bem-sucedido é o contrário: o campo está
        // vazio e é por ele que a próxima compra começa.
        ?>
        <form method="post" action="/gastos" class="form-card" id="novo-gasto">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <label>Categoria
                <select name="categoria_id" required>
                    <?php if ($categoriasVariaveis === []): ?>
                        <option value="">Crie uma categoria primeiro</option>
                    <?php endif; ?>
                    <?php foreach ($categoriasVariaveis as $categoria): ?>
                        <option value="<?= $e($categoria['id']) ?>"
                            <?= (int) $categoria['id'] === $categoriaMarcada ? 'selected' : '' ?>>
                            <?= $e($categoria['nome']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Descrição
                <input name="descricao" required maxlength="150" placeholder="Ex.: Mercado da semana"
                       value="<?= $e($velho('descricao')) ?>"
                       <?= $digitado ? '' : 'data-foco-ao-voltar' ?>>
            </label>
            <label>Valor
                <input name="valor" required placeholder="0,00" inputmode="decimal"
                       value="<?= $e($velho('valor')) ?>">
            </label>
            <label>Data
                <input type="date" name="data" required
                       value="<?= $e($velho('data', date('Y-m-d'))) ?>">
            </label>
            <button type="submit">Adicionar gasto</button>
        </form>
        <?php if ($categoriasVariaveis === []): ?>
            <p class="aviso">Você não tem nenhuma categoria de gasto variável ativa. <a href="/categorias">Crie uma</a> para começar a lançar.</p>
        <?php endif; ?>
    <?php endif; ?>

    <section class="tabelas-lista" aria-label="Gastos do mês">
        <?php $tabela('Gastos fixos', $fixos, $totalFixos, false); ?>
        <?php $tabela('Gastos variáveis', $variaveis, $totalVariaveis, true); ?>
    </section>
</main>
<?php require __DIR__ . '/partials/footer.php'; ?>
