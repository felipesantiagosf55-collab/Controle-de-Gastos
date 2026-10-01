<?php
declare(strict_types=1);
namespace App\Services;
use App\Contracts\TransactionRepositoryInterface;
final class DashboardService
{
    public function __construct(private readonly TransactionRepositoryInterface $transactions) {}
    public function data(int $userId): array { $month=date('Y-m'); return ['saldoAtual'=>$this->transactions->balance($userId), 'gastos'=>$this->transactions->forMonth($userId,$month)]; }
}
