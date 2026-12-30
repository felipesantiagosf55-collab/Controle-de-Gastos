<?php
declare(strict_types=1);

namespace App\Services;

use App\Contracts\UserRepositoryInterface;
use App\Core\Entrada;

/**
 * As regras de quem é o dono da conta: nome, e-mail e senha.
 *
 * Cada método devolve a LISTA DE ERROS — vazia quer dizer que a alteração foi
 * aplicada. Nada aqui toca sessão, cabeçalho ou tela: é isso que permite
 * testar as regras sem subir um servidor.
 *
 * Duas separações valem explicação:
 *
 * - **Nome não pede senha, e-mail pede.** O nome é enfeite; o e-mail é a
 *   credencial com que se entra. Trocar o e-mail sem provar a senha deixaria
 *   quem roubou uma sessão aberta mudar o login e trancar o dono para fora.
 * - **Trocar a senha pede a senha atual**, pelo mesmo motivo, e é por isso que
 *   nenhum dos dois aceita só a sessão como prova.
 */
final class ProfileService
{
    private const MINIMO_DA_SENHA = 8;

    /** A palavra que a pessoa digita para confirmar a exclusão. */
    public const PALAVRA_DE_EXCLUSAO = 'EXCLUIR';

    /**
      * $tentativas é anulável e sem valor padrão de propósito: limpar o
      * bloqueio é um agrado, não o trabalho deste serviço, e o teste de
      * unidade passa null explicitamente em vez de a dependência sumir por
      * descuido de quem construir.
      */
    public function __construct(
        private readonly UserRepositoryInterface $users,
        private readonly ?\App\Repositories\PdoTentativaLoginRepository $tentativas
    ) {}

    /** @return string[] */
    public function trocarNome(int $userId, mixed $nome): array
    {
        $limpo = Entrada::texto($nome, 120);

        if ($limpo === null) {
            return ['Informe o seu nome.'];
        }

        $this->users->updateNome($userId, $limpo);

        return [];
    }

    /** @return string[] */
    public function trocarEmail(int $userId, mixed $email, mixed $senhaAtual): array
    {
        $usuario = $this->users->findById($userId);
        if ($usuario === null) {
            return ['Conta não encontrada.'];
        }

        if (!$this->senhaConfere($usuario, $senhaAtual)) {
            return ['A senha atual não confere.'];
        }

        $limpo = Entrada::texto($email, 190);
        if ($limpo === null || !filter_var($limpo, FILTER_VALIDATE_EMAIL)) {
            return ['Informe um e-mail válido.'];
        }

        // O e-mail só colide se for de OUTRA conta: reenviar o próprio não é erro.
        $dono = $this->users->findByEmail($limpo);
        if ($dono !== null && (int) $dono['id'] !== $userId) {
            return ['Já existe uma conta com esse e-mail.'];
        }

        if (strcasecmp($limpo, (string) $usuario['email']) === 0) {
            return [];
        }

        $this->users->updateEmail($userId, $limpo);

        return [];
    }

    /** @return string[] */
    public function trocarSenha(int $userId, mixed $atual, mixed $nova, mixed $confirmacao): array
    {
        $usuario = $this->users->findById($userId);
        if ($usuario === null) {
            return ['Conta não encontrada.'];
        }

        if (!$this->senhaConfere($usuario, $atual)) {
            return ['A senha atual não confere.'];
        }

        $nova = (string) $nova;
        $erros = [];

        if (mb_strlen($nova) < self::MINIMO_DA_SENHA) {
            $erros[] = 'A nova senha precisa ter pelo menos ' . self::MINIMO_DA_SENHA . ' caracteres.';
        }

        if ($nova !== (string) $confirmacao) {
            $erros[] = 'A confirmação da nova senha não confere.';
        }

        // Trocar a senha pela mesma dá a impressão de ter trocado e não trocou nada.
        if ($erros === [] && password_verify($nova, (string) $usuario['senha'])) {
            $erros[] = 'A nova senha é igual à atual. Escolha uma diferente.';
        }

        if ($erros !== []) {
            return $erros;
        }

        $this->users->updateSenha($userId, password_hash($nova, PASSWORD_DEFAULT));

        // Quem acabou de provar a senha atual não fica preso a um bloqueio
        // antigo — e some o bloqueio de todos os IPs, não só deste: o dono
        // pode ter sido trancado num aparelho que nem está com ele agora.
        $this->tentativas?->limparConta($userId);

        return [];
    }

    /**
     * Apagar a conta tem DOIS freios, e eles travam coisas diferentes.
     *
     * A senha prova que é o dono — não alguém numa sessão esquecida aberta. A
     * palavra digitada prova que é intencional: senha a gente digita no
     * automático, 'EXCLUIR' não. Um freio só deixaria passar um dos dois erros.
     *
     * Não há lixeira: some de vez. Por isso a tela mostra antes, em números, o
     * que vai embora.
     *
     * @return string[]
     */
    public function excluirConta(int $userId, mixed $senha, mixed $confirmacao): array
    {
        $usuario = $this->users->findById($userId);
        if ($usuario === null) {
            return ['Conta não encontrada.'];
        }

        if (!$this->senhaConfere($usuario, $senha)) {
            return ['A senha atual não confere.'];
        }

        // Comparação sem caixa: digitar a palavra é o que prova a intenção,
        // segurar o shift não.
        if (strcasecmp(trim((string) $confirmacao), self::PALAVRA_DE_EXCLUSAO) !== 0) {
            return ['Digite ' . self::PALAVRA_DE_EXCLUSAO . ' para confirmar.'];
        }

        $this->users->excluirConta($userId);

        return [];
    }

    /**
     * @param array<string, mixed> $usuario
     */
    private function senhaConfere(array $usuario, mixed $senha): bool
    {
        return password_verify((string) $senha, (string) $usuario['senha']);
    }
}
