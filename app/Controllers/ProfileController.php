<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Contracts\UserRepositoryInterface;
use App\Core\AuthMiddleware;
use App\Core\Csrf;
use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Services\AuthService;
use App\Services\ProfileService;

final class ProfileController
{
    private const TAMANHO_MAXIMO = 2 * 1024 * 1024; // 2 MB
    private const TIPOS_PERMITIDOS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    /** Tipos aceitos por getimagesize(), para conferir o conteúdo real do arquivo. */
    private const TIPOS_DE_IMAGEM = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];

    /** Raiz pública: os avatares precisam ficar dentro dela para serem servidos. */
    private const DIRETORIO_PUBLICO = '/public';
    private const DIRETORIO_AVATARES = '/uploads/avatars';

    public function __construct(
        private readonly UserRepositoryInterface $users,
        private readonly ProfileService $perfil,
        private readonly AuthService $auth
    ) {}

    public function index(): void
    {
        $userId = $this->iniciar();
        $usuario = $this->users->findById($userId);

        if ($usuario === null) {
            Flash::erro('Conta não encontrada.');
            Response::redirect('/logout');
        }

        Response::view('perfil', [
            'nome' => (string) $usuario['nome'],
            'email' => (string) $usuario['email'],
            'foto' => $usuario['foto'] ?? null,
            'resumo' => $this->users->resumoDosDados($userId),
            'tokenAgenda' => $usuario['token_agenda'] ?? null,
            'palavraDeExclusao' => ProfileService::PALAVRA_DE_EXCLUSAO,
            'csrf' => Csrf::token(),
        ]);
    }

    public function atualizarNome(Request $request): void
    {
        $userId = $this->exigirFormularioValido($request);
        $erros = $this->perfil->trocarNome($userId, $request->input('nome'));

        if ($erros === []) {
            // A barra lateral lê o nome da sessão; sem isto ela continuaria
            // mostrando o antigo até a próxima entrada.
            $atualizado = $this->users->findById($userId);
            $_SESSION['user_name'] = $atualizado['nome'] ?? '';
            Flash::sucesso('Nome atualizado.');
        } else {
            Flash::erros($erros);
        }

        Response::redirect('/perfil');
    }

    public function atualizarEmail(Request $request): void
    {
        $userId = $this->exigirFormularioValido($request);
        $erros = $this->perfil->trocarEmail($userId, $request->input('email'), $request->input('senha_atual'));

        if ($erros === []) {
            Flash::sucesso('E-mail atualizado. Use o novo endereço para entrar.');
        } else {
            Flash::erros($erros);
        }

        Response::redirect('/perfil');
    }

    public function trocarSenha(Request $request): void
    {
        $userId = $this->exigirFormularioValido($request);
        $erros = $this->perfil->trocarSenha(
            $userId,
            $request->input('senha_atual'),
            $request->input('senha_nova'),
            $request->input('confirmar_senha')
        );

        if ($erros === []) {
            // Senha nova, sessão nova: se alguém tinha o identificador antigo,
            // ele deixa de valer aqui.
            session_regenerate_id(true);
            Flash::sucesso('Senha alterada.');
        } else {
            Flash::erros($erros);
        }

        Response::redirect('/perfil');
    }

    public function uploadFoto(Request $request): void
    {
        $userId = $this->exigirFormularioValido($request);

        $arquivo = $_FILES['foto'] ?? null;
        if (!is_array($arquivo) || ($arquivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
            || ($arquivo['size'] ?? 0) <= 0 || $arquivo['size'] > self::TAMANHO_MAXIMO) {
            $this->falhar('Não foi possível enviar a foto. Verifique o formato (JPG, PNG ou WEBP) e o tamanho (máx. 2 MB).');
        }

        if (!is_uploaded_file($arquivo['tmp_name'])) {
            $this->falhar('Envio inválido. Tente novamente.');
        }

        $extensao = self::TIPOS_PERMITIDOS[mime_content_type($arquivo['tmp_name']) ?: ''] ?? null;
        if ($extensao === null) {
            $this->falhar('Formato de imagem não suportado. Use JPG, PNG ou WEBP.');
        }

        // Segunda checagem: o arquivo precisa ser decodificável como imagem.
        // Barra arquivos que só fingem ter um MIME de imagem.
        $dimensoes = @getimagesize($arquivo['tmp_name']);
        if ($dimensoes === false || !in_array($dimensoes[2], self::TIPOS_DE_IMAGEM, true)) {
            $this->falhar('O arquivo enviado não é uma imagem válida.');
        }

        $diretorio = dirname(__DIR__, 2) . self::DIRETORIO_PUBLICO . self::DIRETORIO_AVATARES;
        if (!is_dir($diretorio) && !mkdir($diretorio, 0755, true) && !is_dir($diretorio)) {
            $this->falhar('Não foi possível preparar a pasta de fotos.');
        }

        $nomeArquivo = 'user_' . $userId . '_' . bin2hex(random_bytes(6)) . '.' . $extensao;
        $destino = $diretorio . '/' . $nomeArquivo;
        if (!move_uploaded_file($arquivo['tmp_name'], $destino)) {
            $this->falhar('Erro ao salvar a foto. Tente novamente.');
        }
        chmod($destino, 0644);

        $fotoAnterior = $_SESSION['user_foto'] ?? null;
        $caminhoPublico = self::DIRETORIO_AVATARES . '/' . $nomeArquivo;
        $this->users->updateFoto($userId, $caminhoPublico);
        $_SESSION['user_foto'] = $caminhoPublico;

        $this->removerArquivoDaFoto($userId, is_string($fotoAnterior) ? $fotoAnterior : null);

        Flash::sucesso('Foto atualizada.');
        Response::redirect('/perfil');
    }

    public function removerFoto(Request $request): void
    {
        $userId = $this->exigirFormularioValido($request);
        $atual = $_SESSION['user_foto'] ?? null;

        $this->users->updateFoto($userId, null);
        $_SESSION['user_foto'] = null;
        $this->removerArquivoDaFoto($userId, is_string($atual) ? $atual : null);

        Flash::sucesso('Foto removida.');
        Response::redirect('/perfil');
    }

    private function iniciar(): int
    {
        AuthMiddleware::require();

        return (int) $_SESSION['user_id'];
    }

    /** Toda escrita no perfil passa por aqui: sessão válida e token conferido. */
    private function exigirFormularioValido(Request $request): int
    {
        $userId = $this->iniciar();

        // O 419 que havia aqui era letra morta: o redirect logo abaixo
        // sobrescreve o código para 302. Quem recusa é o retorno sem escrita,
        // e agora a pessoa fica sabendo por quê.
        if (!Csrf::valido($request)) {
            Flash::erro('A página ficou aberta tempo demais e o formulário expirou. Tente de novo.');
            Response::redirect('/perfil');
        }

        return $userId;
    }

    private function falhar(string $mensagem): never
    {
        Flash::erro($mensagem);
        Response::redirect('/perfil');
    }

    /**
     * Apaga o arquivo de um avatar, aceitando apenas caminhos gerados por esta
     * classe para o próprio usuário — nunca um valor arbitrário vindo da sessão.
     */
    /**
     * A ordem aqui é deliberada: o banco primeiro, o arquivo depois.
     *
     * Se o arquivo saísse antes e a transação voltasse atrás, a conta
     * continuaria de pé com a foto apontando para o vazio. Ao contrário, o pior
     * caso é um arquivo órfão — chato, não destrutivo.
     */
    public function excluir(Request $request): void
    {
        $userId = $this->exigirFormularioValido($request);
        $usuario = $this->users->findById($userId);
        $foto = is_string($usuario['foto'] ?? null) ? (string) $usuario['foto'] : null;

        $erros = $this->perfil->excluirConta(
            $userId,
            $request->input('senha_atual'),
            $request->input('confirmacao')
        );

        if ($erros !== []) {
            Flash::erros($erros);
            Response::redirect('/perfil');
        }

        $this->removerArquivoDaFoto($userId, $foto);
        $this->auth->logout();

        // logout() destrói a sessão, e com ela o flash. Uma sessão nova e
        // anônima só para carregar a despedida até a tela de entrada.
        session_start();
        Flash::sucesso('Sua conta foi excluída. Tudo que era dela foi apagado.');
        Response::redirect('/login');
    }

    private function removerArquivoDaFoto(int $userId, ?string $caminhoPublico): void
    {
        if ($caminhoPublico === null) {
            return;
        }

        $prefixo = self::DIRETORIO_AVATARES . '/';
        if (!str_starts_with($caminhoPublico, $prefixo)) {
            return;
        }

        $nome = substr($caminhoPublico, strlen($prefixo));
        if (!preg_match('/^user_' . $userId . '_[0-9a-f]{12}\.(jpg|png|webp)$/', $nome)) {
            return;
        }

        $arquivo = dirname(__DIR__, 2) . self::DIRETORIO_PUBLICO . $prefixo . $nome;
        if (is_file($arquivo)) {
            unlink($arquivo);
        }
    }
}
