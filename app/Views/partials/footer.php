<?php if (!empty($_SESSION['user_id'])): ?>
                </div>
            </div>
        <?php endif; ?>
        <script>
            (function () {
                var botao = document.getElementById('botao-tema');
                if (!botao) { return; }

                var raiz = document.documentElement;
                var escuroNoSistema = window.matchMedia('(prefers-color-scheme: dark)');

                function estaEscuro() {
                    var escolhido = raiz.getAttribute('data-theme');
                    return escolhido ? escolhido === 'dark' : escuroNoSistema.matches;
                }

                /* O rótulo diz o que o clique FAZ, não em que modo você está.
                   Escreve só no <span>: o textContent do botão levaria o ícone
                   junto. O title é o que aparece com o menu recolhido. */
                var rotulo = document.getElementById('rotulo-tema');

                function rotular() {
                    var escuro = estaEscuro();
                    var texto = escuro ? 'Modo claro' : 'Modo escuro';
                    if (rotulo) { rotulo.textContent = texto; }
                    botao.setAttribute('title', texto);
                    botao.setAttribute('aria-pressed', escuro ? 'true' : 'false');
                }

                botao.addEventListener('click', function () {
                    var novo = estaEscuro() ? 'light' : 'dark';
                    raiz.setAttribute('data-theme', novo);
                    try { localStorage.setItem('tema', novo); } catch (erro) {}
                    rotular();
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
        </script>
    </body></html>