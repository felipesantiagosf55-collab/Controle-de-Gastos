<?php
$title = 'Política de Cookies';
require __DIR__ . '/partials/header.php';

use App\Core\Termos;

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<main class="container legal">
    <h1>Política de Cookies</h1>
    <p class="legal-versao">
        Versão <?= $e(Termos::VERSAO) ?>, em vigor desde <?= $e(date('d/m/Y', strtotime(Termos::EM_VIGOR_DESDE))) ?>.
    </p>

<?php if (!Termos::identificado()): ?>
    <p class="aviso">
        <strong>Falta identificar quem responde por estes dados.</strong>
        Preencha <code>LEGAL_CONTROLADOR</code> e <code>LEGAL_CONTATO</code> no
        <code>.env</code> antes de publicar. Sem isso este documento
        não cumpre o artigo 9º da LGPD, que exige controlador identificável.
    </p>
<?php endif; ?>

    <p>
        A resposta curta: <strong>este site usa um cookie, e ele é indispensável
        para você continuar logado.</strong> Não há rastreamento, não há anúncio e
        não há cookie de terceiro. O texto abaixo detalha.
    </p>

    <h2>O cookie que existe</h2>
    <table class="tabela-legal">
        <thead>
            <tr><th>Nome</th><th>Para quê</th><th>Dura</th></tr>
        </thead>
        <tbody>
            <tr>
                <td><code>PHPSESSID</code></td>
                <td>
                    Guarda a sua sessão. É ele que faz o site saber que você já
                    entrou; sem ele, cada página pediria a senha outra vez.
                </td>
                <td>Até você sair ou fechar o navegador</td>
            </tr>
        </tbody>
    </table>
    <p>
        Ele é marcado como <code>HttpOnly</code> (JavaScript não o lê),
        <code>SameSite=Lax</code> (não acompanha requisição vinda de outro site) e,
        quando o site é servido por HTTPS, <code>Secure</code> (não trafega em
        conexão aberta).
    </p>
    <p>
        Cookie estritamente necessário <strong>não depende de consentimento</strong>:
        ele é o que torna o serviço que você pediu possível. Recusá-lo equivale a
        não conseguir entrar.
    </p>

    <h2>O que fica no seu navegador, mas não é cookie</h2>
    <p>
        Três preferências ficam no <code>localStorage</code>, que é armazenamento
        local do navegador: nunca são enviadas ao servidor e não identificam você.
    </p>
    <ul>
        <li><code>tema</code> — se você escolheu o modo claro ou escuro.</li>
        <li><code>menu</code> — se você fixou o menu lateral aberto.</li>
        <li><code>guia-visto</code> — se o passo a passo já abriu uma vez.</li>
    </ul>
    <p>
        Limpar os dados do site no seu navegador apaga todas elas, sem nenhum efeito
        sobre a sua conta.
    </p>

    <h2>Cookies de terceiros</h2>
    <p>
        <strong>Não há.</strong> O site não carrega Google Analytics, pixel de rede
        social, mapa de calor, vídeo embutido nem fonte hospedada fora daqui — as
        fontes são servidas pelo próprio servidor justamente para que nenhum pedido
        saia para outro domínio.
    </p>
    <p>
        <strong>E por isso não há aviso de cookies neste site.</strong> Um banner com
        <em>Aceitar todos</em> e <em>Rejeitar todos</em> onde nenhum dos dois botões
        muda o que é carregado não protegeria você de nada — só ensinaria a clicar em
        caixa de consentimento sem ler, hábito que cobra caro no próximo site. Cookie
        essencial não pede consentimento: a base legal do cookie de sessão é a
        execução do contrato, não o seu aceite.
    </p>
    <p>
        Se um dia algo não essencial for introduzido aqui, o aviso aparece — com
        botões que fazem alguma coisa —, esta página muda e a versão dos termos sobe,
        e você é perguntado de novo no acesso seguinte. Não é promessa de boa vontade:
        há um teste automático que impede a mudança de entrar em silêncio, descrito no
        README do projeto.
    </p>

    <h2>Como controlar</h2>
    <p>
        Todo navegador permite ver, bloquear e apagar cookies nas suas configurações.
        Bloquear o cookie de sessão deste site impede o login, porque é ele que
        sustenta a sessão.
    </p>

    <p class="legal-fim">
        <a href="/privacidade">Política de Privacidade</a> ·
        <a href="/termos">Termos de Uso</a> ·
        <a href="/cookies">Política de Cookies</a>
    </p>
</main>
<?php require __DIR__ . '/partials/footer.php'; ?>
