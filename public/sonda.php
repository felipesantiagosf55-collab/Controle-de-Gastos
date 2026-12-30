<?php
declare(strict_types=1);

/**
 * Sondagem da hospedagem: diz qual caminho de envio de e-mail é possível aqui.
 *
 *   /sonda.php?token=SEU_SONDA_TOKEN
 *
 * Existe porque a documentação da InfinityFree não responde isso. O que se
 * acha são posts de fórum, de datas diferentes, que se contradizem: uns dizem
 * que allow_url_fopen está ligado, outros que não; uns que a porta 465 sai,
 * outros que só a 587. Em vez de escolher em qual acreditar, esta página mede
 * na conta de verdade.
 *
 * APAGUE DEPOIS DE USAR. Não há segredo nenhum aqui, mas a lista de extensões
 * e versões é reconhecimento gratuito para quem procura alvo.
 *
 * Duas decisões que valem explicar:
 *
 * - Não há chave de API nenhuma neste arquivo, e não precisa haver. Bater na
 *   API sem credencial devolve 401, e 401 já responde a única pergunta que
 *   importa: a requisição chegou lá. Chave num arquivo temporário, num
 *   servidor compartilhado, é risco sem contrapartida.
 *
 * - Além do destino de verdade, testa-se um host de controle. Sem ele, uma
 *   falha é ambígua: pode ser "esta hospedagem não sai para lugar nenhum" ou
 *   "este serviço está na lista de bloqueados" — e eles pedem soluções
 *   opostas. Com o controle, a diferença aparece na hora.
 *
 * - Nada de phpinfo() inteiro: ele despeja caminhos, variáveis de ambiente e
 *   muito mais. Aqui só se pergunta o que decide a escolha.
 */

require dirname(__DIR__) . '/app/Core/Autoload.php';

\App\Core\Relogio::aplicar();
\App\Core\CabecalhosDeSeguranca::enviar();

use App\Core\Config;

const TAMANHO_MINIMO_TOKEN = 32;

/** Curto de propósito: a hospedagem derruba requisição longa, e 5s já decide. */
const SEGUNDOS_DE_ESPERA = 5;

$negar = static function (string $motivo): never {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    echo "Acesso negado: {$motivo}\n";
    exit;
};

$tokenEsperado = (string) Config::get('SONDA_TOKEN', '');
$tokenRecebido = isset($_GET['token']) && is_string($_GET['token']) ? $_GET['token'] : '';

if (strlen($tokenEsperado) < TAMANHO_MINIMO_TOKEN) {
    $negar('SONDA_TOKEN ausente ou curto demais (mínimo de ' . TAMANHO_MINIMO_TOKEN . ' caracteres).');
}

if (!hash_equals($tokenEsperado, $tokenRecebido)) {
    $negar('token inválido ou ausente.');
}

header('Content-Type: text/plain; charset=UTF-8');

$linhas = [];
$anotar = static function (string $texto) use (&$linhas): void {
    $linhas[] = $texto;
};

/** Tenta um GET por cURL e devolve o que aconteceu, sem levantar exceção. */
$porCurl = static function (string $url): array {
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'detalhe' => 'cURL não existe nesta instalação'];
    }

    $ch = curl_init($url);

    if ($ch === false) {
        return ['ok' => false, 'detalhe' => 'curl_init falhou'];
    }

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_NOBODY => true,
        CURLOPT_TIMEOUT => SEGUNDOS_DE_ESPERA,
        CURLOPT_CONNECTTIMEOUT => SEGUNDOS_DE_ESPERA,
        CURLOPT_FOLLOWLOCATION => false,
    ]);

    $resposta = curl_exec($ch);
    $codigo = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $erro = curl_error($ch);
    curl_close($ch);

    if ($resposta === false || $codigo === 0) {
        return ['ok' => false, 'detalhe' => $erro !== '' ? $erro : 'sem resposta'];
    }

    // Qualquer código HTTP serve: 401 e 403 provam que a requisição CHEGOU.
    return ['ok' => true, 'detalhe' => 'respondeu HTTP ' . $codigo];
};

/** O mesmo por file_get_contents, que depende de allow_url_fopen. */
$porFopen = static function (string $url): array {
    if (!filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOL)) {
        return ['ok' => false, 'detalhe' => 'allow_url_fopen desligado'];
    }

    $contexto = stream_context_create([
        'http' => ['method' => 'HEAD', 'timeout' => SEGUNDOS_DE_ESPERA, 'ignore_errors' => true],
    ]);

    // Declarada antes: o PHP preenche $http_response_header no escopo de quem
    // chamou, mas só se a requisição HTTP chegou a acontecer. Sem isto, falha
    // de rede deixaria a variável indefinida.
    $http_response_header = [];
    $conteudo = @file_get_contents($url, false, $contexto);
    $cabecalhos = $http_response_header;

    if ($conteudo === false && $cabecalhos === []) {
        return ['ok' => false, 'detalhe' => 'sem resposta'];
    }

    return ['ok' => true, 'detalhe' => 'respondeu ' . ($cabecalhos[0] ?? 'algo')];
};

/** Só abre o socket e fecha: saber se a porta sai já basta. */
$porSocket = static function (string $host, int $porta): array {
    $erro = 0;
    $mensagem = '';
    $conexao = @stream_socket_client(
        "tcp://{$host}:{$porta}",
        $erro,
        $mensagem,
        SEGUNDOS_DE_ESPERA
    );

    if ($conexao === false) {
        return ['ok' => false, 'detalhe' => $mensagem !== '' ? $mensagem : "erro {$erro}"];
    }

    stream_set_timeout($conexao, SEGUNDOS_DE_ESPERA);
    $saudacao = trim((string) fgets($conexao, 256));
    fclose($conexao);

    // Saudação vazia não é falha: na 465 o TLS é implícito, o servidor espera
    // o handshake e não fala nada em texto puro. Sem esta linha o relatório
    // mostraria "disse: " em branco e pareceria erro.
    if ($saudacao === '') {
        return ['ok' => true, 'detalhe' => 'porta aberta (sem saudação em texto puro — normal em TLS implícito)'];
    }

    return ['ok' => true, 'detalhe' => 'porta aberta; servidor disse: ' . $saudacao];
};

$sim = static fn (bool $v): string => $v ? 'sim' : 'NÃO';
$marca = static fn (array $r): string => ($r['ok'] ? '  ok   ' : '  FALHA') . ' — ' . $r['detalhe'];

$anotar('SONDAGEM DA HOSPEDAGEM — ' . date('d/m/Y H:i'));
$anotar(str_repeat('=', 58));
$anotar('');
$anotar('PHP');
$anotar('  versão ................ ' . PHP_VERSION);
$anotar('  cURL .................. ' . $sim(extension_loaded('curl')));
$anotar('  OpenSSL ............... ' . $sim(extension_loaded('openssl')));
$anotar('  mbstring .............. ' . $sim(extension_loaded('mbstring')));
$anotar('  pdo_mysql ............. ' . $sim(extension_loaded('pdo_mysql')));
$anotar('  allow_url_fopen ....... ' . $sim(filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOL)));
$anotar('  mail() existe ......... ' . $sim(function_exists('mail') && !in_array(
    'mail',
    array_map('trim', explode(',', (string) ini_get('disable_functions'))),
    true
)));
$anotar('');

$anotar('SAÍDA PARA A INTERNET (porta 443)');
$controleCurl = $porCurl('https://example.com');
$brevoCurl = $porCurl('https://api.brevo.com/v3/account');
$anotar('  controle (example.com)  por cURL   ' . $marca($controleCurl));
$anotar('  Brevo (api.brevo.com)   por cURL   ' . $marca($brevoCurl));
$anotar('  controle (example.com)  por fopen  ' . $marca($porFopen('https://example.com')));
$anotar('');
$anotar('  Em api.brevo.com, HTTP 401 é o resultado ESPERADO e significa');
$anotar('  sucesso: a requisição chegou e foi recusada por falta de chave.');
$anotar('');

$anotar('SAÍDA POR SMTP');
$anotar('  Brevo porta 587 ....... ' . $marca($porSocket('smtp-relay.brevo.com', 587)));
$anotar('  Brevo porta 465 ....... ' . $marca($porSocket('smtp-relay.brevo.com', 465)));
$anotar('');

$anotar('VEREDITO');

if ($brevoCurl['ok']) {
    $anotar('  Caminho 1 (API HTTP por cURL): DISPONÍVEL. É o mais simples:');
    $anotar('  ~40 linhas e nenhuma dependência nova.');
} elseif ($controleCurl['ok']) {
    $anotar('  Caminho 1 (API HTTP): a saída funciona, mas api.brevo.com não');
    $anotar('  respondeu — provavelmente está na lista de serviços bloqueados.');
    $anotar('  Vale testar outro provedor antes de desistir deste caminho.');
} else {
    $anotar('  Caminho 1 (API HTTP): INDISPONÍVEL. Esta conta não sai para a');
    $anotar('  internet nem no host de controle.');
}

$anotar('');
$anotar('  Se o caminho 1 falhar e a porta 587 conectar, sobra escrever um');
$anotar('  cliente SMTP à mão (~150 linhas). Se nada sair, o caminho é o');
$anotar('  código de recuperação, que não depende de rede.');
$anotar('');
$anotar(str_repeat('=', 58));
$anotar('APAGUE ESTE ARQUIVO DO SERVIDOR DEPOIS DE LER.');

echo implode("\n", $linhas), "\n";
