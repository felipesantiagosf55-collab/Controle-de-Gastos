<?php
declare(strict_types=1);

namespace App\Services;

use App\Contracts\UserRepositoryInterface;
use App\Core\Termos;
use App\Repositories\PdoAceiteRepository;
use App\Seeders\CategoriaSeeder;

final class RegisterService
{
    public function __construct(
        private readonly UserRepositoryInterface $users,
        private readonly CategoriaSeeder $categorias,
        // Sem default, de propósito: quem monta o serviço tem de dizer se grava
        // a prova de consentimento ou não. Um default silencioso faria um
        // caminho novo criar conta sem registro nenhum, e ninguém notaria.
        private readonly ?PdoAceiteRepository $aceites
    ) {}

    /**
     * @return string[] lista de erros de validação (vazia se estiver tudo certo)
     */
    public function validate(
        string $nome,
        string $email,
        string $senha,
        string $confirmarSenha,
        bool $aceitouTermos = false
    ): array {
        $erros = [];

        if (trim($nome) === '') {
            $erros[] = 'Informe seu nome.';
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erros[] = 'Informe um e-mail válido.';
        } elseif ($this->users->findByEmail($email) !== null) {
            $erros[] = 'Já existe uma conta com esse e-mail.';
        }

        // mb_strlen, e não strlen: strlen conta BYTES, então uma senha de
        // 7 letras acentuadas tem 9 bytes e passaria por um mínimo de 8 —
        // enquanto o minlength="8" do navegador, que conta caracteres, a
        // recusaria. Cliente e servidor precisam falar da mesma coisa.
        if (mb_strlen($senha) < 8) {
            $erros[] = 'A senha precisa ter pelo menos 8 caracteres.';
        }

        if ($senha !== $confirmarSenha) {
            $erros[] = 'A confirmação de senha não confere.';
        }

        // O `required` do checkbox vive no navegador, e o navegador não é quem
        // manda o POST: um formulário remontado à mão chega aqui sem o campo.
        // Consentimento que só o HTML cobra não prova nada.
        if (!$aceitouTermos) {
            $erros[] = 'É preciso aceitar os Termos de Uso e a Política de Privacidade.';
        }

        return $erros;
    }

    /**
     * Cria a conta e grava, no mesmo passo, a prova de que os termos foram
     * aceitos.
     *
     * O registro fica aqui, e não no controller, para não haver caminho que
     * crie conta sem ele: quem chamar este método amanhã, de um comando de
     * linha ou de outro controller, grava o aceite sem precisar lembrar.
     */
    public function register(string $nome, string $email, string $senha, string $ip): int
    {
        $hash = password_hash($senha, PASSWORD_DEFAULT);
        $userId = $this->users->create(trim($nome), trim($email), $hash);

        // Conta nova já nasce com um conjunto de categorias utilizável.
        $this->categorias->run($userId);

        $this->aceites?->registrar($userId, trim($email), Termos::VERSAO, $ip);

        return $userId;
    }
}
