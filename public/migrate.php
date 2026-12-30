<?php
declare(strict_types=1);

/**
 * Executa as migrações do banco.
 *
 *   /migrate.php?token=SEU_MIGRATION_TOKEN
 *
 * O token vem de MIGRATION_TOKEN (.env) e precisa ter pelo menos 32 caracteres.
 * Gere um com: php -r "echo bin2hex(random_bytes(32));"
 *
 * Depois de migrar, remova este arquivo do servidor ou bloqueie o acesso a ele.
 */

require dirname(__DIR__) . '/app/Core/Autoload.php';

\App\Core\Relogio::aplicar();
\App\Core\CabecalhosDeSeguranca::enviar();

use App\Core\Config;
use App\Core\Database;
use App\Core\MigrationRunner;

const TAMANHO_MINIMO_TOKEN = 32;

$escapar = static fn (string $valor): string => htmlspecialchars($valor, ENT_QUOTES, 'UTF-8');

$negar = static function (string $motivo) use ($escapar): never {
    http_response_code(403);
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!doctype html><html lang="pt-BR"><meta charset="UTF-8">';
    echo '<title>Acesso negado</title><p>Acesso negado: ' . $escapar($motivo) . '</p></html>';
    exit;
};

$tokenEsperado = (string) Config::get('MIGRATION_TOKEN', '');
$tokenRecebido = isset($_GET['token']) && is_string($_GET['token']) ? $_GET['token'] : '';

if (strlen($tokenEsperado) < TAMANHO_MINIMO_TOKEN) {
    $negar('MIGRATION_TOKEN ausente ou curto demais (mínimo de ' . TAMANHO_MINIMO_TOKEN . ' caracteres).');
}

if (!hash_equals($tokenEsperado, $tokenRecebido)) {
    $negar('token de migração inválido ou ausente.');
}

header('Content-Type: text/html; charset=UTF-8');
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Migração do banco</title>
</head>
<body>
    <main>
        <h1>Migração do banco de dados</h1>
<?php
try {
    foreach ((new MigrationRunner(Database::connection()))->run() as $nome) {
        echo '<p>' . $escapar($nome) . '</p>';
    }

    echo '<p><strong>Migração concluída com sucesso.</strong></p>';
} catch (Throwable $erro) {
    http_response_code(500);
    error_log('Falha na migração: ' . $erro->getMessage());
    echo '<p><strong>Erro ao executar a migração.</strong> ';
    echo 'Consulte o log do servidor para os detalhes.</p>';
}
?>
    </main>
</body>
</html>
