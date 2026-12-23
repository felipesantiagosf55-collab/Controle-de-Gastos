<?php
declare(strict_types=1);

/**
 * Bootstrap da suíte.
 *
 * O autoloader sozinho deixaria os testes rodando no fuso do php.ini — e é
 * justamente esse o bug que Relogio existe para corrigir. Com o fuso errado na
 * suíte, um teste que compara datas passa aqui e falha em produção, ou pior:
 * passa nos dois e esconde a diferença. A suíte roda onde o app roda.
 */

require __DIR__ . '/../vendor/autoload.php';

\App\Core\Relogio::aplicar();
