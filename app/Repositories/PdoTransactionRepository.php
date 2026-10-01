<?php
declare(strict_types=1);
namespace App\Repositories;
use App\Contracts\TransactionRepositoryInterface;
use PDO;
final class PdoTransactionRepository implements TransactionRepositoryInterface
{
    public function __construct(private readonly PDO $pdo) {}
    public function forMonth(int $userId, string $month): array
    {
        $s=$this->pdo->prepare("SELECT l.id,l.descricao, l.data_competencia AS data, c.nome AS categoria, l.valor, l.tipo FROM lancamentos l JOIN categorias c ON c.id=l.categoria_id WHERE l.usuario_id=? AND l.tipo='gasto' AND l.data_competencia >= ? AND l.data_competencia < DATE_ADD(?, INTERVAL 1 MONTH) ORDER BY l.data_competencia DESC");
        $s->execute([$userId, $month.'-01', $month.'-01']); return $s->fetchAll();
    }
    public function balance(int $userId): float { 
        $s=$this->pdo->prepare("SELECT COALESCE(SUM(CASE WHEN tipo='receita' THEN valor ELSE -valor END),0) FROM lancamentos WHERE usuario_id=?"); 
        $s->execute([$userId]); return (float)$s->fetchColumn(); 
    }
    public function currentIncome(int $userId, ?string $at = null): float { 
        $at ??= date('Y-m-d'); 
        $s=$this->pdo->prepare("SELECT valor FROM rendas WHERE usuario_id=? AND vigente_desde<=? ORDER BY vigente_desde DESC,id DESC LIMIT 1"); 
        $s->execute([$userId,$at]); 
        return (float)($s->fetchColumn() ?: 0); 
    }
    public function variableCategories(): array { 
        return $this->pdo->query("SELECT id,nome FROM categorias WHERE tipo='variavel' ORDER BY nome")->fetchAll(); 
    }
    public function isVariableCategory(int $category): bool { 
        $s=$this->pdo->prepare("SELECT 1 FROM categorias WHERE id=? AND tipo='variavel'");
        $s->execute([$category]);
        return (bool)$s->fetchColumn(); 
    }
    public function fixedCategories(): array { 
        return $this->pdo->query("SELECT id,nome FROM categorias WHERE tipo='fixo' ORDER BY nome")->fetchAll(); 
    }
    public function isFixedCategory(int $category): bool { 
        $s=$this->pdo->prepare("SELECT 1 FROM categorias WHERE id=? AND tipo='fixo'");$s->execute([$category]);
        return (bool)$s->fetchColumn(); 
    }
    public function addExpense(int $userId,int $category,string $description,float $value,string $date): void { 
        $s=$this->pdo->prepare("INSERT INTO lancamentos(usuario_id,categoria_id,descricao,valor,tipo,data_competencia) SELECT ?,id,?,?, 'gasto',? FROM categorias WHERE id=? AND tipo='variavel'"); 
        $s->execute([$userId,$description,$value,$date,$category]); 
    }
    public function fixed(int $userId): array { 
        $s=$this->pdo->prepare("SELECT d.*,c.nome categoria FROM despesas_fixas d JOIN categorias c ON c.id=d.categoria_id WHERE d.usuario_id=? ORDER BY d.ativo DESC,d.descricao"); 
        $s->execute([$userId]); 
        return $s->fetchAll(); 
    }
    public function saveFixed(int $userId, ?int $id, int $category, string $description, float $value, int $day, bool $active): void
    {
        if ($id) {
            $old = $this->pdo->prepare("SELECT categoria_id, descricao FROM despesas_fixas WHERE id = ? AND usuario_id = ?");
            $old->execute([$id, $userId]);
            $oldRow = $old->fetch();
            $s = $this->pdo->prepare("UPDATE despesas_fixas d JOIN categorias c ON c.id=? AND c.tipo='fixo' SET d.descricao=?,d.valor=?,d.dia_vencimento=?,d.ativo=?,d.categoria_id=? WHERE d.id=? AND d.usuario_id=?");
            $s->execute([$category, $description, $value, $day, $active ? 1 : 0, $category, $id, $userId]);

            // Corrige também o lançamento já gerado para o mês atual (meses fechados no histórico não são tocados).
            if ($oldRow) {
                $mesAtual = date('Y-m');
                $sincroniza = $this->pdo->prepare(
                    "UPDATE lancamentos SET categoria_id = ?, descricao = ?, valor = ?
                     WHERE usuario_id = ? AND categoria_id = ? AND descricao = ? AND tipo = 'gasto'
                       AND DATE_FORMAT(data_competencia, '%Y-%m') = ?"
                );
                $sincroniza->execute([$category, $description, $value, $userId, $oldRow['categoria_id'], $oldRow['descricao'], $mesAtual]);
            }
        } else {
            $s = $this->pdo->prepare("INSERT INTO despesas_fixas(usuario_id,categoria_id,descricao,valor,dia_vencimento,ativo) SELECT ?,id,?,?,?,? FROM categorias WHERE id=? AND tipo='fixo'");
            $s->execute([$userId, $description, $value, $day, $active ? 1 : 0, $category]);
        }
    }
    public function deleteFixed(int $userId, int $id): void
    {
        $item = $this->pdo->prepare("SELECT categoria_id, descricao FROM despesas_fixas WHERE id = ? AND usuario_id = ?");
        $item->execute([$id, $userId]);
        $row = $item->fetch();

        $s = $this->pdo->prepare("DELETE FROM despesas_fixas WHERE id=? AND usuario_id=?");
        $s->execute([$id, $userId]);

        // Remove também o lançamento já gerado para o mês atual (meses fechados no histórico não são tocados).
        if ($row) {
            $mesAtual = date('Y-m');
            $deleteLancamento = $this->pdo->prepare(
                "DELETE FROM lancamentos
                 WHERE usuario_id = ? AND categoria_id = ? AND descricao = ? AND tipo = 'gasto'
                   AND DATE_FORMAT(data_competencia, '%Y-%m') = ?"
            );
            $deleteLancamento->execute([$userId, $row['categoria_id'], $row['descricao'], $mesAtual]);
        }
    }
    public function addIncome(int $userId,float $value,string $start): void { 
        $s=$this->pdo->prepare("INSERT INTO rendas(usuario_id,valor,vigente_desde) VALUES(?,?,?)");
        $s->execute([$userId,$value,$start]); 
    }
    public function history(int $userId): array { 
        $s=$this->pdo->prepare("SELECT * FROM historico_mensal WHERE usuario_id=? ORDER BY mes_referencia DESC");
        $s->execute([$userId]);
        return $s->fetchAll(); 
    }
    public function pdo(): PDO { 
        return $this->pdo; 
    }
}