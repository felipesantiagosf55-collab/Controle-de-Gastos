<?php
$title = 'Perfil';
require __DIR__ . '/partials/header.php';

/**
 * @var string $nome
 * @var string $email
 * @var string|null $foto
 * @var ?string $tokenAgenda
 * @var string $csrf
 */

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

$nome = $nome ?? '';
$email = $email ?? '';
$foto = $foto ?? null;
$csrf = $csrf ?? '';
$tokenAgenda = $tokenAgenda ?? null;
?>
<main class="container perfil">
    <h1>Perfil</h1>
    <p class="nota">Seus dados de acesso. Nada aqui muda os seus lançamentos.</p>

    <section class="perfil-secao">
        <div class="perfil-titulo">
            <h2>Foto</h2>
            <p>Aparece na barra lateral. JPG, PNG ou WEBP, até 2 MB.</p>
        </div>

        <div class="perfil-foto">
            <span class="avatar avatar-grande">
                <?php if ($foto): ?>
                    <img src="<?= $e($foto) ?>" alt="Sua foto de perfil">
                <?php else: ?>
                    <span aria-hidden="true"><?= $e(mb_strtoupper(mb_substr($nome, 0, 1))) ?></span>
                <?php endif; ?>
            </span>

            <div class="perfil-foto-acoes">
                <form method="post" action="/perfil/foto" enctype="multipart/form-data" id="form-foto">
                    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                    <label class="botao-arquivo">
                        <?= $foto ? 'Trocar foto' : 'Escolher foto' ?>
                        <input type="file" name="foto" accept="image/png,image/jpeg,image/webp" hidden
                               onchange="document.getElementById('form-foto').submit()">
                    </label>
                </form>

                <?php if ($foto): ?>
                    <form method="post" action="/perfil/foto/remover">
                        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                        <button type="submit" class="perigo">Remover foto</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <section class="perfil-secao">
        <div class="perfil-titulo">
            <h2>Nome</h2>
            <p>Como o app se dirige a você.</p>
        </div>

        <form method="post" action="/perfil/nome" class="perfil-form">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <label><span class="so-leitor">Nome</span>
                <input name="nome" value="<?= $e($nome) ?>" maxlength="120" required autocomplete="name">
            </label>
            <button type="submit">Salvar nome</button>
        </form>
    </section>

    <section class="perfil-secao">
        <div class="perfil-titulo">
            <h2>E-mail</h2>
            <p>É com ele que você entra, por isso a troca pede a sua senha.</p>
        </div>

        <form method="post" action="/perfil/email" class="perfil-form">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <label>E-mail
                <input type="email" name="email" value="<?= $e($email) ?>" maxlength="190" required autocomplete="email">
            </label>
            <label>Senha atual
                <input type="password" name="senha_atual" required autocomplete="current-password">
            </label>
            <button type="submit">Salvar e-mail</button>
        </form>
    </section>

    <section class="perfil-secao">
        <div class="perfil-titulo">
            <h2>Senha</h2>
            <p>Pelo menos 8 caracteres. Você continua conectado depois de trocar.</p>
        </div>

        <form method="post" action="/perfil/senha" class="perfil-form">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <label>Senha atual
                <input type="password" name="senha_atual" required autocomplete="current-password">
            </label>
            <label>Nova senha
                <input type="password" name="senha_nova" required minlength="8" autocomplete="new-password">
            </label>
            <label>Repita a nova senha
                <input type="password" name="confirmar_senha" required minlength="8" autocomplete="new-password">
            </label>
            <button type="submit">Alterar senha</button>
        </form>
    </section>

    <section class="perfil-secao">
        <div class="perfil-secao-cabeca">
            <h2>Calendário das faturas</h2>
            <p>Assine este link na agenda do celular e as datas de fechamento e vencimento
               aparecem lá, com aviso três dias antes — mesmo com o site fechado.</p>
        </div>

        <?php if ($tokenAgenda === null): ?>
            <form method="post" action="/perfil/agenda" class="perfil-form">
                <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                <button type="submit" class="btn">Gerar link do calendário</button>
            </form>
        <?php else: ?>
            <?php
            $esquema = (($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off') ? 'https' : 'http';
            $urlAgenda = $esquema . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/agenda.ics?t=' . $tokenAgenda;
            ?>
            <label class="rotulo" for="url-agenda">Link para assinar</label>
            <div class="agenda-link">
                <input type="text" id="url-agenda" value="<?= $e($urlAgenda) ?>" readonly
                       onfocus="this.select()" spellcheck="false">
                <button type="button" class="btn btn-secundario" data-copiar="#url-agenda">Copiar</button>
            </div>

            <p class="aviso aviso-previa agenda-recado">
                <strong>Esse link é a senha.</strong> Quem o tiver vê os nomes dos seus cartões e
                as datas das faturas — nunca valores. Se vazar, revogue e gere outro.
            </p>

            <div class="agenda-acoes">
                <form method="post" action="/perfil/agenda">
                    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                    <button type="submit" class="btn btn-secundario">Gerar um novo</button>
                </form>
                <form method="post" action="/perfil/agenda/revogar">
                    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                    <button type="submit" class="btn btn-secundario">Revogar</button>
                </form>
            </div>
        <?php endif; ?>
    </section>


    <?php
    // Números antes do botão: a frase "tudo será apagado" é abstrata, "47
    // lançamentos" não é. É o aviso mais honesto que esta tela pode dar.
    $partes = [];
    foreach ([
        'lancamentos' => ['lançamento', 'lançamentos'],
        'despesas_fixas' => ['despesa fixa', 'despesas fixas'],
        'categorias' => ['categoria', 'categorias'],
        'meses_fechados' => ['mês fechado', 'meses fechados'],
    'cartoes' => ['cartão', 'cartões'],
    ] as $chave => [$singular, $plural]) {
        $quantos = (int) ($resumo[$chave] ?? 0);
        if ($quantos > 0) {
            $partes[] = $quantos . ' ' . ($quantos === 1 ? $singular : $plural);
        }
    }

    if ($partes === []) {
        $oQueVai = 'Esta conta ainda não tem lançamentos, mas some junto com ela tudo que vier a ter.';
    } else {
        $ultima = array_pop($partes);
        $lista = $partes === [] ? $ultima : implode(', ', $partes) . ' e ' . $ultima;
        $oQueVai = 'Some com ' . $lista . '.';
    }
    ?>
    <section class="perfil-secao perigo">
        <div class="perfil-titulo">
            <h2>Excluir a conta</h2>
            <p><?= $e($oQueVai) ?> Não há lixeira e não dá para desfazer.</p>
        </div>

        <details class="perfil-perigo">
            <summary>Quero excluir a minha conta</summary>

            <form method="post" action="/perfil/excluir" class="perfil-form">
                <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                <label>Senha atual
                    <input type="password" name="senha_atual" required autocomplete="current-password">
                </label>
                <label><span>Digite <strong><?= $e($palavraDeExclusao) ?></strong> para confirmar</span>
                    <input name="confirmacao" required autocomplete="off" spellcheck="false">
                </label>
                <button type="submit" class="destrutivo">Excluir a conta para sempre</button>
            </form>
        </details>
    </section>
</main>
<?php require __DIR__ . '/partials/footer.php'; ?>
