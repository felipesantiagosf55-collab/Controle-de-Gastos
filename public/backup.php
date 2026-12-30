<?php
declare(strict_types=1);

/**
 * Gera o backup de todas as contas.
 *
 *   /backup.php?token=SEU_BACKUP_TOKEN
 *
 * O token vem de BACKUP_TOKEN (.env) e precisa ter pelo menos 32 caracteres.
 * Gere um com: php -r "echo bin2hex(random_bytes(32));"
 *
 * **Esta página não entrega o arquivo.** Ela grava em `backups/`, que fica
 * fora da pasta pública, e responde dizendo o que gravou. O arquivo se pega
 * por FTP ou pelo gerenciador de arquivos da hospedagem.
 *
 * É de propósito: o token viaja na URL e fica no histórico do navegador e no
 * log do servidor. Para rodar a migração uma vez isso passa; para um arquivo
 * com os dados de todo mundo, baixável a qualquer hora por quem vir o log, não.
 */

require dirname(__DIR__) . '/app/Core/Autoload.php';

\App\Core\Relogio::aplicar();
\App\Core\CabecalhosDeSeguranca::enviar();

use App\Core\Config;
use App\Core\Database;
use App\Services\BackupGeralService;

const TAMANHO_MINIMO_TOKEN = 32;

header('Content-Type: text/plain; charset=UTF-8');
header('X-Robots-Tag: noindex, nofollow');

$negar = static function (string $motivo): never {
    http_response_code(403);
    echo "Acesso negado: {$motivo}\n";
    exit;
};

$tokenEsperado = (string) Config::get('BACKUP_TOKEN', '');

if (strlen($tokenEsperado) < TAMANHO_MINIMO_TOKEN) {
    $negar('BACKUP_TOKEN ausente ou curto demais (mínimo de ' . TAMANHO_MINIMO_TOKEN . ' caracteres).');
}

$tokenRecebido = (string) ($_GET['token'] ?? '');

// hash_equals compara em tempo constante: comparar com === deixaria medir,
// pela demora da resposta, quantos caracteres do token já estão certos.
if (!hash_equals($tokenEsperado, $tokenRecebido)) {
    $negar('token inválido.');
}

try {
    $servico = new BackupGeralService(Database::connection(), dirname(__DIR__) . '/backups');
    $feito = $servico->gerar();
} catch (Throwable $erro) {
    http_response_code(500);
    echo "Falhou ao gerar o backup.\n";
    // A mensagem da exceção pode conter caminho e detalhe do banco; fica no
    // log do servidor, não na resposta.
    error_log('Backup geral falhou: ' . $erro->getMessage());
    exit;
}

printf(
    "Backup gerado.\n\narquivo:   %s\ntamanho:   %s KB\ncontas:    %d\nregistros: %d\n\n"
    . "Ele está em backups/, fora da pasta pública. Pegue por FTP.\n",
    $feito['nome'],
    number_format($feito['bytes'] / 1024, 1, ',', '.'),
    $feito['usuarios'],
    $feito['registros']
);
