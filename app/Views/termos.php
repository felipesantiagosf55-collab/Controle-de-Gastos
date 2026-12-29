<?php
$title = 'Termos de Uso';
require __DIR__ . '/partials/header.php';

use App\Core\Termos;

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<main class="container legal">
    <h1>Termos de Uso</h1>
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

    <h2>O que este site é</h2>
    <p>
        Uma ferramenta para você anotar e acompanhar os próprios gastos. Ele soma,
        separa por categoria e compara meses. <strong>Não é banco, não é instituição
        financeira e não movimenta dinheiro</strong> — nada do que você registra aqui
        tem efeito sobre nenhuma conta real sua.
    </p>

    <h2>A sua conta</h2>
    <ul>
        <li>Você precisa ter 18 anos ou mais, ou autorização de quem responde por você.</li>
        <li>Os dados do cadastro devem ser verdadeiros. E-mail errado significa conta
            sem recuperação.</li>
        <li>A senha é sua responsabilidade. Não a compartilhe: tudo que for feito com
            ela será tratado como feito por você.</li>
        <li>Uma conta por pessoa.</li>
    </ul>

    <h2>O que você não pode fazer</h2>
    <ul>
        <li>Tentar entrar em conta que não é sua, ou contornar o bloqueio por tentativas.</li>
        <li>Enviar arquivo que não seja extrato ou fatura sua, ou foto que não tenha
            direito de usar.</li>
        <li>Sobrecarregar o serviço de propósito, raspar conteúdo em massa ou explorar
            falhas em vez de comunicá-las.</li>
        <li>Usar o site para atividade ilícita.</li>
    </ul>
    <p>
        Descumprir estas regras pode levar à suspensão ou ao encerramento da conta.
    </p>

    <h2>Os seus números são seus</h2>
    <p>
        Tudo que você lança aqui continua seu. O site não reivindica propriedade sobre
        os seus dados e não os usa para outra finalidade que não seja mostrá-los de
        volta a você. Você pode levá-los embora a qualquer momento em
        <a href="/exportar">Exportar</a>.
    </p>

    <h2>O código e a marca</h2>
    <p>
        O programa, o nome e a aparência do site pertencem a quem o desenvolveu.
        Nada aqui transfere esses direitos a você. Se o código for publicado sob
        licença de software livre, valem os termos daquela licença para o código —
        não para os dados de outras pessoas.
    </p>

    <h2>Limitação de responsabilidade</h2>
    <p>
        O serviço é oferecido <strong>no estado em que se encontra</strong>, sem
        garantia de funcionamento ininterrupto nem de ausência de erro.
    </p>
    <p>
        <strong>Confira antes de decidir.</strong> Os totais, gráficos e avisos de
        fatura são calculados a partir do que você digitou ou importou. Um valor
        digitado errado, uma categoria trocada ou uma fatura importada em duplicidade
        produzem um número errado — e o número continuará errado até você corrigi-lo.
        Nada aqui é aconselhamento financeiro, contábil ou de investimento, e decisão
        tomada com base nestas telas é sua.
    </p>
    <p>
        O site não responde por perda de dados decorrente de falha do provedor de
        hospedagem, por acesso obtido com a sua senha, nem por uso indevido do link
        de calendário que você mesmo gerou e divulgou.
    </p>

    <h2>Interrupção e encerramento</h2>
    <p>
        Você pode encerrar a sua conta quando quiser, em <a href="/perfil">Perfil</a>;
        a exclusão é imediata e apaga os seus dados. O serviço pode ser suspenso ou
        descontinuado — havendo aviso prévio possível, ele será dado com antecedência
        razoável para que você exporte o que é seu.
    </p>

    <h2>Mudanças nestes termos</h2>
    <p>
        Alteração relevante sobe a versão deste documento, e o aceite é pedido
        novamente no próximo acesso. Continuar usando o site depois disso significa
        concordar com a versão nova.
    </p>

    <h2>Lei aplicável e foro</h2>
    <p>
        Aplica-se a lei brasileira, em especial a Lei nº 13.709/2018 (LGPD), a Lei
        nº 12.965/2014 (Marco Civil da Internet) e, no que couber, a Lei nº 8.078/1990
        (Código de Defesa do Consumidor).
    </p>
<?php if (Termos::foro() !== ''): ?>
    <p>
        Fica eleito o foro da comarca de <?= $e(Termos::foro()) ?> para dirimir
        controvérsias, sem prejuízo do direito do consumidor de demandar no foro
        do seu domicílio.
    </p>
<?php else: ?>
    <p class="nota">
        O foro de eleição ainda não foi definido. Até lá, vale a regra legal: o
        consumidor pode demandar no foro do seu próprio domicílio.
    </p>
<?php endif; ?>

    <p class="legal-fim">
        <a href="/privacidade">Política de Privacidade</a> ·
        <a href="/termos">Termos de Uso</a> ·
        <a href="/cookies">Política de Cookies</a>
    </p>
</main>
<?php require __DIR__ . '/partials/footer.php'; ?>
