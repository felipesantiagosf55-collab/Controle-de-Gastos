<?php
declare(strict_types=1);

namespace App\Services;

use Throwable;

/**
 * Faz o backup acontecer sem cron.
 *
 * ## Por que não é um agendador
 *
 * A hospedagem gratuita da InfinityFree não tem cron — o recurso existiu e foi
 * desligado — e serviços de cron externos esbarram no sistema de proteção
 * deles. Também não há shell, então `mysqldump` está fora.
 *
 * O que sobra é pegar carona: quando alguém abre o painel, se o último backup
 * já tem mais dias que o combinado, gera um antes de responder.
 *
 * Isso parece um remendo e é melhor do que parece. **Se ninguém usou o site,
 * não há nada novo para guardar.** Um cron rodando sobre dados parados só
 * produziria cópias iguais; a carona gasta trabalho exatamente quando houve
 * movimento. O que ela não garante é o intervalo: se você passar duas semanas
 * sem entrar, o backup tem duas semanas — mas também tem tudo, porque nada
 * mudou nesse tempo.
 *
 * ## Nunca derruba a página
 *
 * O backup é tarefa de fundo pendurada num pedido de usuário. Se ele falhar —
 * disco cheio, permissão, banco fora —, quem está olhando o painel não tem
 * nada com isso. A falha vai para o log e a página segue.
 */
final class BackupAutomatico
{
    public function __construct(
        private readonly BackupGeralService $backup,
        /** A cada quantos dias; zero ou menos desliga. */
        private readonly float $aCadaDias
    ) {}

    public function talvezGerar(): void
    {
        if ($this->aCadaDias <= 0) {
            return;
        }

        try {
            $idade = $this->backup->diasDesdeOUltimo();

            // null = nunca houve backup, e aí o primeiro sai agora.
            if ($idade !== null && $idade < $this->aCadaDias) {
                return;
            }

            $this->backup->gerar();
        } catch (Throwable $erro) {
            error_log('Backup automático falhou: ' . $erro->getMessage());
        }
    }
}
