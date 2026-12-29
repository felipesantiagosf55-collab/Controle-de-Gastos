<?php
$title = 'Categorias';
require __DIR__ . '/partials/header.php';

/**
 * @var string $csrf
 * @var array<int, array<string, mixed>> $categorias
 * @var array<string, string> $tipos
 * @var array<string, string> $cores
 * @var string $corNeutra
 */

use App\Core\Paleta;

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$csrf = $csrf ?? '';
$categorias = $categorias ?? [];
$tipos = $tipos ?? [];
$cores = $cores ?? [];
$corNeutra = $corNeutra ?? '#6b7280';
$todasAsCores = $cores + [$corNeutra => 'Cinza'];

$porTipo = [];
foreach ($categorias as $categoria) {
    $porTipo[(string) $categoria['tipo']][] = $categoria;
}
?>
<main class="container">
    <h1>Categorias</h1>
    <p class="nota">
        As categorias são suas: dão nome aos gastos e são o que o gráfico do dashboard
        colore. As cores saem de uma paleta testada para daltonismo, por isso a escolha
        é entre elas.
    </p>

<?php
// Depois de um erro o formulário volta com o que foi digitado: a mensagem
// aponta o campo errado, e os certos continuam preenchidos.
$velho = static fn (string $campo, string $padrao = ''): string
    => \App\Core\Digitado::de($campo, $padrao);
?>
    <form method="post" action="/categorias" class="form-card">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <label>Nome
            <input name="nome" required maxlength="100" placeholder="Ex.: Farmácia"
                   value="<?= $e($velho('nome')) ?>">
        </label>
        <label>Tipo
            <select name="tipo" required>
                <?php foreach ($tipos as $valor => $rotulo): ?>
                    <option value="<?= $e($valor) ?>"
                            <?= $velho('tipo') === (string) $valor ? 'selected' : '' ?>><?= $e($rotulo) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Cor
            <select name="cor" required>
                <?php foreach ($todasAsCores as $hex => $nomeDaCor): ?>
                    <option value="<?= $e($hex) ?>"
                            <?= $velho('cor') === (string) $hex ? 'selected' : '' ?>><?= $e($nomeDaCor) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button type="submit">Criar categoria</button>
    </form>

    <section class="tabelas-lista">
    <?php foreach ($tipos as $tipo => $rotulo): ?>
        <article class="tabela-card">
            <header class="tabela-cabecalho">
                <h2><?= $e($rotulo) ?></h2>
                <span class="tabela-total"><?php $n = count($porTipo[$tipo] ?? []); ?><?= $n ?> categoria<?= $n === 1 ? '' : 's' ?></span>
            </header>

            <div class="tabela-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th scope="col" class="principal">Categoria</th>
                            <th scope="col">Situação</th>
                            <th scope="col">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (($porTipo[$tipo] ?? []) === []): ?>
                            <tr><td class="vazio" colspan="3">Nenhuma categoria deste tipo.</td></tr>
                        <?php else: ?>
                            <?php foreach ($porTipo[$tipo] as $categoria): ?>
                                <tr class="<?= $categoria['arquivada'] ? 'arquivada' : '' ?>">
                                    <td class="principal">
                                        <span class="bolinha" style="background: <?= Paleta::corCss((string) $categoria['cor']) ?>"
                                              title="<?= $e($todasAsCores[$categoria['cor']] ?? $categoria['cor']) ?>"></span><?= $e($categoria['nome']) ?>
                                    </td>
                                    <td><?= $categoria['arquivada'] ? 'Arquivada' : 'Ativa' ?></td>
                                    <td class="acoes">
                                        <details>
                                            <summary>Editar</summary>
                                            <form method="post" action="/categorias/<?= $e($categoria['id']) ?>/editar" class="form-linha">
                                                <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                                                <label>Nome
                                                    <input name="nome" required maxlength="100" value="<?= $e($categoria['nome']) ?>">
                                                </label>
                                                <label>Cor
                                                    <select name="cor" required>
                                                        <?php foreach ($todasAsCores as $hex => $nomeDaCor): ?>
                                                            <option value="<?= $e($hex) ?>" <?= $hex === $categoria['cor'] ? 'selected' : '' ?>>
                                                                <?= $e($nomeDaCor) ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </label>
                                                <button type="submit">Salvar</button>
                                            </form>
                                        </details>

                                        <form method="post" action="/categorias/<?= $e($categoria['id']) ?>/arquivar">
                                            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                                            <input type="hidden" name="arquivar" value="<?= $categoria['arquivada'] ? '' : '1' ?>">
                                            <button type="submit"><?= $categoria['arquivada'] ? 'Reativar' : 'Arquivar' ?></button>
                                        </form>

                                        <?php // Excluir só passa em categoria sem uso: com histórico o servidor
                                              // recusa e manda arquivar, então aqui não há consequência a avisar. ?>
                                        <form method="post" action="/categorias/<?= $e($categoria['id']) ?>/excluir"
                                              data-confirmar="Excluir a categoria &quot;<?= $e($categoria['nome']) ?>&quot;?">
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
    <?php endforeach; ?>
    </section>

    <p class="nota">
        Categoria com lançamentos não pode ser excluída — nesse caso use Arquivar, que a
        tira dos formulários sem mexer no que já foi registrado.
    </p>
</main>
<?php require __DIR__ . '/partials/footer.php'; ?>
