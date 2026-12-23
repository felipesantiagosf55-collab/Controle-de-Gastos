<?php
$title = 'Exportar lançamentos';
require __DIR__ . '/partials/header.php';

/**
 * @var string $csrf
 * @var array<int, int> $anos
 */

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$csrf = $csrf ?? '';
$anos = $anos ?? [];
?>
<main class="container">
    <h1>Exportar lançamentos</h1>

    <p class="nota">
        Seus dados são seus e devem poder sair daqui. Nada é apagado ao exportar.
    </p>

    <section class="tabelas-lista">
        <article class="tabela-card">
            <header class="tabela-cabecalho">
                <h2>Lançamentos em planilha</h2>
            </header>

            <div class="corpo-do-card">
                <p class="nota">
                    Abre direto no Excel ou no Google Planilhas, com acentos e
                    vírgula decimal. O arquivo também volta pelo
                    <a href="/importar">importar</a>, se precisar levar os dados
                    para outra instalação.
                </p>

                <?php if ($anos === []): ?>
                    <p class="aviso">Você ainda não tem lançamentos para exportar.</p>
                <?php else: ?>
                    <form method="post" action="/exportar/csv" class="linha-de-acao">
                        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                        <label>Período
                            <select name="ano">
                                <option value="tudo">Tudo</option>
                                <?php foreach ($anos as $ano): ?>
                                    <option value="<?= $e($ano) ?>"><?= $e($ano) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <button type="submit">Baixar CSV</button>
                    </form>
                <?php endif; ?>
            </div>
        </article>
    </section>
</main>
<?php require __DIR__ . '/partials/footer.php'; ?>
