/* ==========================================================
   Passo a passo guiado, em JavaScript puro.
   Escurece a tela, destaca uma parte por vez e explica.

   Adaptado do guia que o lab-capal usa. O que veio de lá e vale repetir:

   - Passo cujo elemento NÃO está na tela é pulado, em vez de apontar para o
     vazio. É o que faz um roteiro só servir para a conta recém-criada (sem
     cartão, sem gasto, sem gráfico) e para a conta cheia.
   - `quando` escolhe o roteiro pelo que está na tela, então a mesma rota pode
     ter roteiros diferentes conforme o estado.
   - O auto-abrir da primeira visita só marca "visto" se a gravação der certo.
     Com localStorage bloqueado, abrir sempre seria pior que não abrir.

   O que NÃO veio: o encadeamento entre telas. Lá existe porque a leitura de
   equipamentos é uma fila de páginas; aqui nenhuma tela continua na outra.

   Para mudar os textos, mexa em ROTEIROS. Vale a primeira linha cuja rota é a
   atual e cujo elemento de `quando` existe.
   ========================================================== */
(function () {
    'use strict';

    var VISTO = 'guia-visto';

    var ROTEIROS = [
        /* Conta recém-criada. Vem antes do roteiro geral porque `quando` vale a
           PRIMEIRA linha que casa, e aqui a tela não mostra saldo nenhum: mostra
           um convite. Falar de "o que sobrou" para quem ainda não lançou nada
           seria descrever uma tela que a pessoa não está vendo. */
        { rota: '/dashboard', quando: '.saldo-card.vazio-convite', passos: [
            ['.saldo-card.vazio-convite', 'Comece pela renda',
             'Diga quanto você recebe por mês. É a partir dela que o site calcula o que sobra.'],
            ['#novo-gasto', 'Depois, os gastos',
             'Cada gasto tem categoria, descrição, valor e data. Os gráficos e os totais aparecem a partir do primeiro.'],
            ['.sidebar-nav', 'O menu',
             'Cartões, categorias, despesas fixas e importação de fatura. Passe o mouse para ele abrir com os nomes.'],
            ['.barra-celular', 'O menu',
             'Esta barra está em todas as telas. O "+" no meio lança um gasto de qualquer lugar, e em "Mais" fica este passo a passo.'],
            ['[data-guia]', 'Este botão',
             'Cada tela tem o seu passo a passo. Clique aqui quando ficar em dúvida.']
        ] },

        { rota: '/dashboard', quando: '.saldo-card', passos: [
            ['.saldo-card', 'O mês de relance',
             'Renda, gastos e o que sobrou. É o número que você vem conferir.'],
            ['#novo-gasto', 'Lançar um gasto',
             'Categoria, descrição, valor e data. A categoria do último lançamento já vem escolhida.'],
            ['.mes-nav', 'Trocar de mês',
             'As setas abrem meses passados. O endereço muda junto, então dá para guardar o link.'],
            ['.graficos', 'Para onde o dinheiro foi',
             'Gasto por categoria e a evolução dos últimos meses. Abaixo de cada gráfico há "Ver os números", com a mesma informação em tabela.'],
            ['.por-cartao', 'Gasto por cartão',
             'Quanto saiu em cada cartão. A faixa "Sem cartão" é o que foi digitado à mão, para a conta fechar com o total.'],
            ['.tabelas-lista', 'Os lançamentos',
             'Gastos fixos e variáveis do mês. Dá para editar e apagar por aqui.'],
            ['.sidebar-nav', 'O menu',
             'Cartões, categorias, despesas fixas e importação de fatura. Passe o mouse para ele abrir com os nomes.'],
            ['.barra-celular', 'O menu',
             'Esta barra está em todas as telas. O "+" no meio lança um gasto de qualquer lugar, e em "Mais" fica este passo a passo.'],
            ['[data-guia]', 'Este botão',
             'Ficou perdido em alguma tela? Clique aqui e ela se explica.']
        ] },

        /* Não há roteiro para /historico: aquela tela abre com dois parágrafos
           que já explicam o retrato mensal e a reabertura. Um passo a passo por
           cima diria o mesmo com outras palavras, e tour que repete a página
           ensina a pessoa a fechar o próximo. */
        { rota: '/cartoes', quando: '.form-card', passos: [
            ['.form-card select[name="competencia"]', 'Com qual salário você paga',
             'Pode mudar depois: a regra nova vale para as próximas faturas, e o que já foi importado continua no mês em que entrou.'],
            ['.tabela-card', 'Seus cartões',
             'Quando cada fatura fecha e quantos dias faltam. O painel avisa três dias antes.']
        ] },

        { rota: '/importar', quando: 'input[type="file"]', passos: [
            ['input[type="file"]', 'O arquivo',
             'O CSV que o banco exporta, ou a fatura do cartão em PDF. O arquivo é lido e descartado: não fica guardado.'],
            ['select[name="cartao_id"]', 'De qual cartão',
             'Dizendo o cartão, o mês da fatura já vem certo pela regra dele. Sem isso, o mês é adivinhado pelas datas do arquivo.'],
            ['[data-guia]', 'Nada entra sem você ver',
             'Depois de analisar, o site mostra linha por linha o que vai lançar, e só grava quando você confirmar.']
        ] },

        { rota: '/importar', quando: 'select[name="mes_competencia"]', passos: [
            ['select[name="mes_competencia"]', 'Em que mês tudo isso conta',
             'A fatura inteira conta num mês só — é o salário que paga ela. O dia de cada compra continua guardado.'],
            ['.tabela-card', 'Confira antes de gravar',
             'Escolha a categoria de cada linha. O que já foi lançado antes aparece marcado e não entra duas vezes.'],
            ['.acoes-do-rodape', 'Confirmar',
             'Só aqui os lançamentos são gravados.']
        ] },

        { rota: '/categorias', quando: '.form-card', passos: [
            ['.form-card', 'Criar uma categoria',
             'É ela que dá nome aos gastos e colore o gráfico do painel.'],
            ['.form-card select[name="tipo"]', 'Fixa ou variável',
             'Despesa fixa se repete todo mês sozinha. Gasto variável é o do dia a dia.'],
            ['.tabela-card', 'Arquivar em vez de excluir',
             'Categoria com lançamento não pode ser apagada, senão o histórico mudaria. Arquivar tira ela dos formulários e preserva o passado.']
        ] }
    ];

    var rota = location.pathname.replace(/\/+$/, '') || '/';
    var roteiro = ROTEIROS.filter(function (r) {
        return [].concat(r.rota).indexOf(rota) >= 0 && document.querySelector(r.quando);
    })[0];

    var passos = [], atual = 0, dlg, foco, caixa, voltarPara;

    /* O primeiro que ESTÁ na tela, não o primeiro do HTML: há elementos que
       existem duas vezes, um para o desktop e outro para o celular, e pegar o
       primeiro do DOM pularia o passo no aparelho errado. */
    function visivel(seletor) {
        var achados = document.querySelectorAll(seletor);
        for (var i = 0; i < achados.length; i++) {
            if (achados[i].getClientRects().length) { return achados[i]; }
        }
        return null;
    }

    function ler(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
    function gravar(k, v) { try { localStorage.setItem(k, v); return true; } catch (e) { return false; } }

    function criar() {
        dlg = document.createElement('dialog');
        dlg.className = 'guia';
        dlg.setAttribute('aria-labelledby', 'guia-titulo');
        dlg.setAttribute('aria-describedby', 'guia-texto');
        dlg.innerHTML =
            '<div class="guia-foco"></div>' +
            '<div class="guia-caixa">' +
                '<h2 id="guia-titulo"></h2><p id="guia-texto"></p>' +
                '<div class="guia-pe">' +
                    '<span class="guia-conta"></span>' +
                    '<button type="button" class="secundario" data-antes></button>' +
                    '<button type="button" data-depois></button>' +
                '</div>' +
            '</div>';
        foco = dlg.querySelector('.guia-foco');
        caixa = dlg.querySelector('.guia-caixa');
        document.body.appendChild(dlg);

        dlg.querySelector('[data-depois]').addEventListener('click', function () {
            if (atual + 1 < passos.length) { ir(atual + 1); } else { dlg.close(); }
        });
        dlg.querySelector('[data-antes]').addEventListener('click', function () {
            if (atual) { ir(atual - 1); } else { dlg.close(); }
        });
        dlg.addEventListener('keydown', function (ev) {
            if (ev.key === 'ArrowRight' && atual + 1 < passos.length) { ir(atual + 1); }
            if (ev.key === 'ArrowLeft' && atual) { ir(atual - 1); }
        });
        dlg.addEventListener('close', function () {
            removeEventListener('scroll', posicionar);
            removeEventListener('resize', posicionar);
            // Devolve o foco a quem abriu: sem isto o teclado volta para o topo
            // da página e a pessoa perde o lugar.
            if (voltarPara && voltarPara.focus) { voltarPara.focus({ preventScroll: true }); }
        });
    }

    function ir(i) {
        atual = i;
        var passo = passos[i], alvo = passo[0], alto = alvo.offsetHeight > innerHeight * 0.6;

        dlg.querySelector('#guia-titulo').textContent = passo[1];
        dlg.querySelector('#guia-texto').textContent = passo[2];
        dlg.querySelector('.guia-conta').textContent = (i + 1) + ' de ' + passos.length;
        dlg.querySelector('[data-antes]').textContent = i ? 'Voltar' : 'Sair';
        dlg.querySelector('[data-depois]').textContent = i + 1 === passos.length ? 'Entendi' : 'Próximo';

        alvo.scrollIntoView({ block: alto ? 'start' : 'center' });
        if (alto) { scrollBy(0, -90); } // elemento alto encostaria no topo da tela
        posicionar();
        dlg.querySelector('[data-depois]').focus({ preventScroll: true });
    }

    /* O holofote é um retângulo com sombra de 200vmax: o escuro é a sombra, e o
       buraco é o próprio retângulo. Sai mais barato que recortar uma máscara. */
    function posicionar() {
        var r = passos[atual][0].getBoundingClientRect();
        var folga = 8, altura = caixa.offsetHeight, largura = caixa.offsetWidth;

        foco.style.left = (r.left - folga) + 'px';
        foco.style.top = (r.top - folga) + 'px';
        foco.style.width = (r.width + 2 * folga) + 'px';
        foco.style.height = (r.height + 2 * folga) + 'px';

        var y = r.bottom + folga + 12;                              // embaixo do alvo
        if (y + altura > innerHeight - 12) { y = r.top - folga - 12 - altura; }  // não coube: acima
        if (y < 12) { y = innerHeight - altura - 12; }               // nem acima: no pé da tela
        caixa.style.top = y + 'px';
        caixa.style.left = Math.max(16, Math.min(r.left, innerWidth - largura - 16)) + 'px';
    }

    function abrir() {
        if (!roteiro || document.querySelector('dialog[open]')) { return; }

        // Resolve os seletores AGORA, não no carregamento: a folha do celular e
        // os <details> mudam o que está na tela depois que a página montou.
        passos = roteiro.passos
            .map(function (p) { return [visivel(p[0]), p[1], p[2]]; })
            .filter(function (p) { return p[0]; });

        if (!passos.length) { return; }
        if (!dlg) { criar(); }

        voltarPara = document.activeElement;
        gravar(VISTO, '1');
        dlg.showModal();
        addEventListener('scroll', posicionar, { passive: true });
        addEventListener('resize', posicionar);
        ir(0);
    }

    // O botão existe no HTML escondido: quem o mostra é esta linha, e só nas
    // telas que têm roteiro. Botão que abre nada é pior que botão nenhum.
    var botoes = document.querySelectorAll('[data-guia]');
    if (roteiro) {
        Array.prototype.forEach.call(botoes, function (b) {
            b.hidden = false;
            b.addEventListener('click', function () {
                var folha = document.getElementById('folha-mais');
                if (folha && folha.open) { folha.close(); } // o do celular mora dentro dela
                abrir();
            });
        });
    }

    function iniciar() {
        if (!roteiro) { return; }

        var url = new URL(location.href), pedido = url.searchParams.has('guia');
        if (pedido) {
            url.searchParams.delete('guia');
            history.replaceState(null, '', url.pathname + url.search);
        }

        // Primeira visita neste navegador: só no painel, e só se der para
        // lembrar que já foi visto — senão abriria em toda visita.
        if (!pedido && rota === '/dashboard' && ler(VISTO) === null && gravar(VISTO, '1')) {
            pedido = true;
        }
        if (pedido) { setTimeout(abrir, 350); }
    }

    if (document.readyState === 'complete') { iniciar(); } else { addEventListener('load', iniciar); }
})();
