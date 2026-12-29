<?php
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$nomeUsuario = (string)($_SESSION['user_name'] ?? '');
$fotoUsuario = $_SESSION['user_foto'] ?? null;
$caminhoAtual = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

/**
 * Ícones escritos à mão, inline.
 *
 * O app roda offline no XAMPP e não tem etapa de build: biblioteca por CDN
 * quebraria sem internet, e uma fonte de ícones seria um pacote inteiro para
 * oito glifos. Inline eles herdam `currentColor` e acompanham o tema sozinhos.
 *
 * Todos no mesmo gabarito: 24×24, traço 1.6, pontas arredondadas.
 */
$icones = [
    // Fatia de pizza: a visão do mês fechado em partes.
    '/dashboard' => '<circle cx="12" cy="12" r="9"/><path d="M12 3v9h9"/>',
    // Prancheta: o registro do que já passou.
    '/historico' => '<path d="M9 4H7a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2h-2"/><rect x="9" y="2.5" width="6" height="3.5" rx="1"/><path d="M9 12h6M9 16h4"/>',
    // Calendário: a despesa que volta todo mês, sempre no mesmo dia.
    '/despesas-fixas' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4M16 3v4M3 10h18"/>',
    // Seta entrando: dinheiro que chega.
    '/renda' => '<path d="M12 3v10M8.5 9.5 12 13l3.5-3.5"/><path d="M4 16v3a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-3"/>',
    // Etiqueta: o rótulo que se pendura no gasto.
    '/categorias' => '<path d="M3 11.9V4.5a1.5 1.5 0 0 1 1.5-1.5h7.4a2 2 0 0 1 1.4.6l7.1 7.1a2 2 0 0 1 0 2.8l-6.9 6.9a2 2 0 0 1-2.8 0L3.6 13.3a2 2 0 0 1-.6-1.4Z"/><circle cx="7.5" cy="7.5" r="1.4"/>',
    // Retângulo com tarja: o cartão visto de frente.
    '/cartoes' => '<rect x="2.5" y="5" width="19" height="14" rx="2.5"/><path d="M2.5 9.5h19"/><path d="M6 14.5h3.5"/>',
    // Folha com seta para dentro: o arquivo que entra. Não repete a seta
    // de /renda, que num trilho só de ícones viraria o mesmo desenho.
    '/importar' => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8Z"/><path d="M14 3v5h5"/><path d="M12 11.5v5M9.8 14.3l2.2 2.2 2.2-2.2"/>',
    '/exportar' => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8Z"/><path d="M14 3v5h5"/><path d="M12 17v-5.5M9.8 13.7 12 11.5l2.2 2.2"/>',
    // Pessoa: só aparece quando não há foto.
    '/perfil' => '<circle cx="12" cy="8.5" r="3.8"/><path d="M4.5 20.5c0-4 3.4-6.5 7.5-6.5s7.5 2.5 7.5 6.5"/>',
];

$iconeGuia = '<circle cx="6" cy="19" r="2"/><circle cx="18" cy="5" r="2"/>'
    . '<path d="M8 19h6a4 4 0 0 0 0-8H10a4 4 0 0 1 0-8h6"/>';
$iconeTema = '<circle cx="12" cy="12" r="9"/><path d="M12 3a9 9 0 0 1 0 18Z" fill="currentColor" stroke="none"/>';
$iconeSair = '<path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3"/><path d="m10 16 4-4-4-4M14 12H3"/>';

// Três camadas, por função: o que se consulta, o que se configura e a conta.
$grupos = [
    [
        '/dashboard' => 'Este mês',
        '/historico' => 'Histórico',
    ],
    [
        '/despesas-fixas' => 'Despesas fixas',
        '/renda' => 'Renda',
        '/categorias' => 'Categorias',
        '/cartoes' => 'Cartões',
        '/importar' => 'Importar',
        '/exportar' => 'Exportar',
    ],
    [
        '/perfil' => 'Perfil',
    ],
];

/** Envolve o traçado no SVG padrão, para não repetir os atributos oito vezes. */
$svg = static fn (string $tracado): string =>
    '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"'
    . ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
    . $tracado . '</svg>';
?>
<aside class="sidebar" id="barra-lateral">
  <div class="trilho">
    <a class="avatar" href="/perfil" title="Ver o seu perfil">
        <?php if ($fotoUsuario): ?>
            <img src="<?= $e($fotoUsuario) ?>" alt="">
        <?php else: ?>
            <span aria-hidden="true"><?= $e(mb_strtoupper(mb_substr($nomeUsuario, 0, 1))) ?></span>
        <?php endif; ?>
    </a>

    <p class="trilho-nome"><?= $e($nomeUsuario) ?></p>

    <nav class="sidebar-nav" aria-label="Menu principal">
        <?php foreach ($grupos as $links): ?>
            <div class="sidebar-grupo">
                <?php foreach ($links as $href => $rotulo): ?>
                    <?php $aqui = $caminhoAtual === $href; ?>
                    <a href="<?= $e($href) ?>" title="<?= $e($rotulo) ?>"
                       <?= $aqui ? 'class="ativo" aria-current="page"' : '' ?>>
                        <?php /* O rosto já está no topo; aqui o glifo basta. */ ?>
                        <span class="icone"><?= $svg($icones[$href]) ?></span>
                        <span class="rotulo"><?= $e($rotulo) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    </nav>

    <div class="rodape-lateral">
        <?php /* Sem JS nada disso funciona, então só existe se houver JS. */ ?>
        <noscript><style>.expandir { display: none; }</style></noscript>
        <button type="button" class="expandir" id="botao-expandir"
                aria-expanded="false" aria-controls="barra-lateral"
                aria-label="Fixar o menu aberto" title="Fixar o menu aberto">
            <span class="icone"><?= $svg('<path d="m7 6 6 6-6 6M13 6l6 6-6 6"/>') ?></span>
            <span class="rotulo" id="rotulo-expandir">Fixar aberto</span>
        </button>


        <?php /* Escondido ate o guia.js achar um roteiro para esta tela:
                 botao que nao abre nada e pior que botao nenhum. */ ?>
        <button type="button" class="guia-abrir" data-guia hidden title="Passo a passo">
            <span class="icone"><?= $svg($iconeGuia) ?></span>
            <span class="rotulo">Passo a passo</span>
        </button>

        <noscript><style>.tema { display: none; }</style></noscript>
        <?php /* Sem id: o script acha os dois botões de tema pela classe. */ ?>
        <button type="button" class="tema" aria-pressed="false" title="Modo escuro">
            <span class="icone"><?= $svg($iconeTema) ?></span>
            <span class="rotulo">Modo escuro</span>
        </button>

        <a class="sair" href="/logout" title="Sair">
            <span class="icone"><?= $svg($iconeSair) ?></span>
            <span class="rotulo">Sair</span>
        </a>
    </div>
  </div>
</aside>

<?php
/* ---------------------------------------------------------------- celular
   A barra de cima virava três fileiras de ícones no celular: dez destinos
   não cabem numa linha, e o alto da tela é justamente onde o polegar não
   chega. Aqui embaixo são quatro alvos largos, e o resto mora na folha.

   Markup separado, e não a mesma barra reestilizada: a estrutura é outra
   (quatro + folha, não dez em fila). Só uma das duas existe por vez —
   display: none tira a outra também do leitor de tela. */
$principais = [
    '/dashboard' => 'Este mês',
    '/historico' => 'Histórico',
    '/cartoes'   => 'Cartões',
];
$naFolha = ['/despesas-fixas', '/renda', '/categorias', '/importar', '/exportar', '/perfil'];

// Os nomes já estão em $grupos, repartidos por camada; aqui vale a busca direta.
$rotulos = array_merge(...$grupos);
$estouNaFolha = in_array($caminhoAtual, $naFolha, true);
$iconeMais = '<circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/>';
$iconeLancar = '<path d="M12 5v14M5 12h14"/>';
?>
<?php
/**
 * O "+" fica no meio da barra, não na ponta: é o alcance natural do polegar,
 * e lançar é de longe o que mais se faz aqui.
 *
 * Ele não é um destino como os outros quatro — é uma ação. Sem cor de
 * destaque para gastar (a paleta é tinta sobre papel, e as cores --c-* são
 * identidade de categoria), a diferença se faz pelo TIPO de marca: o item
 * atual é um bloco sólido ("você está aqui"), o "+" é um anel vazado
 * ("isto faz algo"). E o rótulo é um verbo entre substantivos.
 */
?>
<nav class="barra-celular" aria-label="Menu do celular">
    <?php $posicao = 0; ?>
    <?php foreach ($principais as $href => $rotulo): ?>
        <?php $aqui = $caminhoAtual === $href; ?>
        <a href="<?= $e($href) ?>"<?= $aqui ? ' class="ativo" aria-current="page"' : '' ?>>
            <span class="icone"><?= $svg($icones[$href]) ?></span>
            <span class="rotulo-celular"><?= $e($rotulo) ?></span>
        </a>
        <?php if (++$posicao === 2): ?>
            <a class="lancar" href="/dashboard#novo-gasto" title="Lançar um gasto">
                <span class="icone"><?= $svg($iconeLancar) ?></span>
                <span class="rotulo-celular">Lançar</span>
            </a>
        <?php endif; ?>
    <?php endforeach; ?>

    <button type="button" id="abrir-mais"<?= $estouNaFolha ? ' class="ativo"' : '' ?>
            aria-haspopup="dialog" aria-expanded="false">
        <span class="icone"><?= $svg($iconeMais) ?></span>
        <span class="rotulo-celular">Mais</span>
    </button>
</nav>

<dialog class="folha-mais" id="folha-mais" aria-label="Mais opções">
    <div class="folha-corpo">
        <div class="folha-alca" aria-hidden="true"></div>

        <div class="folha-itens">
            <?php foreach ($naFolha as $href): ?>
                <?php $aqui = $caminhoAtual === $href; ?>
                <a href="<?= $e($href) ?>"<?= $aqui ? ' class="ativo" aria-current="page"' : '' ?>>
                    <span class="icone"><?= $svg($icones[$href]) ?></span>
                    <span><?= $e($rotulos[$href] ?? $href) ?></span>
                </a>
            <?php endforeach; ?>
        </div>

        <div class="folha-rodape">
            <button type="button" class="guia-abrir" data-guia hidden>
                <span class="icone"><?= $svg($iconeGuia) ?></span>
                <span class="rotulo">Passo a passo</span>
            </button>

            <noscript><style>.folha-rodape .tema { display: none; }</style></noscript>
            <button type="button" class="tema" aria-pressed="false" title="Modo escuro">
                <span class="icone"><?= $svg($iconeTema) ?></span>
                <span class="rotulo">Modo escuro</span>
            </button>

            <a class="sair" href="/logout">
                <span class="icone"><?= $svg($iconeSair) ?></span>
                <span class="rotulo">Sair</span>
            </a>
        </div>
    </div>
</dialog>
