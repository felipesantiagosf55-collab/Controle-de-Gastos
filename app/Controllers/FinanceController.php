<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\AuthMiddleware; 
use App\Core\Request; 
use App\Core\Response; 
use App\Repositories\PdoTransactionRepository; 
use App\Services\FechamentoMensalService;
final class FinanceController {
    public function __construct(private readonly PdoTransactionRepository $repo, private readonly FechamentoMensalService $closing) {}
    private function auth(): int { 
        AuthMiddleware::require(); 
        $id=(int)$_SESSION['user_id'];
        $this->closing->executar($id);
        return $id; 
    }
    private function csrf(Request $r): void { 
        if(!hash_equals($_SESSION['csrf']??'',(string)$r->input('_csrf'))){
        http_response_code(419);
        Response::text('Sessão expirada',419);exit;
        } 
    }
    public function fixed(Request $r): void {
        $id=$this->auth();
        Response::view('despesas-fixas',['items'=>$this->repo->fixed($id),'categories'=>$this->repo->fixedCategories(),'csrf'=>AuthController::csrf()]);
    }
    public function saveFixed(Request $r): void {
        $id=$this->auth();
        $this->csrf($r);
        $v=(float)str_replace(',','.',(string)$r->input('valor'));
        $day=(int)$r->input('dia_vencimento');
        $cat=(int)$r->input('categoria_id');
        if($v>0&&$day>=1&&$day<=31&&$this->repo->isFixedCategory($cat)&&trim((string)$r->input('descricao'))!=='')$this->repo->saveFixed($id,$r->input('id')?(int)$r->input('id'):null,$cat,trim((string)$r->input('descricao')),$v,$day,(bool)$r->input('ativo'));Response::redirect('/despesas-fixas');
    }
    public function deleteFixed(Request $r): void {
        $id=$this->auth();
        $this->csrf($r);
        $this->repo->deleteFixed($id,(int)$r->input('id'));
        Response::redirect('/despesas-fixas');
    }
    public function income(Request $r): void {
        $id=$this->auth();
        if($r->method==='POST'){
            $this->csrf($r);
            $v=(float)str_replace(',','.',(string)$r->input('valor'));
            if($v>0)$this->repo->addIncome($id,$v,date('Y-m-d'));
            Response::redirect('/renda');
        }
        Response::view('renda',['csrf'=>AuthController::csrf(),'income'=>$this->repo->currentIncome($id)]);
    }
    public function history(): void {
        $id=$this->auth();
        Response::view('historico',['historico'=>$this->repo->history($id)]);
    }
}