<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\AuthMiddleware; 
use App\Core\Request; 
use App\Core\Response; 
use App\Services\FechamentoMensalService; 
use App\Repositories\PdoTransactionRepository;
final class GastoController {
 public function __construct(private readonly PdoTransactionRepository $repo, private readonly FechamentoMensalService $closing) {}
 public function store(Request $r): void { 
    AuthMiddleware::require(); 
    $this->closing->executar((int)$_SESSION['user_id']); 
    if(!hash_equals($_SESSION['csrf']??'',(string)$r->input('_csrf'))){
        http_response_code(419);
        Response::redirect('/dashboard');
    } 
    $v=(float)str_replace(',','.',(string)$r->input('valor'));
    $d=(string)$r->input('data',date('Y-m-d'));
    $cat=(int)$r->input('categoria_id');
    $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$d); 
    if($v<=0 || !$this->repo->isVariableCategory($cat) || trim((string)$r->input('descricao'))==='' || !$date || $date->format('Y-m-d')!==$d || substr($d,0,7)!==date('Y-m')){
        $_SESSION['flash']='Gasto inválido.';
        Response::redirect('/dashboard');}
        $this->repo->addExpense((int)$_SESSION['user_id'],
        $cat,trim((string)$r->input('descricao')), $v,$d);Response::redirect('/dashboard');
    }
}