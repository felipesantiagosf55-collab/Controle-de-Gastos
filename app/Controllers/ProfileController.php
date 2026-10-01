<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Contracts\UserRepositoryInterface;
use App\Core\AuthMiddleware;
use App\Core\Request;
use App\Core\Response;
final class ProfileController
{
    private const TAMANHO_MAXIMO = 2 * 1024 * 1024; // 2 MB
    private const TIPOS_PERMITIDOS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    public function __construct(private readonly UserRepositoryInterface $users) {}
    public function uploadFoto(Request $request): void
    {
        AuthMiddleware::require();
        $userId = (int)$_SESSION['user_id'];
        if (!hash_equals($_SESSION['csrf'] ?? '', (string)$request->input('_csrf'))) {
            http_response_code(419);
            Response::redirect($_SERVER['HTTP_REFERER'] ?? '/dashboard');
        }
        $arquivo = $_FILES['foto'] ?? null;
        if (!$arquivo || $arquivo['error'] !== UPLOAD_ERR_OK || $arquivo['size'] <= 0 || $arquivo['size'] > self::TAMANHO_MAXIMO) {
            $_SESSION['flash'] = 'Não foi possível enviar a foto. Verifique o formato (JPG, PNG ou WEBP) e o tamanho (máx. 2 MB).';
            Response::redirect($_SERVER['HTTP_REFERER'] ?? '/dashboard');
        }
        $tipoReal = mime_content_type($arquivo['tmp_name']) ?: '';
        $extensao = self::TIPOS_PERMITIDOS[$tipoReal] ?? null;
        if ($extensao === null) {
            $_SESSION['flash'] = 'Formato de imagem não suportado. Use JPG, PNG ou WEBP.';
            Response::redirect($_SERVER['HTTP_REFERER'] ?? '/dashboard');
        }
        $diretorio = dirname(__DIR__, 2) . '/uploads/avatars';
        if (!is_dir($diretorio)) {
            mkdir($diretorio, 0755, true);
        }
        $nomeArquivo = 'user_' . $userId . '_' . bin2hex(random_bytes(6)) . '.' . $extensao;
        $destino = $diretorio . '/' . $nomeArquivo;
        if (!move_uploaded_file($arquivo['tmp_name'], $destino)) {
            $_SESSION['flash'] = 'Erro ao salvar a foto. Tente novamente.';
            Response::redirect($_SERVER['HTTP_REFERER'] ?? '/dashboard');
        }
        $fotoAnterior = $_SESSION['user_foto'] ?? null;
        $caminhoPublico = '/uploads/avatars/' . $nomeArquivo;
        $this->users->updateFoto($userId, $caminhoPublico);
        $_SESSION['user_foto'] = $caminhoPublico;
        if ($fotoAnterior) {
            $arquivoAnterior = dirname(__DIR__, 2) . $fotoAnterior;
            if (is_file($arquivoAnterior)) {
                unlink($arquivoAnterior);
            }
        }
        Response::redirect($_SERVER['HTTP_REFERER'] ?? '/dashboard');
    }
}