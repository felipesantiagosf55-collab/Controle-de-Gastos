<?php
$title = 'Aceite dos termos';

// Sem barra lateral nem barra de baixo: ver a nota em partials/header.php.
$semNavegacao = true;

// E sem o aviso de cookies: esta tela já pede uma decisão. Ver partials/footer.php.
$semAvisoCookies = true;
require __DIR__ . '/partials/header.php';

use App\Core\Termos;

/**
 * @var string $csrf
 * @var bool $jaAceitouAntes
 * @var string|null $versaoAnterior
 */

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$csrf = $csrf ?? '';
$jaAceitouAntes = $jaAceitouAntes ?? false;
$versaoAnterior = $versaoAnterior ?? null;
?>
<main class="container legal">
<?php if ($jaAceitouAntes): ?>
    <h1>Os termos mudaram</h1>
    <p>
        Você aceitou a versão <?= $e($versaoAnterior) ?>. A versão em vigor agora
        é a <?= $e(Termos::VERSAO) ?>, de
        <?= $e(date('d/m/Y', strtotime(Termos::EM_VIGOR_DESDE))) ?>.
        Leia o que mudou antes de continuar.
    </p>
<?php else: ?>
    <h1>Antes de continuar</h1>
    <p>
        A sua conta foi criada antes de este site passar a registrar o aceite
        dos termos. Para seguir usando, é preciso ler e concordar com os dois
        documentos abaixo — eles dizem o que é guardado, por quê, por quanto
        tempo e o que você pode exigir a qualquer momento.
    </p>
<?php endif; ?>

    <p class="legal-documentos">
        <a href="/termos" target="_blank" rel="noopener">Termos de Uso</a> ·
        <a href="/privacidade" target="_blank" rel="noopener">Política de Privacidade</a> ·
        <a href="/cookies" target="_blank" rel="noopener">Política de Cookies</a>
    </p>

    <form method="post" action="/aceite" class="form-card">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">

        <?php /* Desmarcado, sempre: esta tela não tem "old" para devolver, e
                 pré-marcar aqui seria pior ainda que no cadastro -- a pessoa
                 chegaria a uma caixa já marcada que ela nunca marcou. */ ?>
        <label class="aceite">
            <input type="checkbox" name="aceite_termos" value="1" required>
            <span>
                Li e concordo com os <a href="/termos" target="_blank" rel="noopener">Termos de Uso</a>
                e a <a href="/privacidade" target="_blank" rel="noopener">Política de Privacidade</a>.
            </span>
        </label>

        <button type="submit">Concordar e continuar</button>
    </form>

    <?php /* A saída. Sem isto, "não concordo" viraria "perdi meus dados", e os
             direitos do art. 18 não dependem de concordar com nada. */ ?>
    <h2>E se você não concordar</h2>
    <p>
        Não é preciso aceitar para levar os seus dados embora nem para apagá-los.
        Estas duas telas continuam abertas:
    </p>
    <ul>
        <li><a href="/exportar">Exportar</a> — baixa todos os seus lançamentos em CSV.</li>
        <li><a href="/perfil">Perfil</a> — excluir a conta apaga tudo, de uma vez e sem desfazer.</li>
    </ul>
    <p>
        Prefere só parar por aqui? <a href="/logout">Sair da conta</a>. O aviso
        volta no próximo acesso.
    </p>
</main>
<?php require __DIR__ . '/partials/footer.php'; ?>
