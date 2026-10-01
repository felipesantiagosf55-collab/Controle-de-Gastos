<?php
declare(strict_types=1);
namespace App\Services;
use PDO;

final class FechamentoMensalService
{
    public function __construct(private readonly PDO $pdo) {}
    public function executar(int $userId): void
    {
        $now = new \DateTimeImmutable('today');
        $month = $now->format('Y-m');
        $fixed = $this->pdo->prepare("SELECT id,categoria_id,descricao,valor,dia_vencimento FROM despesas_fixas WHERE usuario_id=? AND ativo=1");
        $fixed->execute([$userId]);
        foreach ($fixed->fetchAll() as $item) {
            $day = min((int)$item['dia_vencimento'], (int)$now->format('t'));
            $date = $now->setDate((int)$now->format('Y'), (int)$now->format('m'), $day)->format('Y-m-d');
            $check=$this->pdo->prepare("SELECT 1 FROM lancamentos WHERE usuario_id=? AND categoria_id=? AND descricao=? AND data_competencia=? LIMIT 1");
            $check->execute([$userId,$item['categoria_id'],$item['descricao'],$date]);
            if (!$check->fetchColumn()) {
                $ins=$this->pdo->prepare("INSERT INTO lancamentos(usuario_id,categoria_id,descricao,valor,tipo,data_competencia) VALUES(?,?,?,?, 'gasto',?)");
                $ins->execute([$userId,$item['categoria_id'],$item['descricao'],$item['valor'],$date]);
            }
        }
        $months=$this->pdo->prepare("SELECT DISTINCT DATE_FORMAT(data_competencia,'%Y-%m') mes FROM lancamentos WHERE usuario_id=? AND data_competencia < ? ORDER BY mes");
        $months->execute([$userId,$month.'-01']);
        foreach ($months->fetchAll(\PDO::FETCH_COLUMN) as $mes) {
            $exists=$this->pdo->prepare("SELECT 1 FROM historico_mensal WHERE usuario_id=? AND mes_referencia=?");
            $exists->execute([$userId,$mes]);
            if ($exists->fetchColumn()) continue;
            $end=(new \DateTimeImmutable($mes.'-01'))->modify('last day of this month')->format('Y-m-d');
            $start=$mes.'-01';
            $sum=$this->pdo->prepare("SELECT COALESCE(SUM(CASE WHEN c.tipo='fixo' THEN l.valor ELSE 0 END),0),COALESCE(SUM(CASE WHEN c.tipo='variavel' THEN l.valor ELSE 0 END),0) FROM lancamentos l JOIN categorias c ON c.id=l.categoria_id WHERE l.usuario_id=? AND l.tipo='gasto' AND l.data_competencia BETWEEN ? AND ?");
            $sum->execute([$userId,$start,$end]); [$fix,$var]=$sum->fetch(\PDO::FETCH_NUM);
            $income=$this->pdo->prepare("SELECT valor FROM rendas WHERE usuario_id=? AND vigente_desde<=? ORDER BY vigente_desde DESC,id DESC LIMIT 1");
            $income->execute([$userId,$end]); $r=(float)($income->fetchColumn() ?: 0);
            $total=(float)$fix+(float)$var; $saldo=$r-$total; $status=$saldo>=0?'positivo':'negativo';
            $ins=$this->pdo->prepare("INSERT INTO historico_mensal(usuario_id,mes_referencia,total_gastos_fixos,total_gastos_variaveis,total_gastos,renda_no_mes,saldo,status) VALUES(?,?,?,?,?,?,?,?)");
            $ins->execute([$userId,$mes,$fix,$var,$total,$r,$saldo,$status]);
        }
    }
}
