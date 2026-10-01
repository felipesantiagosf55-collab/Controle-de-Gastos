# Meus Gastos

Aplicação web para controle financeiro pessoal: cada usuário cria sua própria conta e acompanha renda, gastos fixos e variáveis em um dashboard mensal, com fechamento automático do histórico. Construída em **PHP puro (sem framework)**, seguindo uma arquitetura MVC simples, com MySQL via PDO.

## Telas

<table>
  <tr>
    <td align="center"><b>Login / Cadastro</b></td>
    <td align="center"><b>Dashboard</b></td>
  </tr>
  <tr>
    <td><img src="docs/screenshots/tela-login.png" width="380" alt="Tela de login"></td>
    <td><img src="docs/screenshots/dashboard.png" width="500" alt="Dashboard financeiro"></td>
  </tr>
</table>

## Funcionalidades

- **Multiusuário**: cada pessoa cria sua própria conta (nome, e-mail e senha) e só enxerga os próprios lançamentos — todas as tabelas são isoladas por `usuario_id`.
- **Autenticação segura**: login por e-mail (único no banco), senha com `password_hash`/`password_verify`, proteção CSRF em todos os formulários e **bloqueio automático de 15 minutos após 5 tentativas erradas** de login.
- **Foto de perfil**: upload de avatar (JPG, PNG ou WEBP, até 2 MB) direto pela barra lateral.
- **Dashboard mensal**: saldo do mês, renda vigente, lançamentos fixos e variáveis lado a lado.
- **Gastos variáveis**: lançamento rápido por descrição, categoria, valor e data.
- **Despesas fixas recorrentes**: cadastro com dia de vencimento; todo mês a aplicação gera automaticamente o lançamento correspondente (sem duplicar). Editar ou excluir uma despesa fixa também atualiza/remove o lançamento já gerado no mês corrente — meses passados, já fechados no histórico, não são alterados.
- **Renda**: controle da renda vigente, usada no cálculo do saldo e no fechamento mensal.
- **Histórico mensal**: ao virar o mês, a aplicação fecha automaticamente o mês anterior (totais de gastos, renda e saldo) e mantém o histórico consultável, em ordem decrescente.

## Tecnologias

- PHP 8.1+ (sem framework), com tipagem forte e classes `readonly`
- MySQL / PDO (com prepared statements em todas as consultas)
- HTML + CSS puro, sem build step
- Arquitetura em camadas: Controllers → Services → Repositories → PDO

## Estrutura do projeto

```text
app/
├── Contracts/       Interfaces (ex.: UserRepositoryInterface)
├── Controllers/     Recebem a requisição e coordenam o caso de uso
├── Core/            Router, Database, Config, Request, Response, AuthMiddleware
├── Migrations/      Migrações SQL versionadas e incrementais
├── Models/          Representações tipadas dos dados
├── Repositories/    Acesso ao banco de dados (PDO)
├── Seeders/         Dados iniciais (categorias, admin)
├── Services/        Regras de negócio (autenticação, cadastro, fechamento mensal)
└── Views/           Templates HTML (PHP puro)
    └── partials/    header, footer e sidebar reutilizados entre as telas

css/                 Estilos públicos
public/              Front controller (index.php) e script de migração
docs/screenshots/    Imagens usadas neste README
```

`public/index.php` é o front controller — concentra as rotas e monta as dependências (repositórios, serviços e controllers). O `index.php` da raiz apenas delega para `public/index.php`, mantendo compatibilidade com hospedagens que apontam o document root para a raiz do projeto.

## Modelo de dados

Todas as tabelas de lançamento (`lancamentos`, `rendas`, `despesas_fixas`, `historico_mensal`) possuem `usuario_id` com chave estrangeira para `usuarios`, garantindo isolamento total entre contas. A tabela `usuarios` guarda `nome`, `email` (único), `senha` (hash), `foto`, `tentativas_login` e `bloqueado_ate` (controle de bloqueio por tentativas).

## Como rodar localmente

1. Copie `.env.example` para `.env` e configure:

   ```text
   DB_DRIVER=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_NAME=meus_gastos
   DB_USER=root
   DB_PASSWORD=

   MIGRATION_TOKEN=um-token-longo-e-aleatorio
   ADMIN_LOGIN=Admin
   ADMIN_PASSWORD=Admin123
   ADMIN_EMAIL=admin@example.test
   ```

   O `.env` é ignorado pelo Git e nunca deve ser versionado.

2. Suba um servidor PHP apontando para a raiz do projeto:

   ```bash
   php -S 127.0.0.1:8000 -t .
   ```

3. Rode a migração uma única vez, usando o mesmo token definido em `MIGRATION_TOKEN`:

   ```text
   http://127.0.0.1:8000/migrate.php?token=um-token-longo-e-aleatorio
   ```

   Isso cria as tabelas, popula as categorias padrão e cria o usuário administrador inicial definido no `.env`. Depois de rodar, remova ou bloqueie o acesso público ao `migrate.php`.

4. Crie a pasta `uploads/avatars/` na raiz (com permissão de escrita) — é onde as fotos de perfil são salvas.

5. Acesse `http://127.0.0.1:8000/login` e entre com o usuário administrador, ou clique em **Criar conta** para se cadastrar.

## Rotas

| Método | Rota | Descrição |
|---|---|---|
| GET/POST | `/login` | Autenticação |
| GET | `/logout` | Encerra a sessão |
| GET/POST | `/registrar` | Cadastro de novo usuário |
| POST | `/perfil/foto` | Upload da foto de perfil |
| GET | `/dashboard` | Painel principal do mês corrente |
| POST | `/gastos` | Lança um gasto variável |
| GET/POST | `/despesas-fixas` | Lista e cadastra despesas fixas |
| POST | `/despesas-fixas/{id}/editar` | Edita uma despesa fixa |
| POST | `/despesas-fixas/{id}/excluir` | Remove uma despesa fixa |
| GET/POST | `/renda` | Define a renda vigente |
| GET | `/historico` | Histórico de meses fechados |

## Segurança

- Senhas com `password_hash` / `password_verify` (nunca em texto puro)
- Token CSRF validado em todos os formulários que alteram dados
- Bloqueio temporário de conta após tentativas de login erradas consecutivas
- Todas as consultas usam **prepared statements** via PDO
- Views escapam HTML (`htmlspecialchars`) para evitar XSS
- Cada usuário só acessa seus próprios dados, reforçado em toda consulta por `usuario_id`