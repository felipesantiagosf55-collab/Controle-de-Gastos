<?php
$title = 'Página não encontrada';
require __DIR__ . '/partials/header.php';

/**
 * Tela de 404.
 *
 * NÃO mostra o endereço pedido, e isso é deliberado. Escapar resolveria o XSS,
 * mas não o outro problema: página de erro que repete o que veio na URL é
 * superfície conhecida de golpe -- alguém monta
 * /sua-conta-foi-bloqueada-ligue-0800-xxx, tira print, e o site parece estar
 * dizendo aquilo. O ganho seria pequeno, porque a barra de endereço já mostra o
 * que a pessoa digitou.
 *
 * Os atalhos são links de texto, não botões: este projeto não tem link com
 * cara de botão em tela nenhuma -- nem no convite do painel vazio, que é o caso
 * mais parecido. Uma página de erro não é lugar de estrear um padrão visual.
 *
 * A navegação FICA. Ao contrário da tela de aceite, aqui todo item do menu
 * funciona: é por ele que a pessoa sai daqui, e some
 * só para quem não entrou -- disso o header já cuida.
 */

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$entrou = !empty($_SESSION['user_id']);
?>
<main class="container erro">
    <p class="erro-codigo">404</p>
    <h1>Esta página não existe</h1>

<?php if ($entrou): ?>
    <p>
        O endereço pode ter sido digitado errado, ou era um link antigo de alguma
        coisa que mudou de lugar. Nada foi perdido: os seus lançamentos, cartões e
        meses fechados continuam onde estavam.
    </p>
    <p class="erro-saidas">
        <a href="/dashboard">Voltar ao painel</a> ·
        <a href="/historico">Histórico</a> ·
        <a href="/cartoes">Cartões</a>
    </p>
<?php else: ?>
    <p>
        O endereço pode ter sido digitado errado. Se você tem conta aqui, entre
        para chegar ao seu painel.
    </p>
    <p class="erro-saidas">
        <a href="/login">Entrar</a> ·
        <a href="/registrar">Criar conta</a>
    </p>
<?php endif; ?>
</main>
<?php require __DIR__ . '/partials/footer.php'; ?>
