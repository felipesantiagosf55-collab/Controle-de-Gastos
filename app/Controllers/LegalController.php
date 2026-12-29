<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;

/**
 * As três páginas legais.
 *
 * Públicas de propósito: exigir login para ler a política de privacidade seria
 * esconder dela justamente quem ainda está decidindo se cria conta.
 */
final class LegalController
{
    public function privacidade(): void
    {
        Response::view('privacidade');
    }

    public function termos(): void
    {
        Response::view('termos');
    }

    public function cookies(): void
    {
        Response::view('cookies');
    }
}
