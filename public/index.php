<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/Core/Autoload.php';

\App\Core\Relogio::aplicar();
\App\Core\CabecalhosDeSeguranca::enviar();

use App\Controllers\AceiteController;
use App\Controllers\AgendaController;
use App\Controllers\AuthController;
use App\Controllers\CartaoController;
use App\Controllers\CategoryController;
use App\Controllers\DashboardController;
use App\Controllers\ExportacaoController;
use App\Controllers\FinanceController;
use App\Controllers\GastoController;
use App\Controllers\ImportacaoController;
use App\Controllers\LegalController;
use App\Controllers\ProfileController;
use App\Controllers\RegisterController;
use App\Core\AceitePendente;
use App\Core\AuthMiddleware;
use App\Core\Config;
use App\Core\Database;
use App\Core\ErrorHandler;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Repositories\PdoAceiteRepository;
use App\Repositories\PdoCartaoRepository;
use App\Repositories\PdoCategoryRepository;
use App\Repositories\PdoDespesaFixaRepository;
use App\Repositories\PdoHistoricoRepository;
use App\Repositories\PdoLancamentoRepository;
use App\Repositories\PdoRendaRepository;
use App\Repositories\PdoTentativaLoginRepository;
use App\Repositories\PdoUserRepository;
use App\Seeders\CategoriaSeeder;
use App\Services\AuthService;
use App\Services\DashboardService;
use App\Services\DespesaFixaService;
use App\Services\BackupAutomatico;
use App\Services\BackupGeralService;
use App\Services\ExportacaoService;
use App\Services\AgendaService;
use App\Services\FechamentoMensalService;
use App\Services\ImportacaoService;
use App\Services\ProfileService;
use App\Services\RegisterService;
use App\Services\RelatorioService;

// Primeiro de tudo: nada de stack trace vazando para o navegador.
ErrorHandler::registrar();

// Em HTTPS o cookie de sessão vai marcado como Secure. Atrás de proxy/load
// balancer, o encaminhamento aparece em X-Forwarded-Proto.
$sobHttps = (($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off')
    || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443
    || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';

session_start([
    'use_strict_mode'  => true,  // recusa ID de sessão não gerado pelo servidor (evita fixação)
    'use_only_cookies' => true,  // nunca aceita o ID pela URL
    'cookie_httponly'  => true,  // fora do alcance de JavaScript
    'cookie_samesite'  => 'Lax', // não acompanha requisições cross-site
    'cookie_secure'    => $sobHttps,
]);

// ---------------------------------------------------------------- dependências

$pdo = Database::connection();

// Repositórios: um por tabela, sem regra de negócio dentro.
$usuarios = new PdoUserRepository($pdo);

// Antes de qualquer rota: a sessão ainda corresponde a uma conta que existe?
// Vale para tela pública também — foi numa /registrar que o nome de uma conta
// já apagada reapareceu na barra lateral. Ver AuthMiddleware::sessaoEstaOrfa().
AuthMiddleware::derrubarSessaoOrfa($usuarios);
$aceites = new PdoAceiteRepository($pdo);
$cartoes = new PdoCartaoRepository($pdo);
$categorias = new PdoCategoryRepository($pdo);
$lancamentos = new PdoLancamentoRepository($pdo);
$despesasFixasRepo = new PdoDespesaFixaRepository($pdo);
$rendas = new PdoRendaRepository($pdo);
$historico = new PdoHistoricoRepository($pdo);

// Serviços: aqui moram as regras que cruzam mais de uma tabela.
$tentativasDeLogin = new PdoTentativaLoginRepository($pdo);
$autenticacao = new AuthService($usuarios, $tentativasDeLogin);
$fechamento = new FechamentoMensalService($pdo);
$despesasFixas = new DespesaFixaService($pdo, $despesasFixasRepo, $lancamentos);
$relatorios = new RelatorioService($lancamentos, $rendas);

// Controllers.
$auth = new AuthController($autenticacao);
$registro = new RegisterController(new RegisterService($usuarios, new CategoriaSeeder($pdo), $aceites), $autenticacao);
$perfil = new ProfileController($usuarios, new ProfileService($usuarios, $tentativasDeLogin), $autenticacao);
$agenda = new AgendaController(new AgendaService($usuarios, $cartoes));
$dashboard = new DashboardController(
    new DashboardService($lancamentos, $historico),
    $fechamento,
    $rendas,
    $relatorios,
    $categorias,
    $cartoes,
    new BackupAutomatico(
        new BackupGeralService($pdo, dirname(__DIR__) . '/backups'),
        (float) Config::get('BACKUP_AUTOMATICO_DIAS', 0)
    )
);
$gastos = new GastoController($lancamentos, $historico, $categorias, $fechamento);
$financas = new FinanceController($despesasFixas, $rendas, $historico, $categorias, $fechamento);
$categoriasCtrl = new CategoryController($categorias);
$cartoesCtrl = new CartaoController($cartoes);
$exportar = new ExportacaoController(
    new ExportacaoService($lancamentos)
);
$importar = new ImportacaoController(
    new ImportacaoService($pdo, $lancamentos, $historico),
    $categorias,
    $cartoes
);

$router = new Router();

$legal = new LegalController();
$aceiteCtrl = new AceiteController($aceites, $usuarios);

$router->get('/', static fn () => Response::redirect('/dashboard'));

// Sem AuthMiddleware: quem ainda não criou conta precisa poder ler antes de decidir.
$router->get('/privacidade', [$legal, 'privacidade']);
$router->get('/termos', [$legal, 'termos']);
$router->get('/cookies', [$legal, 'cookies']);

$router->get('/aceite', [$aceiteCtrl, 'show']);
$router->post('/aceite', [$aceiteCtrl, 'registrar']);

$router->get('/login', [$auth, 'show']);
$router->post('/login', [$auth, 'login']);
$router->get('/logout', [$auth, 'logout']);
$router->get('/registrar', [$registro, 'show']);
$router->post('/registrar', [$registro, 'store']);

$router->get('/agenda.ics', [$agenda, 'feed']);
$router->post('/perfil/agenda', [$agenda, 'gerar']);
$router->post('/perfil/agenda/revogar', [$agenda, 'revogar']);

$router->get('/perfil', [$perfil, 'index']);
$router->post('/perfil/nome', [$perfil, 'atualizarNome']);
$router->post('/perfil/email', [$perfil, 'atualizarEmail']);
$router->post('/perfil/senha', [$perfil, 'trocarSenha']);
$router->post('/perfil/foto', [$perfil, 'uploadFoto']);
$router->post('/perfil/foto/remover', [$perfil, 'removerFoto']);
$router->post('/perfil/excluir', [$perfil, 'excluir']);

$router->get('/dashboard', [$dashboard, 'index']);

$router->post('/gastos', [$gastos, 'store']);
$router->post('/gastos/{id}/editar', [$gastos, 'update']);
$router->post('/gastos/{id}/excluir', [$gastos, 'destroy']);

$router->get('/despesas-fixas', [$financas, 'fixed']);
$router->post('/despesas-fixas', [$financas, 'saveFixed']);
$router->post('/despesas-fixas/{id}/editar', [$financas, 'saveFixed']);
$router->post('/despesas-fixas/{id}/excluir', [$financas, 'deleteFixed']);

$router->get('/renda', [$financas, 'income']);
$router->post('/renda', [$financas, 'storeIncome']);
$router->post('/renda/{id}/editar', [$financas, 'updateIncome']);
$router->post('/renda/{id}/excluir', [$financas, 'deleteIncome']);

$router->get('/historico', [$financas, 'history']);
$router->post('/historico/reabrir', [$financas, 'reabrir']);
$router->post('/historico/refechar', [$financas, 'refechar']);
$router->get('/categorias', [$categoriasCtrl, 'index']);
$router->post('/categorias', [$categoriasCtrl, 'store']);
$router->post('/categorias/{id}/editar', [$categoriasCtrl, 'update']);
$router->post('/categorias/{id}/arquivar', [$categoriasCtrl, 'archive']);
$router->post('/categorias/{id}/excluir', [$categoriasCtrl, 'destroy']);

$router->get('/cartoes', [$cartoesCtrl, 'index']);
$router->post('/cartoes', [$cartoesCtrl, 'store']);
$router->post('/cartoes/{id}/editar', [$cartoesCtrl, 'update']);
$router->post('/cartoes/{id}/ativar', [$cartoesCtrl, 'toggle']);
$router->post('/cartoes/{id}/excluir', [$cartoesCtrl, 'destroy']);

$router->get('/exportar', [$exportar, 'index']);
$router->post('/exportar/csv', [$exportar, 'csv']);

$router->get('/importar', [$importar, 'index']);
$router->post('/importar', [$importar, 'analisar']);
$router->post('/importar/confirmar', [$importar, 'confirmar']);

// Conta criada antes de o aceite existir, ou versão dos termos que subiu?
// Depois das rotas e com o mesmo Request do dispatch, para o caminho ser um só.
$requisicao = Request::capture();
AceitePendente::exigir($aceites, $requisicao);

$router->dispatch($requisicao);
