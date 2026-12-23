<?php
/**
 * As mensagens pendentes, em qualquer tela. Incluído pelo header.
 *
 * Sucesso some sozinho: "Gasto adicionado" já foi lido quando a linha apareceu
 * na tabela, e insistir é ruído. Erro NÃO some — "Senha incorreta" que evapora
 * em quatro segundos é um erro que o usuário pode nunca ter lido, e ele é
 * justamente quem precisa de tempo. Quem fecha o erro é o botão.
 */
$mensagensFlash = \App\Core\Flash::consumir();
$escaparFlash = static fn (string $t): string => htmlspecialchars($t, ENT_QUOTES, 'UTF-8');
?>
<?php if ($mensagensFlash !== []): ?>
    <div class="toast-pilha">
        <?php foreach ($mensagensFlash as $mensagemFlash): ?>
            <?php $sucesso = $mensagemFlash['tipo'] === 'sucesso'; ?>
            <div class="toast toast-<?= $escaparFlash($mensagemFlash['tipo']) ?>"
                 role="<?= $sucesso ? 'status' : 'alert' ?>"
                 style="--toast-tempo: 4500ms">
                <p><?= $escaparFlash($mensagemFlash['mensagem']) ?></p>
                <button type="button" class="toast-fechar" aria-label="Dispensar aviso">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                         stroke-linecap="round" aria-hidden="true">
                        <path d="M18 6 6 18M6 6l12 12"/>
                    </svg>
                </button>
                <?php if ($sucesso): ?>
                    <span class="toast-fusivel" aria-hidden="true"></span>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
