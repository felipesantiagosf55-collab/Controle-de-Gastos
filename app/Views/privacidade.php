<?php
$title = 'Política de Privacidade';
require __DIR__ . '/partials/header.php';

use App\Core\Termos;

$e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<main class="container legal">
    <h1>Política de Privacidade</h1>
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
        Este site guarda o seu dinheiro em forma de números: quanto entra, quanto
        sai e em quê. É informação sensível no sentido comum da palavra, ainda que
        não seja "dado sensível" na definição do artigo 5º, II da LGPD. Esta página
        diz o que é guardado, por quê, por quanto tempo e o que você pode exigir.
    </p>

    <h2>O que é coletado</h2>

    <p>Só o que você digita, mais duas coisas que o sistema registra sozinho.</p>

    <h3>Porque você informou</h3>
    <ul>
        <li><strong>Nome e e-mail</strong> — para identificar a conta e você entrar nela.</li>
        <li><strong>Senha</strong> — guardada como hash, pela função <code>password_hash</code>
            do PHP. Ninguém, nem quem administra o site, consegue ler a sua senha.</li>
        <li><strong>Foto de perfil</strong> — opcional. Fica em arquivo no servidor.</li>
        <li><strong>Lançamentos</strong> — descrição, valor, data e categoria de cada gasto
            ou receita, e a data da compra quando ela vem de uma fatura importada.</li>
        <li><strong>Renda</strong> — o valor e desde quando vale.</li>
        <li><strong>Despesas fixas</strong> — descrição, valor e dia de vencimento.</li>
        <li><strong>Cartões</strong> — o apelido que você dá, o dia em que a fatura fecha e
            o dia em que vence. <em>Não</em> é pedido número de cartão, bandeira,
            CVV ou limite, e não há onde guardá-los.</li>
    </ul>

    <h3>Porque o sistema registrou</h3>
    <ul>
        <li><strong>Endereço IP e contagem de erros de senha</strong> — para bloquear
            tentativa de adivinhação. Apagados 7 dias depois da última tentativa.</li>
        <li><strong>Data do último acesso</strong> — mostrada a você na sua própria conta.</li>
        <li><strong>Registro de aceite destes documentos</strong> — e-mail, data, hora,
            versão aceita e IP. A LGPD põe no site o ônus de provar que você consentiu
            (artigo 8º, §1º), e é só para isso que este registro existe.</li>
    </ul>

    <h2>O que NÃO é coletado</h2>
    <p>
        Não há analytics, pixel, mapa de calor nem rede de anúncios. Nenhum script
        de terceiro é carregado: as fontes são servidas pelo próprio site. O que você
        faz aqui não é enviado a ninguém, porque não há a quem enviar.
    </p>

    <h2>Para que serve</h2>
    <p>
        Para prestar o serviço que você pediu ao criar a conta: somar, separar por
        categoria, comparar meses e avisar quando a fatura fecha. A base legal é a
        execução do contrato entre você e o site (artigo 7º, V), e para o registro
        de aceite e o bloqueio por tentativas, o cumprimento de obrigação legal e o
        legítimo interesse em manter a conta segura (artigo 7º, II e IX).
    </p>
    <p>
        Seus dados não são vendidos, alugados, cedidos nem usados para publicidade.
    </p>

    <h2>Onde ficam, e quem alcança</h2>
    <p>
        Num banco de dados no servidor onde o site está hospedado. Três pontos
        merecem ser ditos com todas as letras:
    </p>
    <ul>
        <li>
            <strong>Quem administra o servidor pode ler o banco.</strong> Os seus
            lançamentos não são criptografados em repouso — a senha é, mas o resto
            não. Isso vale para qualquer sistema deste tipo, e é melhor você saber.
        </li>
        <li>
            <strong>O site gera um backup periódico</strong> com os dados de todas as
            contas — nome, e-mail e lançamentos — num arquivo JSON legível, guardado
            no servidor fora da pasta pública e protegido por token. Ele existe para
            que nada se perca, e é por ele que uma falha de servidor não apaga meses
            de registro.
        </li>
        <li>
            <strong>Se você gerar o link de calendário</strong> em Perfil, aquele
            endereço mostra os apelidos dos seus cartões e as datas de fatura a quem
            tiver o link, sem pedir senha — é assim que um aplicativo de calendário
            consegue ler. O link é longo e aleatório, mas quem o tiver, entra. Você
            pode revogá-lo a qualquer momento na mesma tela, e o endereço antigo
            para de funcionar na hora.
        </li>
    </ul>

    <h2>Por quanto tempo</h2>
    <ul>
        <li>Conta e lançamentos: enquanto a conta existir.</li>
        <li>Registro de tentativas de login: 7 dias após a última tentativa.</li>
        <li>Registro de aceite: enquanto a conta existir. Apagada a conta, ele vai junto.</li>
        <li>Backups: as cópias mais recentes; as antigas são descartadas automaticamente.</li>
    </ul>

    <h2>Os seus direitos, e onde exercê-los</h2>
    <p>
        O artigo 18 da LGPD lhe dá direitos sobre os seus dados. Três deles não
        dependem de pedir a ninguém — estão em botões dentro do site:
    </p>
    <ul>
        <li><strong>Acesso e portabilidade</strong> — em <a href="/exportar">Exportar</a>,
            você baixa todos os seus lançamentos em CSV, que abre em qualquer planilha.</li>
        <li><strong>Correção</strong> — nome, e-mail, foto e senha em
            <a href="/perfil">Perfil</a>; qualquer lançamento, na tela onde ele aparece.</li>
        <li><strong>Eliminação</strong> — em <a href="/perfil">Perfil</a>, excluir a conta
            apaga a conta e tudo que está ligado a ela. É imediato e não tem desfazer.</li>
    </ul>
<?php if (Termos::identificado()): ?>
    <h2>Quem responde por estes dados</h2>
    <p>
        <strong><?= $e(Termos::controlador()) ?></strong><br>
        Para confirmação de tratamento, informação sobre compartilhamento, revogação
        de consentimento ou qualquer outro direito do artigo 18, escreva para
        <?= $e(Termos::contato()) ?>.
    </p>
<?php endif; ?>

    <h2>Segurança</h2>
    <p>
        Senhas em hash; proteção contra CSRF nos formulários; bloqueio temporário
        após erros seguidos de senha; cookie de sessão fora do alcance de JavaScript;
        cabeçalhos que impedem o site de ser embutido em outra página. Nenhuma dessas
        medidas torna um sistema invulnerável, e dizer o contrário seria mentira.
    </p>

    <h2>Mudanças</h2>
    <p>
        Se o que é coletado, a finalidade ou o prazo mudarem, a versão deste documento
        sobe e o aceite é pedido de novo. Correção de redação não muda a versão.
    </p>

    <p class="legal-fim">
        <a href="/privacidade">Política de Privacidade</a> ·
        <a href="/termos">Termos de Uso</a> ·
        <a href="/cookies">Política de Cookies</a>
    </p>
</main>
<?php require __DIR__ . '/partials/footer.php'; ?>
