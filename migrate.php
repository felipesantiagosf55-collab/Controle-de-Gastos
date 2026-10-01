<?php
declare(strict_types=1);

/**
 * Execute uma única vez pelo navegador:
 * /migrate.php?token=SEU_MIGRATION_TOKEN
 *
 * Em produção, defina MIGRATION_TOKEN, DB_HOST, DB_PORT, DB_NAME,
 * DB_USER e DB_PASSWORD no ambiente do servidor.
 */

require __DIR__ . '/app/Core/Autoload.php';
use App\Core\Config;
use App\Core\Database;
use App\Core\MigrationRunner;

$escapar = static function (string $valor): string {
    return htmlspecialchars($valor, ENT_QUOTES, 'UTF-8');
};

$tokenEsperado = (string) Config::get('MIGRATION_TOKEN', '');
$tokenRecebido = isset($_GET['token']) && is_string($_GET['token'])
    ? $_GET['token']
    : '';

http_response_code(200);
header('Content-Type: text/html; charset=UTF-8');

if ($tokenEsperado === '' || !hash_equals($tokenEsperado, $tokenRecebido)) {
    http_response_code(403);
    echo '<!doctype html><html lang="pt-BR"><meta charset="UTF-8">';
    echo '<title>Acesso negado</title><p>Acesso negado: token de migração inválido ou ausente.</p></html>';
    exit;
}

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
    $pdo = Database::connection();

    foreach ((new MigrationRunner($pdo))->run() as $nome) {
        echo '<p>Sucesso: migração <strong>' . $escapar($nome) . '</strong> executada.</p>';
    }

    echo '<p><strong>Migração concluída com sucesso.</strong></p>';
} catch (Throwable $erro) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    http_response_code(500);
    echo '<p><strong>Erro ao executar a migração:</strong> ';
    echo $escapar($erro->getMessage()) . '</p>';
}
?>
    </main>
</body>
</html>