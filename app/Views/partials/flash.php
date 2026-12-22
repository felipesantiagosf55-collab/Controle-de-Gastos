<?php
/** Exibe as mensagens pendentes em qualquer tela. Incluído pelo header. */
$mensagensFlash = \App\Core\Flash::consumir();
?>
<?php if ($mensagensFlash !== []): ?>
    <div class="flash-area">
        <?php foreach ($mensagensFlash as $mensagemFlash): ?>
            <p class="flash flash-<?= htmlspecialchars($mensagemFlash['tipo'], ENT_QUOTES, 'UTF-8') ?>" role="alert">
                <?= htmlspecialchars($mensagemFlash['mensagem'], ENT_QUOTES, 'UTF-8') ?>
            </p>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
