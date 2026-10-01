<?php
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$nomeUsuario = (string)($_SESSION['user_name'] ?? '');
$fotoUsuario = $_SESSION['user_foto'] ?? null;
$caminhoAtual = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf'];

$links = [
    '/dashboard' => 'Dashboard',
    '/historico' => 'Histórico',
    '/despesas-fixas' => 'Despesas fixas',
    '/renda' => 'Renda',
];
?>
<aside class="sidebar">
    <form method="post" action="/perfil/foto" enctype="multipart/form-data" id="form-foto">
        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
        <label class="avatar" for="input-foto" title="Clique para trocar a foto">
            <?php if ($fotoUsuario): ?>
                <img src="<?= $e($fotoUsuario) ?>" alt="Foto de <?= $e($nomeUsuario) ?>">
            <?php else: ?>
                <span>Adicionar<br>foto</span>
            <?php endif; ?>
            <input type="file" id="input-foto" name="foto" accept="image/png,image/jpeg,image/webp" hidden onchange="document.getElementById('form-foto').submit()">
        </label>
    </form>

    <p class="sidebar-nome"><?= $e($nomeUsuario) ?></p>

    <nav class="sidebar-nav" aria-label="Menu principal">
        <?php foreach ($links as $href => $rotulo): ?>
            <a href="<?= $e($href) ?>" <?= $caminhoAtual === $href ? 'class="ativo" aria-current="page"' : '' ?>><?= $e($rotulo) ?></a>
        <?php endforeach; ?>
        <a href="/logout">Sair</a>
    </nav>
</aside>