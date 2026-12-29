<?php
    /* Rodapé legal. Fica ANTES do fecha-divs de propósito: logado, ele cai
       dentro de .app-content e respeita a barra lateral; deslogado, os divs
       não existem e ele fica solto no body, que é onde deve estar. */
?>
        <footer class="rodape-legal">
            <a href="/privacidade">Privacidade</a>
            <a href="/termos">Termos de Uso</a>
            <a href="/cookies">Cookies</a>
        </footer>
<?php if (!empty($_SESSION['user_id']) && empty($semNavegacao)): ?>
                </div>
            </div>
        <?php endif; ?>

<?php
    /* Aviso de cookies. Nasce escondido e sem [hidden] removido pelo PHP: quem
       decide se aparece é o script, lendo o localStorage. Assim quem já
       respondeu não vê o aviso piscar na tela a cada página.

       $semAvisoCookies cala o aviso numa tela que já está pedindo outra
       decisão -- hoje, a de aceite. Duas perguntas de consentimento disputando
       a mesma tela fazem a pessoa responder a primeira que atrapalha, e no
       celular o aviso cobria justamente as saídas de quem não quer concordar.
       Não é supressão: a escolha é só adiada para a próxima tela.

       O gancho window.cookiesNaoEssenciais continua existindo aqui, porque o
       script o define ANTES de procurar o elemento e desiste se não achar. */
?>
<?php if (empty($semAvisoCookies)): ?>
        <div class="aviso-cookies" id="aviso-cookies" role="region" aria-label="Aviso de cookies" hidden>
            <p>
                Este site usa um cookie para manter você conectado, e nenhum de
                rastreamento: não há analytics nem script de terceiros.
                <a href="/cookies">Política de Cookies</a>
            </p>
            <div class="aviso-cookies-acoes">
                <button type="button" data-cookies="rejeitar" class="secundario">Rejeitar todos</button>
                <button type="button" data-cookies="aceitar">Aceitar todos</button>
            </div>
        </div>
<?php endif; ?>
        <script>
            (function () {
                /* Agora há DOIS botões de tema: o da barra lateral e o da
                   folha do celular. getElementById pegaria só o primeiro, e
                   no celular o botão ficaria mudo. */
                var botoes = document.querySelectorAll('.tema');
                if (!botoes.length) { return; }

                var raiz = document.documentElement;
                var escuroNoSistema = window.matchMedia('(prefers-color-scheme: dark)');

                function estaEscuro() {
                    var escolhido = raiz.getAttribute('data-theme');
                    return escolhido ? escolhido === 'dark' : escuroNoSistema.matches;
                }

                /* O rótulo diz o que o clique FAZ, não em que modo você está.
                   Escreve só no <span>: o textContent do botão levaria o ícone
                   junto. O title é o que aparece com o menu recolhido. */
                function rotular() {
                    var escuro = estaEscuro();
                    var texto = escuro ? 'Modo claro' : 'Modo escuro';

                    Array.prototype.forEach.call(botoes, function (botao) {
                        var rotulo = botao.querySelector('.rotulo');
                        if (rotulo) { rotulo.textContent = texto; }
                        botao.setAttribute('title', texto);
                        botao.setAttribute('aria-pressed', escuro ? 'true' : 'false');
                    });
                }

                Array.prototype.forEach.call(botoes, function (botao) {
                    botao.addEventListener('click', function () {
                        var novo = estaEscuro() ? 'light' : 'dark';
                        raiz.setAttribute('data-theme', novo);
                        try { localStorage.setItem('tema', novo); } catch (erro) {}
                        rotular();
                    });
                });

                /* Mudou no sistema operacional e não há escolha explícita? Acompanha. */
                escuroNoSistema.addEventListener('change', function () {
                    if (!raiz.getAttribute('data-theme')) { rotular(); }
                });

                rotular();
            })();

            /* O menu tem DOIS jeitos de abrir, e eles não são a mesma coisa:

               - espiar: o mouse parou em cima. É temporário, não fica
                 guardado, e o painel abre POR CIMA do conteúdo.
               - fixar (clique no »): fica guardado e o conteúdo cede lugar.

               Quem está fixado ignora o espiar — senão sair com o mouse
               fecharia um menu que a pessoa mandou ficar aberto. */
            (function () {
                var barra = document.getElementById('barra-lateral');
                var botao = document.getElementById('botao-expandir');
                if (!barra || !botao) { return; }

                var raiz = document.documentElement;
                var rotulo = document.getElementById('rotulo-expandir');

                var ATRASO_PARA_ABRIR = 320;
                /* Fechar demora um pouco mais que abrir: atravessar o menu a
                   caminho de outra coisa não deve abrir nada, mas sair por um
                   instante (passar pela borda, mirar um item) não deve fechar. */
                var ATRASO_PARA_FECHAR = 240;

                var aAbrir = null;
                var aFechar = null;

                /* Só onde há ponteiro de verdade e o trilho é vertical. No
                   celular a barra é horizontal: não há gaveta para espiar. */
                var podeEspiar = window.matchMedia('(hover: hover) and (min-width: 56.01rem)');

                function fixado() {
                    return raiz.getAttribute('data-menu') === 'expandido';
                }

                function cancelar() {
                    clearTimeout(aAbrir);
                    clearTimeout(aFechar);
                }

                barra.addEventListener('mouseenter', function () {
                    cancelar();
                    if (!podeEspiar.matches || fixado()) { return; }
                    aAbrir = setTimeout(function () {
                        barra.classList.add('espiando');
                    }, ATRASO_PARA_ABRIR);
                });

                barra.addEventListener('mouseleave', function () {
                    cancelar();
                    aFechar = setTimeout(function () {
                        barra.classList.remove('espiando');
                    }, ATRASO_PARA_FECHAR);
                });

                function sincronizar() {
                    var aberto = fixado();
                    var texto = aberto ? 'Soltar o menu' : 'Fixar aberto';
                    if (rotulo) { rotulo.textContent = texto; }
                    botao.setAttribute('aria-expanded', aberto ? 'true' : 'false');
                    botao.setAttribute('aria-label', aberto ? 'Soltar o menu' : 'Fixar o menu aberto');
                    botao.setAttribute('title', aberto ? 'Soltar o menu' : 'Fixar o menu aberto');
                }

                botao.addEventListener('click', function () {
                    var aberto = fixado();
                    cancelar();

                    if (aberto) {
                        raiz.removeAttribute('data-menu');
                    } else {
                        raiz.setAttribute('data-menu', 'expandido');
                    }

                    /* Ao fixar, o espiar sai de cena: quem manda agora é o
                       estado guardado. Ao soltar com o mouse ainda em cima,
                       o painel continua aberto como espiada. */
                    barra.classList.toggle('espiando', aberto && barra.matches(':hover'));

                    try {
                        localStorage.setItem('menu', aberto ? 'recolhido' : 'expandido');
                    } catch (erro) {}

                    sincronizar();
                });

                sincronizar();
            })();

            /* A folha "Mais" do celular. <dialog> nativo resolve sozinho o
               que daria trabalho na mão: prende o foco dentro, fecha no
               Escape e deixa o resto da página inerte. Aqui sobra só abrir,
               fechar no toque fora e manter o aria-expanded honesto. */
            (function () {
                var botao = document.getElementById('abrir-mais');
                var folha = document.getElementById('folha-mais');
                if (!botao || !folha || typeof folha.showModal !== 'function') { return; }

                botao.addEventListener('click', function () {
                    folha.showModal();
                    botao.setAttribute('aria-expanded', 'true');
                });

                folha.addEventListener('close', function () {
                    botao.setAttribute('aria-expanded', 'false');
                });

                /* O <dialog> ocupa a tela toda e o visual fica no .folha-corpo;
                   um clique que cai fora do corpo é um clique no fundo. */
                folha.addEventListener('click', function (evento) {
                    if (!evento.target.closest('.folha-corpo')) { folha.close(); }
                });
            })();

            /* Toasts: fechar no botão, no fim do pavio e no arrasto.
               Não há setTimeout aqui de propósito. O cronômetro é a animação
               do pavio, e o fim dela é o que dispensa — assim o pause no hover
               (que é CSS) pausa a contagem de verdade, em vez de a barra parar
               enquanto um timer invisível continua correndo. */
            (function () {
                var pilha = document.querySelector('.toast-pilha');
                if (!pilha) { return; }

                var ARRASTO_MINIMO = 40;

                function dispensar(toast, paraOnde) {
                    if (toast.dataset.saindo) { return; }
                    toast.dataset.saindo = '1';
                    toast.classList.remove('arrastando');
                    toast.classList.add('saindo');
                    toast.style.setProperty('--toast-saida', paraOnde || '110%');

                    var tirar = function () {
                        if (toast.parentNode) { toast.parentNode.removeChild(toast); }
                        if (!pilha.children.length && pilha.parentNode) {
                            pilha.parentNode.removeChild(pilha);
                        }
                    };
                    toast.addEventListener('transitionend', tirar, { once: true });
                    /* transitionend não dispara se a transição for cortada — por
                       exemplo com o motion reduzido a zero no sistema. */
                    setTimeout(tirar, 400);
                }

                Array.prototype.forEach.call(pilha.querySelectorAll('.toast'), function (toast) {
                    var fechar = toast.querySelector('.toast-fechar');
                    if (fechar) {
                        fechar.addEventListener('click', function () { dispensar(toast); });
                    }

                    var pavio = toast.querySelector('.toast-fusivel');
                    if (pavio) {
                        pavio.addEventListener('animationend', function () { dispensar(toast); });
                    }

                    var inicio = null;

                    toast.addEventListener('pointerdown', function (evento) {
                        if (evento.target.closest('.toast-fechar')) { return; }
                        inicio = evento.clientX;
                        toast.classList.add('arrastando');
                        toast.setPointerCapture(evento.pointerId);
                    });

                    toast.addEventListener('pointermove', function (evento) {
                        if (inicio === null) { return; }
                        toast.style.transform = 'translateX(' + (evento.clientX - inicio) + 'px)';
                    });

                    function soltar(evento) {
                        if (inicio === null) { return; }
                        var andou = evento.clientX - inicio;
                        inicio = null;
                        toast.classList.remove('arrastando');
                        toast.style.transform = '';

                        if (Math.abs(andou) >= ARRASTO_MINIMO) {
                            dispensar(toast, andou < 0 ? '-110%' : '110%');
                        }
                    }

                    toast.addEventListener('pointerup', soltar);
                    toast.addEventListener('pointercancel', soltar);
                });
            })();

            /* Botão "Copiar" de um campo apontado por data-copiar.

               Três caminhos, e os três precisam existir. navigator.clipboard
               só funciona em contexto seguro (HTTPS ou localhost) — e, mesmo
               lá, pode ser recusada: testando aqui ela devolveu NotAllowedError
               porque a janela não tinha foco. Então a recusa cai no execCommand,
               e se nem ele colar, o campo fica selecionado e o botão diz o que
               fazer. O que não pode é o clique não produzir nada, que é
               exatamente o que acontecia quando a recusa era engolida calada. */
            (function () {
                var botoes = document.querySelectorAll('[data-copiar]');
                if (!botoes.length) { return; }

                Array.prototype.forEach.call(botoes, function (botao) {
                    var rotuloOriginal = botao.textContent;

                    function avisar(texto) {
                        botao.textContent = texto;
                        setTimeout(function () { botao.textContent = rotuloOriginal; }, 1800);
                    }

                    botao.addEventListener('click', function () {
                        var campo = document.querySelector(botao.getAttribute('data-copiar'));
                        if (!campo) { return; }

                        campo.focus();
                        campo.select();
                        campo.setSelectionRange(0, 99999);

                        function caminhoAntigo() {
                            try {
                                if (document.execCommand('copy')) {
                                    avisar('Copiado');
                                    return;
                                }
                            } catch (e) { /* cai no aviso abaixo */ }

                            // O texto já está selecionado; só falta o atalho.
                            avisar('Pressione Ctrl+C');
                        }

                        if (navigator.clipboard && window.isSecureContext) {
                            navigator.clipboard.writeText(campo.value).then(
                                function () { avisar('Copiado'); },
                                caminhoAntigo
                            );
                            return;
                        }

                        caminhoAntigo();
                    });
                });
            })();


            /* Depois de lançar um gasto o servidor manda de volta para
               #novo-gasto. O navegador rola até lá sozinho; o que falta é o
               cursor, para a próxima compra da mesma nota ser só digitar.

               Só com a âncora presente, nunca numa visita comum: dar foco a um
               campo de texto ao abrir a página escancara o teclado do celular
               por cima de tudo que a pessoa veio ler. */
            (function () {
                if (window.location.hash !== '#novo-gasto') { return; }

                var campo = document.querySelector('[data-foco-ao-voltar]');
                if (!campo) { return; }

                /* Dois quadros de espera, e eles são necessários.

                   Este script roda no fim do body, mas o navegador trata o
                   fragmento DEPOIS disso: ao navegar para uma âncora ele mexe
                   no foco por conta própria, e apagava o nosso. Focar na hora
                   dava foco nenhum — medido, não suposto. Esperar um quadro
                   deixa o navegador rolar e mexer no foco primeiro; o segundo
                   garante que já terminou.

                   preventScroll porque a página já está na âncora; um segundo
                   pulo por conta do foco só embaralharia a tela. */
                requestAnimationFrame(function () {
                    requestAnimationFrame(function () {
                        campo.focus({ preventScroll: true });
                    });
                });
            })();


            /* O "+" da barra do celular aponta para /dashboard#novo-gasto, e
               de outra tela o navegador resolve tudo sozinho.

               Estando JÁ no painel, não: clicar num link para a mesma URL com
               a mesma âncora não faz nada — nem rola, nem dispara o script
               acima. E é aí que o "+" mais serve, porque lançar a segunda
               compra é exatamente ficar no painel. Então, nesse caso, o
               trabalho é feito aqui. */
            (function () {
                var botao = document.querySelector('.barra-celular .lancar');
                if (!botao) { return; }

                botao.addEventListener('click', function (evento) {
                    var alvo = document.getElementById('novo-gasto');
                    if (!alvo || window.location.pathname !== '/dashboard') { return; }

                    evento.preventDefault();

                    alvo.scrollIntoView({
                        block: 'start',
                        behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches
                            ? 'auto'
                            : 'smooth'
                    });

                    /* O foco vai para o primeiro campo vazio: estando o
                       formulário já preenchido pela metade, mandar o cursor
                       para a Descrição apagaria o lugar onde a pessoa parou. */
                    var campos = alvo.querySelectorAll('input[name], select[name]');
                    for (var i = 0; i < campos.length; i++) {
                        if (campos[i].type !== 'hidden' && campos[i].value === '') {
                            campos[i].focus({ preventScroll: true });
                            return;
                        }
                    }
                });
            })();

            /* Confirmação de exclusão: o texto vem de data-confirmar, nunca de
               uma string de JavaScript escrita no HTML.

               A diferença não é de estilo. $e() é htmlspecialchars com
               ENT_QUOTES, então um apóstrofo no nome vira &#039;; dentro de
               onsubmit="…confirm('…&#039;…')" o HTML decodifica de volta para
               ' ANTES de o JavaScript ser compilado, e a string fecha no meio.
               O handler então nem compila, onsubmit vira null, e o formulário
               envia sem perguntar nada: "Pai's cartão" apagava no primeiro
               clique. Em data- há uma camada de decodificação só, e o valor
               chega ao JavaScript como texto, não como código.

               Fica no submit do formulário, e não no click do botão: Enter
               dentro do formulário também envia, e no onclick isso passava
               reto por cima da confirmação. */
            (function () {
                document.addEventListener('submit', function (evento) {
                    var form = evento.target.closest('form[data-confirmar]');

                    if (form && !window.confirm(form.dataset.confirmar)) {
                        evento.preventDefault();
                    }
                });
            })();


            /* ------------------------------------------------ aviso de cookies
               Hoje o site não tem cookie não essencial nenhum, então nem
               "Aceitar" nem "Rejeitar" mudam o que é carregado -- e a Política
               de Cookies diz isso com todas as letras, em vez de insinuar um
               rastreamento que não existe.

               O que a escolha faz é ficar guardada. `window.cookiesNaoEssenciais`
               existe para que, no dia em que algo não essencial entrar, o código
               que o carregar seja OBRIGADO a perguntar antes -- em vez de alguém
               acrescentar um script e esquecer que havia um aviso na tela. */
            (function () {
                var CHAVE = 'cookies';

                function ler() {
                    try { return localStorage.getItem(CHAVE); } catch (e) { return null; }
                }

                window.cookiesNaoEssenciais = function () { return ler() === 'aceitar'; };

                var aviso = document.getElementById('aviso-cookies');
                if (!aviso) { return; }

                /* Sem resposta guardada, mostra. Se o localStorage estiver
                   bloqueado, gravar vai falhar e o aviso voltaria a cada página:
                   nesse caso é melhor não mostrar do que mostrar para sempre. */
                var podeGravar = true;
                try {
                    localStorage.setItem(CHAVE + '-teste', '1');
                    localStorage.removeItem(CHAVE + '-teste');
                } catch (e) { podeGravar = false; }

                if (ler() === null && podeGravar) { aviso.hidden = false; }

                aviso.addEventListener('click', function (evento) {
                    var botao = evento.target.closest('[data-cookies]');
                    if (!botao) { return; }
                    try { localStorage.setItem(CHAVE, botao.dataset.cookies); } catch (e) { /* segue */ }
                    aviso.hidden = true;
                });
            })();

        </script>
<?php
    /* Em arquivo, e nao aqui dentro, porque o guia e a unica parte do site que
       a maioria das visitas nunca usa: assim ele e baixado uma vez e fica em
       cache, em vez de viajar junto com o HTML de toda pagina.
       O ?v= e a data do arquivo: sem isso, corrigir um texto do guia nao
       chegaria em quem ja tem a versao antiga guardada. */
    $guiaJs = \dirname(__DIR__, 3) . '/public/js/guia.js';
    $guiaVersao = \is_file($guiaJs) ? (string) \filemtime($guiaJs) : '0';
?>
        <script src="/js/guia.js?v=<?= $guiaVersao ?>" defer></script>
    </body></html>