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
- **Categorias próprias**: cada conta tem suas categorias, com nome e cor, divididas em despesa fixa, gasto variável e receita. Uma conta nova já nasce com um conjunto utilizável (Moradia, Mercado, Transporte, Saúde, Lazer…). Categoria com lançamentos não pode ser excluída — só arquivada, para não reescrever o histórico.
- **Gráficos**: gasto por categoria no mês, em barras ordenadas da maior para a menor, e renda x gastos dos últimos seis meses, em colunas agrupadas. São SVG gerados no servidor: sem CDN, sem JavaScript e funcionam offline.
- **Dashboard mensal**: saldo do mês, renda vigente, lançamentos fixos e variáveis, agrupados pelo tipo da categoria.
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

public/              ÚNICA pasta exposta na web (document root)
├── index.php        Front controller
├── migrate.php      Script de migração (protegido por token)
├── css/             Estilos
├── fonts/           IBM Plex Sans e Mono (hospedadas aqui, sem CDN)
└── uploads/avatars/ Fotos de perfil enviadas pelos usuários
docs/screenshots/    Imagens usadas neste README
```

`public/index.php` é o front controller — concentra as rotas e monta as dependências (repositórios, serviços e controllers).

> **O document root do servidor precisa apontar para `public/`, nunca para a raiz do projeto.**
> Fora de `public/` ficam o `.env`, o `.git/`, o código em `app/` e as migrações SQL. Se o servidor
> for apontado para a raiz, todo esse conteúdo passa a ser baixável pelo navegador — inclusive as
> credenciais do banco. O `.htaccess` da raiz nega todo acesso como rede de proteção, mas o servidor
> embutido do PHP (`php -S`) ignora `.htaccess`: com ele, use sempre `-t public`.

## Fuso horário

`APP_TIMEZONE` no `.env` define o fuso da aplicação. O padrão é
`America/Sao_Paulo`, e um valor inválido cai nele com um aviso no log em vez de
derrubar o app.

Não é preciosismo. Sem isso o PHP usa o fuso do `php.ini`, que no XAMPP vem
`Europe/Berlin` e numa hospedagem costuma vir UTC — nenhum dos dois onde o
usuário está. Berlim está 4 horas à frente de São Paulo, então **a partir das
20h o PHP já virou o dia**:

- o campo Data do formulário de gasto nasce com a data de amanhã;
- no último dia do mês, à noite, o painel pula para o mês seguinte;
- o fechamento mensal pode fechar um dia antes;
- o aviso de fatura chega um dia adiantado.

O banco é o outro lado do mesmo problema. `data_competencia` vem do PHP e
`criado_em` vem do `CURRENT_TIMESTAMP` do MySQL, que tem o fuso **do servidor de
banco** — numa hospedagem, quase nunca o mesmo. Por isso `Database::connection()`
roda um `SET time_zone` com o deslocamento atual do PHP, e o banco de teste faz
o mesmo, pelo mesmo motivo que fixa o `sql_mode`.

O deslocamento vai no formato numérico (`-03:00`) e não como nome de fuso:
`SET time_zone = 'America/Sao_Paulo'` exige as tabelas de fuso carregadas no
servidor, o que boa parte das instalações não tem.

Quem acrescentar um ponto de entrada em `public/` precisa chamar
`Relogio::aplicar()` nele. Há teste que cobra isso — esquecer reintroduziria o
bug só naquele caminho, e ninguém perceberia até alguém lançar um gasto tarde
da noite por ali.


## Desenvolvimento

O **runtime não tem dependência nenhuma**: o autoloader é próprio e a aplicação
sobe no XAMPP sem `composer install`. O Composer existe só para as ferramentas
de desenvolvimento.

```bash
composer install     # só para rodar testes e análise estática
composer test        # PHPUnit
composer stan        # PHPStan, nível 7
composer check       # os dois
```

Os testes se dividem em dois grupos:

- `tests/Unit` — lógica pura, roda em qualquer lugar: o parser de dinheiro, o
  roteador, a paleta e a geração dos SVG.
- `tests/Integration` — precisa do MySQL. Usa um banco **separado**,
  `<DB_NAME>_test`, recriado do zero a partir das migrações a cada execução;
  nunca toca o banco da aplicação. Sem MySQL no ambiente, cada teste se marca
  como *skipped* em vez de falhar.

### Integração contínua

`.github/workflows/testes.yml` roda lint, PHPStan e PHPUnit a cada push e pull
request, em PHP 8.2 e 8.3. O banco dos testes de integração é um serviço
MariaDB — e não MySQL, porque MariaDB é o que vem no XAMPP: o CI testa o mesmo
banco que a aplicação usa de verdade.

Em CI não existe `.env`, então `BancoDeTeste` também lê variáveis de ambiente,
e elas ganham do arquivo quando as duas existem.

#### Modo estrito no banco de teste

O MariaDB do XAMPP roda sem `STRICT_TRANS_TABLES`; o do CI e o da hospedagem
rodam com ele. A diferença não é cosmética: um valor fora de um `ENUM` é aviso
num lado e exceção no outro, então um teste podia passar na máquina e quebrar
depois de subir — foi exatamente o que aconteceu na primeira execução do CI,
com sete erros 1265 que aqui não apareciam.

Por isso `BancoDeTeste` fixa o `sql_mode` estrito ao abrir a conexão. Vale a
pena mesmo com o código da aplicação correto: sem isso o Windows volta a
esconder esse tipo de erro até produção.

#### Como uma falha chega até aqui

O log do Actions é privado num repositório privado, mas as anotações são
públicas. O PHPUnit grava um JUnit e um passo o transforma em anotações com
arquivo, linha, teste e mensagem — a falha aparece na própria linha do código
no pull request, sem precisar abrir o log.

Há também um passo que conecta no banco antes dos testes. Sem ele o CI consegue
ficar verde sem testar quase nada: quando o banco não sobe, os testes de
integração se pulam sozinhos e a suíte ainda sai com código 0.

## Interface

Três decisões explicam o visual, e vale conhecê-las antes de mexer no CSS:

- **Cor pertence ao dado.** A interface é monocromática de propósito: botão, link e
  navegação são tinta sobre papel. As oito cores da paleta só aparecem nos gráficos e
  nas bolinhas de categoria, onde significam alguma coisa. É o que faz as categorias
  saltarem — nada em volta disputa com elas.
- **Todo valor em dinheiro usa a mesma régua:** IBM Plex Mono, `tabular-nums`,
  alinhado à direita. É isso que faz a vírgula decimal cair na mesma coluna numa
  lista de lançamentos. Vale também para os rótulos dentro dos SVG.
- **O raio de borda carrega hierarquia:** zero nas linhas de tabela, 6px no que se
  clica, 14px no que é painel. Um raio só para tudo achata a hierarquia.

### Uma tela de 404 que responde 404

O que mais importa nesta tela não é o texto, é o cabeçalho. Página de erro que
responde **200** parece certa na tela e mente para todo o resto: buscador
indexa, monitoramento não acusa, cliente HTTP acha que achou. É o engano mais
comum deste tipo de tela, e não aparece olhando. `Response::view()` ganhou um
`$status` opcional, definido ANTES do `require` — depois do primeiro `echo` o
cabeçalho já foi e `http_response_code()` falha calada.

**A tela não repete o endereço pedido, e isso é deliberado.** Escapar resolveria
o XSS, mas não o outro problema: alguém monta
`/sua-conta-foi-bloqueada-ligue-0800-xxx`, tira print, e o site parece estar
dizendo aquilo. O ganho seria pequeno — a barra de endereço já mostra o que foi
digitado.

A navegação fica, ao contrário da tela de aceite: aqui todo item do menu
funciona, e é por ele que a pessoa sai. Os atalhos são links de texto porque
este projeto não tem link com cara de botão em tela nenhuma; página de erro não
é lugar de estrear padrão visual. Eu escrevi `class="botao"` na primeira versão
e a classe não existia.

**Um teste que mentia.** A garantia de não repetir o endereço estava coberta por
um teste que montava o `Request` direto e nunca tocava em `$_SERVER`. Pus uma
view que ecoava `REQUEST_URI` para ver o teste falhar, e ele passou verde: a
view imprimia string vazia. Falsa confiança exatamente na propriedade que eu
tinha acabado de chamar de mais importante. Com `$_SERVER['REQUEST_URI']`
preenchido no auxiliar, a mesma mutação falha e nomeia a isca.

O 404 do feed `.ics` continua à parte, em texto puro: um cliente de calendário
não quer HTML, e lá o 404 é medida de privacidade — um 403 confirmaria que o
endereço existe.

### Conformidade com a LGPD, sem teatro

Três páginas públicas — `/privacidade`, `/termos`, `/cookies` —, consentimento
registrado no cadastro. Públicas de propósito: exigir
login para ler a política de privacidade seria escondê-la de quem ainda está
decidindo se cria conta.

**A política descreve este sistema, não um sistema genérico.** Levantar o que
é coletado antes de escrever mudou o texto em dois pontos que um modelo pronto
não teria:

- O **backup geral** grava nome, e-mail e todos os lançamentos de todas as
  contas num JSON legível. Está dito na política, com todas as letras.
- O **link de calendário** (`/agenda.ics`) entrega apelidos de cartão e datas
  de fatura a quem tiver a URL, sem senha — é assim que um aplicativo de
  calendário consegue ler. Também está dito, junto de como revogá-lo.

Uma política que omitisse esses dois não seria mais curta: seria falsa.

**Não há aviso de cookies, e isso foi uma decisão, não um esquecimento.** O
site tem um cookie, o de sessão, e nenhum script de terceiro — conferido no
código, não suposto: o único `setcookie` do projeto é o que APAGA a sessão no
logout. Cookie essencial não pede consentimento; a base legal é a execução do
contrato.

O aviso existiu por um dia. Tinha *Aceitar todos* e *Rejeitar todos*, e a
Política de Cookies explicava honestamente que nenhum dos dois mudava coisa
alguma. Rotular com honestidade um controle inútil não o torna útil: um
"Rejeitar todos" que não rejeita nada ensina a clicar em caixa de consentimento
sem ler, e esse hábito cobra caro no site seguinte, que tem rastreamento de
verdade.

Ele também já tinha cobrado aqui: foi preciso calá-lo na tela de aceite porque
cobria as saídas de quem não quer concordar com os termos. Aquilo parecia
ajuste de layout; era ruído colidindo com sinal.

**O que o aviso prometia, um teste cumpre.** A defesa que eu alegava para ele —
"obriga quem introduzir rastreamento a perguntar antes" — não se sustentava:
quem colasse uma tag de analytics simplesmente não chamaria o gancho, e o
banner seguiria na tela sem efeito. Banner nunca pegou ninguém.

`tests/Unit/SemRastreamentoTest.php` pega. Ele varre views, CSS e JS e quebra o
CI se aparecer `src`/`href` para outro domínio, um `@import` de fonte externa,
ou um `setcookie` fora da linha do logout — essa última verificada por
`token_get_all`, porque a primeira versão procurava a palavra e acusou o próprio
comentário que explica a regra. Teste que dispara em documentação ensina a parar
de documentar.

Provado com quatro mutações: tag do Google Tag Manager, `@import` do Google
Fonts, `setcookie` novo numa view, e o `setcookie` do logout passando a gravar
valor. Os quatro ficam vermelhos, nomeando arquivo e domínio.

**O limite, dito de frente:** isso pega a forma como rastreamento de fato entra
num projeto — uma tag colada, um import, um pixel. Não pega JavaScript que
monte a URL em tempo de execução. Contra isso não há teste de texto que valha;
vale revisão. Verde aqui não é garantia.

O gancho `window.cookiesNaoEssenciais()` fica, porque é barato e porque dá a
quem for introduzir algo não essencial um lugar para perguntar. No dia em que
isso acontecer, o aviso volta — com botões que fazem alguma coisa.

**O consentimento é validado no servidor.** O `required` do checkbox vive no
navegador, e o navegador não é quem manda o POST. Testado burlando o
`required` pelo console: o servidor recusou, devolveu nome e e-mail sem
remarcar o aceite, e nenhuma conta foi criada.

O checkbox nasce desmarcado, e o `checked` é condicional — ele só volta quando
OUTRO campo falhou e a pessoa já tinha marcado. Aceite pré-marcado não é
consentimento (art. 8º, §4º: tem de ser inequívoco), e esse é o tipo de regressão
que ninguém vê: a tela continua bonita.

**Onde o aceite é gravado, e por quanto tempo.** `aceites_de_termos` guarda
usuário, e-mail, versão, IP e data. A versão vem de `App\Core\Termos::VERSAO`,
porque um registro sem ela prova um "sim" a um texto desconhecido. A gravação
mora em `RegisterService::register()`, e não no controller, para não existir
caminho que crie conta sem ela.

A FK é `ON DELETE CASCADE`, e isso foi uma escolha entre dois artigos. Guardar a
prova favorece o art. 8º, §1º; apagá-la favorece o art. 16 e o direito à
eliminação. Ganhou apagar: sem dado tratado, não resta nada que aquele
consentimento autorize, e manter o e-mail de uma conta excluída seria reter
dado pessoal sem finalidade.

**O controlador vem do `.env`, não do código.** `LEGAL_CONTROLADOR`,
`LEGAL_CONTATO` e `LEGAL_FORO`. São configuração de quem publica — duas
instalações do mesmo programa têm controladores diferentes — e o repositório é
público: nome e e-mail de uma pessoa real não têm por que entrar no histórico
do Git. Em branco, as páginas mostram um aviso de pendência em vez de inventar
um nome; um controlador fictício é pior que nenhum, porque dá aparência de
conformidade a um documento que não cumpre o art. 9º.

Isso saiu de um erro do PHPStan, não de bom senso: com as constantes vazias,
`identificado()` era sempre falsa, e o analisador apontou código morto. O erro
estava certo pelo motivo maior — aquilo não era código.

**O que ficou de fora, e por quê.** O pedido mencionava checkbox também no
login. Não pus: consentimento se colhe uma vez, no cadastro; repetir a cada
login é atrito sem valor probatório, e um "aceite" que a pessoa clica mil vezes
para conseguir entrar não é inequívoco, é pedágio.

**Quem já tinha conta também é perguntado.** O checkbox do cadastro só alcança
quem se cadastra depois dele; quem já estava dentro passava ileso. Um guarda no
bootstrap desvia para `/aceite` quem não tem registro — e também quem aceitou
uma versão que já não vale, que é o que torna verdadeira a promessa da política
de pedir o aceite de novo quando o texto muda. Subir `Termos::VERSAO` basta.

O critério é igualdade, não ordem: qualquer versão diferente da que está em
vigor volta a perguntar. Comparar "maior" entre strings de versão é
precisamente onde esse tipo de código erra.

**Discordar não pode custar os dados.** Um aviso que bloqueia tudo transforma
"não concordo" em "perdi meus arquivos", e os direitos do art. 18 não dependem
de concordar com coisa alguma. Então exportar, ver o perfil, excluir a conta e
sair continuam de pé com o aceite pendente, e a própria tela aponta para eles.
Um teste percorre essa lista e exige que cada caminho exista no roteador: uma
entrada mal escrita não protege nada e parece que protege.

A comparação de rota é exata, não "começa com" — liberar `/perfil` não pode
abrir `/perfil/senha` junto.

**A tela não desenha a navegação.** Com quase toda rota
voltando para o próprio aviso, um menu ali seria feito de itens que não levam a
lugar nenhum: parece saída e não é. O layout ganhou `$semNavegacao`, a mesma
tela nua que o login usa, e as saídas que funcionam ficam no corpo da página.

Essa tela foi também o que expôs o problema do aviso de cookies: foi preciso
calá-lo ali para não cobrir as saídas, e pouco depois o aviso saiu do site
inteiro, pelo motivo descrito acima.

**O aceite antigo não é apagado quando um novo chega.** Os registros se
acumulam, então dá para dizer a que texto a pessoa disse sim e quando. Um
registro que fosse sobrescrito guardaria estado, não prova.

### Um passo a passo que se cala onde a tela já fala

Quem cria conta cai num painel vazio e não tem como adivinhar que a competência
do cartão decide o mês da fatura. Agora um passo a passo escurece a tela,
acende uma parte por vez e explica, em `public/js/guia.js` — JavaScript puro,
sem dependência nova, sem passo de build.

O desenho veio de um guia que já roda noutro projeto meu, e três decisões dele
valeram a cópia:

**Passo cujo elemento não está na tela é pulado.** Não é tolerância a erro: é o
que faz um roteiro servir a telas que mudam de estado. O roteiro da conta nova
tem 5 passos escritos e mostra 4 no desktop e 3 no celular, porque os dois
menus — o da barra lateral e o do celular — estão os dois na lista e cada
aparelho fica com o seu. Em `/importar`, sem cartão cadastrado, o passo que
explica a escolha do cartão não aparece.

**`quando` escolhe o roteiro pelo que está na tela**, então a mesma rota pode
ter roteiros diferentes. O painel tem dois: um para a conta que ainda não
lançou nada — onde o cartão de saldo é um convite, não um saldo — e outro para
a conta com movimento. Falar de "o que sobrou" para quem não tem nada seria
descrever uma tela que a pessoa não está vendo.

**O auto-abrir só marca "visto" se a gravação der certo.** Ele abre uma vez por
navegador, no painel. Com o `localStorage` bloqueado, marcar antes de conferir
faria o guia abrir em toda visita.

O holofote é um truque de uma linha: `box-shadow: 0 0 0 3px <cor>, 0 0 0 200vmax
rgba(...)`. O escuro é a sombra do próprio retângulo, e o buraco iluminado é o
retângulo. Sai mais barato que recortar uma máscara.

Duas coisas foram **cortadas** depois de ver na tela:

- O roteiro de `/historico` saiu inteiro. Aquela tela abre com dois parágrafos
  que já explicam o retrato mensal e a reabertura, quase com as mesmas
  palavras que eu tinha escrito. Tour que repete a página ensina a pessoa a
  fechar o próximo.
- Em `/cartoes`, o primeiro passo repetia a introdução da própria tela e saiu.
  O passo da competência foi reescrito para acrescentar o que a tela não diz:
  a regra pode mudar depois, e o que já foi importado fica no mês em que
  entrou.

Uma regressão que eu mesmo criei e corrigi: no rodapé da folha do celular o
terceiro item passou a dar 345px de conteúdo em 326px disponíveis, cortando o
"Sair". O guia leva a linha inteira — é o item que destoa dos outros dois e o
mais útil para quem acabou de chegar.

O modo de falhar deste recurso é silencioso: renomear uma classe numa view não
quebra nada, só apaga um passo. `tests/Unit/RoteiroDoGuiaTest.php` fecha esse
buraco — lê os seletores de dentro do `guia.js` e exige que cada um exista na
view da rota. Trocando `.tabelas-lista` por `.tabelas-listas`, o teste falha.

Verificado na tela, com uma conta criada na hora: abre sozinho na primeira
visita e não na segunda; nos quatro passos o alvo fica inteiro na tela e a
caixa não cobre o que aponta; funciona nos dois temas; no celular a folha
"Mais" fecha quando o guia abre; e em `/perfil`, que não tem roteiro, o botão
não aparece.

### O cinza que não servia para texto

O commit anterior corrigiu o contraste de um bloco novo e deixou anotado que
`--tinta-fraca` era usada como cor de texto em outros pontos. Esta é a passada
nesses pontos — e eram **sete**, não os cinco que eu tinha contado de cabeça:
faltavam o `th` de todas as tabelas e o texto do botão de excluir.

Medido contra as duas superfícies da folha, nos dois temas:

| token | claro (cartão / página) | escuro (cartão / página) |
|---|---|---|
| `--tinta-fraca` | 3,22:1 / 3,08:1 | 3,75:1 / 4,03:1 |
| `--tinta-media` | 6,44:1 / 6,17:1 | 6,46:1 / 6,94:1 |
| `--tinta` | 15,36:1 / 14,72:1 | 13,34:1 / 14,33:1 |

A fraca falha os 4,5:1 **nos dois temas** — o escuro chega mais perto, mas não
passa. Os sete usos foram para `--tinta-media`:

| onde | o que é |
|---|---|
| `th` | cabeçalho de toda tabela do site |
| `.dica` | texto de ajuda sob os formulários |
| `.vazio` | "nada lançado neste mês" |
| `.grafico-vazio` | gráfico sem dados |
| `tr.arquivada td` | linha de categoria arquivada |
| `td.acoes button.perigo` | o rótulo "Excluir" |
| `td.ciclo small` | "(em 16 dias)" na tela de cartões |

#### O que isso não estragou

A preocupação legítima era achatar a hierarquia: se tudo que era fraco vira
médio, texto secundário deixa de parecer secundário. Não acontece, porque os
degraus continuam distantes — a linha arquivada ficou em 6,44:1 contra 15,36:1
de uma linha normal, ainda claramente mais apagada, só que agora legível.
Conferido na tela, nos dois temas.

A fraca continua existindo, para o que não é texto: o contorno do avatar no
hover e um fundo de separador, onde 3:1 basta.

#### A exceção que eu não abri

Acima de 3:1, aquele cinza passaria em **texto grande** (24px, ou 18,66px em
negrito). Não há texto grande em cinza nesta folha — os sete usos eram de 13 a
15px —, então a regra que entrou é simples: a fraca não é cor de texto. O
teste em `PaletaTest` falha se um `color: var(--tinta-fraca)` voltar, e o
comentário dele diz que o lugar de abrir a exceção é ali, de propósito.

### Gasto por cartão, e a soma fecha

Com o vínculo gravado, o dashboard mostra onde o gasto do mês foi parar:

```
Nubank         R$ 620,00   56%  ████████████████████████
Mercado Pago   R$ 310,50   28%  ████████████
Sem cartão     R$ 180,00   16%  ███████
```

Três decisões que parecem detalhe e não são.

**A faixa "Sem cartão" existe.** A consulta usa `LEFT JOIN`, então o que foi
digitado à mão — e o que veio de um cartão depois excluído — entra num grupo
sem nome em vez de ficar de fora. As três faixas somam R$ 1.110,50, que é o
total do mês no topo da tela. Uma divisão que não fecha com o total é pior que
divisão nenhuma: a pessoa procuraria o dinheiro que falta.

**O resto vai por último, mesmo sendo o maior.** Descobri a questão errando um
teste: com um cartão excluído, "Sem cartão" vira a maior faixa e liderava a
lista. Num bloco chamado "gasto por cartão", quem lê compara cartão com
cartão, e o resto na frente atrapalha essa leitura. A ordenação virou
`(c.nome IS NULL), total DESC`, e tem teste com o resto sendo o maior.

**Barras, e todas da mesma cor.** Barras em vez de pizza porque são duas ou
três faixas e comparar comprimentos numa linha de base comum é mais fácil que
comparar ângulos. Mesma cor porque aqui a cor não identifica ninguém — cada
linha tem o nome escrito do lado. Cor por cartão gastaria a paleta categórica,
que o gráfico de categorias usa de verdade, para distinguir o que o texto já
distingue.

O bloco some inteiro quando nenhum cartão aparece no mês: senão, quem não usa
cartão veria uma linha só repetindo o total que já está no topo.

#### Um erro de contraste meu, e um que já estava lá

Escrevi o texto de apoio com `--tinta-fraca`. Medido contra o fundo claro:
**3,1:1**, abaixo dos 4,5:1 que esta folha diz seguir para texto. Troquei por
`--tinta-media`, que dá 6,2:1 e continua lendo como secundária. Medido nos dois
temas depois da troca:

| | claro | escuro |
|---|---|---|
| texto de apoio | 6,17:1 | 6,94:1 |
| nome do cartão | — | 14,33:1 |
| barra contra o trilho | 3,43:1 | 3,22:1 |

Texto acima de 4,5:1, barra acima de 3:1, que é o piso para elemento gráfico.

Ao medir, vi que `--tinta-fraca` também é usada como cor de texto em outros
pontos da folha (`.dica`, `.vazio`, `td.ciclo small`, `tr.arquivada td`,
`.grafico-vazio`). Esses estão nos mesmos 3,1:1. **Não mexi neles** — é
conserto de outro tamanho, que merece sua própria passada e medição.

### A regra está no cartão, não no arquivo

O mês de uma fatura importada vinha de um palpite: o mês onde estava a maioria
das compras. Acerta bastante e erra calado, porque a resposta certa **não está
no arquivo** — está em como a pessoa paga aquele cartão.

Agora cada cartão guarda com qual salário ele é pago, e a importação pergunta
de qual cartão é o arquivo. São duas contas em sequência, separadas de
propósito, porque cada uma erra de um jeito diferente:

```
compras + dia de fechamento  ->  em que mês a fatura fechou
mês do fechamento + regra    ->  com qual salário ela é paga
```

Os dois cartões que motivaram isto, com o mesmo arquivo de compras:

| cartão | fecha | regra | fatura fecha em | conta em |
|---|---|---|---|---|
| Nubank | dia 14 | mês do fechamento | 14/12 | dezembro |
| Mercado Pago | dia 05 | mês anterior | 05/01 | dezembro |

#### Onde o palpite errava

Medido na tela, com o mesmo arquivo — quatro compras do Nubank, três em
novembro e uma em 12/12:

| | mês escolhido |
|---|---|
| sem dizer o cartão (palpite da maioria) | novembro |
| dizendo "Nubank" (regra) | **dezembro** |

A fatura fecha em 14/12 e é paga com o salário de dezembro, então novembro
estava errado — e errado em silêncio, que é o pior tipo. O palpite continua
existindo, para o extrato que não é de cartão e para a fatura de onde não dá
para deduzir o fechamento.

Reparei ao escrever o teste que, para um cartão que fecha dia 05 com regra
"mês anterior", palpite e regra **dão a mesma resposta**: o ciclo 06/11–05/12
é quase todo novembro, e "mês anterior ao fechamento" também é novembro. Era
por isso que o palpite parecia funcionar. A divergência aparece em cartão de
fechamento alto, e o primeiro arquivo que montei para demonstrar não
demonstrava nada.

#### O dia 31 de fevereiro

Cartão pode fechar dia 31, e fevereiro não tem dia 31. A comparação "a compra
é depois do fechamento?" encurta o dia para o último do mês antes de comparar;
sem isso, um cartão que fechasse dia 30 jogaria a compra de 28/02 para a
fatura de março.

#### Apagar o cartão não apaga o que foi gasto nele

A confirmação de excluir cartão já prometia isso em texto. Com `CASCADE` na
chave estrangeira a promessa seria mentira, e apagar um cartão levaria junto
meses de gasto já conferido — por isso `ON DELETE SET NULL`: o vínculo some, o
dinheiro gasto fica. Confirmado na tela: cartão excluído, os R$ 490,00 de
dezembro de pé.

### Reabrir um mês que já fechou

O fechamento é automático: todo mês anterior ao corrente fecha sozinho na
primeira visita. Isso virou parede para a fatura de cartão — a que fecha dia 05
só existe no dia 06, quando o mês que a paga já está trancado.

Agora o histórico tem **Reabrir** e **Fechar de novo**. O fluxo inteiro:

```
dezembro fecha sozinho  →  Reabrir  →  importar a fatura  →  Fechar de novo
                                                             (totais refeitos)
```

Reabrir é barato porque `historico_mensal` é um **retrato calculado**: fixos,
variáveis, renda, saldo e status saem todos de `lancamentos` e `rendas`. Fechar
de novo refaz a conta do zero, então nada se perde no caminho. Enquanto o mês
está reaberto a tela **não mostra os totais guardados** — eles são de antes e
vão mudar; exibi-los seria mostrar número que já se sabe que não vale.

#### Por que uma marca na linha, e não apagar a linha

O primeiro desenho era apagar o registro: sem linha, mês aberto. Só que o
fechamento automático fecha todo mês vencido **sem registro** — a reabertura
duraria até a próxima página carregar. Com a linha de pé e `reaberto_em`
preenchido, o serviço sabe que a abertura foi pedida por alguém e não a desfaz
pelas costas.

Isso divide o serviço em duas listas, e a diferença entre elas é toda a
reabertura: o mês reaberto **não está fechado** (ganha as despesas fixas que
faltarem, como qualquer mês aberto), mas **tem registro** (o passo que fecha os
vencidos pula ele).

#### O que a mutação revelou

Removi a trava e **nenhum teste quebrou**. O que segurava a reabertura não era
ela — era o `INSERT IGNORE` do fechamento batendo no `UNIQUE (usuario_id,
mes_referencia)`: o serviço tentava fechar e não acontecia nada. Dois
mecanismos, um deles acidental.

A trava ficou, por dois motivos: declarar a intenção em vez de depender do
efeito colateral de outra regra (trocar aquele `INSERT IGNORE` por um upsert,
melhoria plausível para "recalcular ao fechar", destrancaria o mês reaberto sem
ninguém perceber), e não refazer a consulta de totais de cada mês reaberto em
toda requisição para jogar o resultado fora.

E entrou um teste para o mecanismo que estava descoberto: o fechamento
automático **não sobrescreve** um retrato que já existe. Removendo os dois ao
mesmo tempo, o teste falha — que é o comportamento que importa.

#### Um efeito colateral do commit anterior, corrigido aqui

Com o mês valendo para o arquivo inteiro, um mês fechado recusava **uma
mensagem por linha** — numa fatura de cinquenta compras, cinquenta avisos
dizendo a mesma coisa. Agora a verificação acontece antes do laço e sai um
aviso só, apontando o caminho: reabra no histórico.

#### Medição no celular

A coluna de ações é a quinta da tabela, que já rolava de lado antes dela. Num
telefone de 320px: a tabela rolava 329px, a coluna levou para 489px — 160px só
para um botão. Deixando o rótulo quebrar em duas linhas abaixo de 36rem, cai
para **440px**, e o alvo de toque fica mais alto em vez de mais baixo (63×62,
contra os 44 mínimos). No desktop nada muda: 113×44 numa linha, sem rolagem.

### A fatura conta num mês só, e o dia da compra não se perde

Dois cartões com regras diferentes mostraram que `lancamentos` tinha **uma data
fazendo dois trabalhos**: quando o gasto aconteceu e em que mês ele pesa. Para
pix e dinheiro é a mesma coisa. Para fatura de cartão não é.

O caso concreto: um cartão que fecha dia 05 é pago com o salário do mês
anterior. A fatura que fecha em 05/01 traz compras de 06/12 a 05/01, e todas
saem do salário de dezembro. Gravando a data de cada compra como competência,
a mesma fatura caía **rachada em dois meses** e nenhum dos dois batia com o que
saiu do bolso.

Agora são duas colunas: `data_competencia` é o mês em que o gasto conta,
`data_compra` é o dia em que ele aconteceu. `data_compra` é NULL no lançamento
digitado à mão, onde as duas são a mesma coisa — por isso a coluna é anulável,
em vez de repetir a competência em cada linha que já existia.

Na tela de importar, o mês vale para o **arquivo inteiro** e vem escolhido por
um palpite: o mês onde está a maioria das compras, ignorando os créditos
(pagamento da fatura não é compra, e deixá-lo votar puxaria o palpite para o
mês em que a fatura foi paga). Empate vai para o mais recente. É um palpite
sobre o conteúdo do arquivo, e dá para trocar antes de confirmar.

Medido com uma fatura de teste que atravessa a virada do ano — quatro compras
de dezembro, duas de janeiro:

| | antes | agora |
|---|---|---|
| dezembro | 4 lançamentos | **6 lançamentos, R$ 605,20** |
| janeiro | 2 lançamentos | 0 |
| dia da compra | era a competência | guardado em `data_compra` |

#### A armadilha que isso abriu, e que o teste pegou

Escolher o mês faz toda linha da fatura dividir a mesma competência. A chave de
duplicata usava a competência — então **duas compras iguais em dias diferentes**
("Padaria R$ 24,50" em 27/12 e em 04/01) viravam a mesma coisa, e uma sumiria
calada. A chave passou a ser a data real: `COALESCE(data_compra,
data_competencia)`.

No `WHERE` são dois ramos de `OR` em vez de `COALESCE`, para cada um usar o seu
índice — `COALESCE(...) BETWEEN` força varredura da tabela.

#### Editar mexe na data que a pessoa está vendo

A lista mostra o dia da compra. Então editar corrige **esse** dia, e a
competência fica onde está: sem essa distinção, arrumar o dia de uma compra
mudaria calado o mês em que ela pesa, e o total de dezembro mudaria porque
alguém corrigiu um dia. No lançamento comum nada muda — a data editada é a
competência, como sempre foi.

A ordem do `SET` no `UPDATE` importa e está comentada no código: as atribuições
valem da esquerda para a direita e cada uma enxerga as anteriores já aplicadas.
É a mesma pegadinha que já tinha mordido em `tentativas_login`.

#### O que foi junto

O arquivo exportado ganhou a coluna **"Mês de competência"**, senão uma fatura
exportada teria linhas de 03/01 dentro do período de dezembro sem nada
explicando por quê. O `ExportacaoService` prometia em comentário que o arquivo
volta pelo `/importar` e isso não tinha teste; agora tem.

O nome do mês por extenso estava copiado em `dashboard.php` e `historico.php`, e
a tela de importar seria a terceira cópia — virou `App\Core\Mes`. Não usa
`IntlDateFormatter` de propósito: a extensão `intl` não é garantida na
hospedagem.

#### O que ainda não funciona

O mês **fechado** continua recusando. Como todo mês anterior ao atual é fechado
sozinho, importar uma fatura em janeiro para dezembro ainda esbarra nisso. É o
próximo passo, e a boa notícia é que `historico_mensal` é um retrato calculado:
reabrir não perde nada, basta apagar a linha e deixar o próximo fechamento
recalcular.

### Dois gráficos grandes, não quatro quadrantes

Os gráficos do painel ficam um embaixo do outro. A mudança é de uma linha, mas
é sobre **tamanho**, não sobre arrumação.

Lado a lado, cada cartão ficava com 502px dentro do container de 1088px. O SVG
tem `viewBox` de 620 de largura, então ele encolhia para **0,73** — e o rótulo
escrito com 13px chegava à tela com **9,5px**, menor que qualquer outro texto
da página. Empilhado, o cartão vai a 1024px, o mesmo desenho sobe para **1,57**
e a barra da maior categoria passou de 263px para 678px de comprimento, que é
exatamente o que se compara num gráfico de barras.

Medido em quatro larguras, com os mesmos dados:

| largura | cartão | escala | rótulo | rolagem dentro do cartão |
|---|---|---|---|---|
| 1280 e acima | 1024px | 1,57 | 20,4px | 0 |
| 768 | 713px | 1,07 | 13,9px | 0 |
| 375 | 335px | 0,568 | 7,4px | 66px |
| 320 | — | — | — | 122px |

As duas últimas linhas são idênticas às de antes: **no celular já era uma coluna
só**, então empilhar não mudou nada lá.

#### A alternativa que foi testada e recusada

A 1,57 o rótulo do gráfico fica com 20,4px, maior que o `h2` do próprio cartão.
A saída óbvia seria limitar a escala (`max-width` no svg), e ela foi colocada na
tela para comparar: a 1,29 o texto cai para 16,8px, mas o gráfico encolhe para
800px e sobram ~100px vazios de cada lado. Fica mais contido e **menor** — o
oposto do pedido. Entre texto generoso e gráfico pequeno, ganhou o gráfico.

Aumentar o `viewBox` em vez disso resolveria o tamanho do texto sem perder a
largura, mas é o mesmo SVG que serve o celular: com 900 de `viewBox`, a escala
lá cairia de 0,568 para 0,39 e o rótulo iria a 5,1px. Serviria a dois tamanhos
de tela que não cabem no mesmo desenho, e o preço seria pago pelo celular.

#### Por que `1fr` e não `auto-fit`

`auto-fit` é o reflexo de quem escreve uma grade, e era o que estava ali. Numa
tela larga ele volta a caber em duas colunas e desfaz tudo isto. Uma coluna é a
decisão, não o que sobra quando não cabem duas — e `GraficosEmpilhadosTest`
reclama se alguém trouxer o `auto-fit` de volta numa limpeza futura.

Esse teste encontrou um erro nele mesmo logo de cara: a regra CSS explica em
comentário por que *não* usa `auto-fit`, e a primeira versão da asserção leu
essa frase como se fosse código. Agora ela tira os comentários antes de olhar.

### Sondar a hospedagem antes de escrever o código

`public/sonda.php` existe para responder uma pergunta que a documentação da
InfinityFree não responde: **dá para mandar e-mail daqui, e por qual caminho?**

```
/sonda.php?token=SEU_SONDA_TOKEN
```

O que se acha sobre isso são posts de fórum, de datas diferentes, que se
contradizem — uns dizem que `allow_url_fopen` está ligado, outros que não; uns
que a porta 465 sai, outros que só a 587. Em vez de escolher em qual acreditar
e descobrir o erro no meio da implementação, a página mede na conta de verdade.

Ela reporta a versão do PHP, se existem `curl`, `openssl`, `mbstring` e
`pdo_mysql`, se `allow_url_fopen` e `mail()` estão disponíveis, se a saída pela
443 funciona (por cURL e por `file_get_contents`) e se as portas 587 e 465
abrem. No fim, diz qual dos três caminhos está disponível.

#### Três decisões dentro dela

**Nenhuma chave de API, e não precisa haver.** Bater em `api.brevo.com` sem
credencial devolve **HTTP 401** — e 401 já responde a única pergunta que
importa: a requisição chegou lá. Guardar chave num arquivo temporário, em
servidor compartilhado, seria risco sem contrapartida.

**Um host de controle junto com o destino.** Sem ele uma falha é ambígua: pode
ser "esta conta não sai para lugar nenhum" ou "este serviço está na lista de
bloqueados" — e as duas pedem soluções opostas. Testando `example.com` ao lado,
a diferença aparece na hora.

**Nada de `phpinfo()` inteiro**, que despeja caminhos e variáveis de ambiente.
Só se pergunta o que decide a escolha.

Uma sutileza do relatório: na porta 465 o TLS é implícito, o servidor espera o
handshake e **não diz nada em texto puro**. A saudação vazia é normal, e a
página diz isso — relatório ambíguo é pior que relatório nenhum.

#### A tranca, e o teste que agora cobre as três

`sonda.php` usa o mesmo cadeado de `migrate.php` e `backup.php`: token de 32
caracteres ou mais vindo do `.env`, comparado com `hash_equals`. **Apague o
arquivo do servidor depois de ler o resultado** — não há segredo nele, mas a
lista de extensões e versões é reconhecimento de graça.

Esses três arquivos não passam pelo `index.php`, então não herdam sessão nem
`AuthMiddleware`: cada um carrega a própria tranca, e nenhum tinha teste.
`EndpointsProtegidosTest` passou a cobrir os três de uma vez, exigindo que cada
um leia o token do `.env`, aplique o mínimo de 32 caracteres, compare com
`hash_equals` (nunca `==`, que ainda faz malabarismo de tipo, nem `===`, que
vaza pelo tempo) e documente o token no `.env.example`.

### Alvos de toque que a mão acerta

Medido no app rodando antes de mexer, no telefone, com o editor fechado — que é
o estado normal da tela:

| alvo | antes | agora |
|---|---|---|
| "Editar" (summary) | 51 × **22** | 51 × **44** |
| "Excluir" | 63 × **28** | 63 × **44** |
| folga "Editar"↔"Excluir" | **12px** | **28px** |
| folga "Editar"↔"Arquivar" (/categorias) | **12px** | **20px** |

22px de altura é metade de um dedo. O texto continua do mesmo tamanho: o que
cresce é a área, que é o que a mão acerta.

#### A folga precisa crescer junto com o alvo

Parece contraintuitivo e não é: quanto maior o alvo, mais perto a borda dele
chega da borda do vizinho. Subir os botões para 44px sem mexer na folga deixaria
o "Excluir" ainda mais colado no "Editar". Por isso a folga geral entre ações
subiu de 0.5rem para 1rem, e o destrutivo ganhou 1.5rem — ele fica mais longe
que os outros, de propósito.

Em /categorias a fila é "Editar | Arquivar | Excluir". Arquivar por engano se
desfaz com um clique em Reativar, mas ainda assim é mudança de estado que
ninguém pediu, então a folga maior vale para todos, não só para o destrutivo.

#### Com o editor aberto, o vizinho muda de lado

A célula aberta vira `flex`, e o "Editar" desce para a própria linha: ali ele
passa a ser vizinho **vertical** do "Excluir", e quem separa deixa de ser a
margem lateral e passa a ser o `row-gap`. Com os 0.5rem originais sobravam 8px.
O `gap` virou `1.75rem 0.5rem` — linha e coluna separados — para a proteção
valer nos dois estados, e não só com o editor fechado.

#### O Excluir dos cartões não era marcado

Em /cartoes o botão era `<button type="submit">Excluir</button>`, sem
`class="perigo"`: visualmente idêntico ao "Desativar" ao lado. Agora é marcado
como nas outras quatro telas, e um teste varre as views exigindo que todo
"Excluir" tenha a classe de destrutivo.

#### O que foi conferido, e o que não dá para conferir

Medido em 320, 375 e 1024 de largura, nas cinco telas com ações: **nenhum alvo
abaixo de 44px, nenhuma folga abaixo de 20px, nenhuma rolagem lateral nova**.

A tabela de /categorias rola na horizontal dentro do próprio cartão no telefone
— isso é anterior e não mudou: com e sem as regras novas ela mede os mesmos
544px numa caixa de 334 com `overflow-x: auto`.

`AlvoDeToqueTest` garante que as regras não sumam num refactor, e só isso. CSS
não se testa por unidade: layout depende de fonte, viewport e do resto da
cascata, e um teste que fingisse medir isso mentiria. A medição de verdade foi
no navegador, e está na tabela acima.

### A confirmação diz o que vai sumir

Quatro das cinco perguntavam "Excluir esta categoria?", "Excluir este gasto?",
"Excluir esta renda?" — numa tabela de onze categorias isso não diz nada: a
pessoa confirma sem saber em qual linha clicou. Agora cada pergunta nomeia o
alvo, com os valores da própria linha:

| tela | pergunta |
|---|---|
| painel | Excluir "Mercado da semana", de R$ 120,00? |
| categorias | Excluir a categoria "Lazer d'Ana"? |
| despesas fixas | Excluir a despesa fixa "Aluguel do Pai's", de R$ 1.200,00? Os lançamentos que ela já gerou continuam. |
| renda | Excluir a renda de R$ 4.200,00, vigente desde 01/09/2026? Os meses já fechados continuam como estão. |
| cartões | Excluir o cartão "Nubank"? Os lançamentos importados dele continuam. |

As frases sobre o que **não** some são verdade conferida, não tranquilizo:
excluir despesa fixa é um `DELETE` só em `despesas_fixas`, e
`lancamentos.despesa_fixa_id` é `ON DELETE SET NULL` — o lançamento fica e só
perde o vínculo. `lancamentos` não tem `cartao_id` nenhum, então apagar cartão
não encosta em lançamento importado. Categoria não precisa dessa linha: excluir
só passa em categoria sem uso, e com histórico o servidor recusa e manda
arquivar.

#### O apóstrofo apagava sem perguntar

A única confirmação que já nomeava o alvo era também a única que podia parar de
confirmar, e foi isto que apareceu ao conferir:

```html
onsubmit="return confirm('Excluir o cartão <?= $e($cartao['nome']) ?>?');"
```

`$e()` é `htmlspecialchars` com `ENT_QUOTES`, então um apóstrofo no nome vira
`&#039;`. O HTML decodifica a entidade **antes** de o JavaScript ser compilado,
o `'` reaparece no meio do literal e fecha a string. Medido na mesma página, com
dois cartões lado a lado:

| nome do cartão | handler compila | confirma antes de apagar |
|---|---|---|
| `Cartao comum` | sim | sim |
| `Pai's cartao` | **não** (`onsubmit` vira `null`) | **não — apaga no primeiro clique** |

Por isso o texto saiu do JavaScript e foi para `data-confirmar`: em atributo
`data-` há uma camada de decodificação só, e o valor chega ao script como
**texto**, nunca como código. Um handler delegado no rodapé lê
`form.dataset.confirmar` e cancela o envio quando a resposta é não.

#### No submit, não no clique

De quebra, as quatro antigas estavam no `onclick` do botão. Enter dentro do
formulário também envia, e por ali passava reto, sem confirmação. O handler
escuta `submit` do formulário, que é o evento que realmente importa.

Conferido no app rodando, com `window.confirm` substituído para não travar o
navegador:

| ação | pergunta | impede o envio |
|---|---|---|
| Cancelar | sim | sim |
| OK | sim | não |
| formulário sem `data-confirmar` | — | não |

#### O teste que impede a volta

`ConfirmacaoDeExclusaoTest` varre as views, acha todo `<form>` que aponta para
`/excluir` e exige `data-confirmar` em cada um — a exceção declarada é
`/perfil/excluir`, que tem os dois freios próprios (senha e digitar `EXCLUIR`) e
não usa diálogo. Também proíbe `confirm(` nas views, para o apóstrofo não
voltar. Confirmei que ele falha de verdade: removendo um `data-confirmar`, a
suíte acusa.

### A sessão não sobrevive mais à conta

Apagar a linha em `usuarios` não apagava sessão nenhuma. Quem estava dentro
continuava navegando com um id que já não existia: as telas vinham vazias, e a
barra lateral mostrava o nome de uma conta que já era — foi assim que isto
apareceu, numa tela pública de `/registrar`, muito depois de a conta ter sido
apagada.

Excluir a conta pela própria tela sempre encerrou a sessão daquele aparelho
(`ProfileController::excluir()` chama `logout()` e ainda abre uma sessão nova e
anônima só para carregar a despedida). O buraco era a conta sumir **por fora**:
apagada direto no banco, ou excluída num aparelho enquanto outro seguia logado.

Agora `AuthMiddleware::derrubarSessaoOrfa()` roda uma vez por requisição, no
`public/index.php`, antes de qualquer rota. Fica ali, e não dentro de
`require()`, justamente porque a sessão velha também aparecia em tela pública —
`require()` nem é chamado nelas.

| requisição com sessão órfã | resultado |
|---|---|
| rota protegida (`/dashboard`) | vai para `/login` com "Esta conta não existe mais. A sessão foi encerrada." |
| a requisição seguinte | `/login`, sem repetir o aviso (o flash é de uso único) |
| tela pública (`/registrar`) | abre normalmente, **sem** o nome da conta apagada |
| exclusão pela própria tela | segue dando "Sua conta foi excluída…", nunca o aviso de órfã |

#### Por que conferir no banco, e não só confiar no cookie

Custa um `SELECT` por chave primária em cada requisição que tenha sessão — sem
sessão nem se consulta. O que isso compra, além de não mostrar nome de conta
morta:

O id vem de `AUTO_INCREMENT`, que não reaproveita número **em operação
normal** — e "em operação normal" é uma garantia fraca para se apoiar. Num banco
restaurado de backup, ou recriado do zero pelas migrações, o id de uma conta
apagada pode voltar a existir pertencendo a outra pessoa; um cookie antigo
passaria a abrir a conta errada. Conferir que a conta existe tira essa suposição
do caminho.

#### Valor estranho na sessão também derruba

`require()` só olhava `empty($_SESSION['user_id'])`. A string `"abc"` não é
vazia, então passava pela porta — e os controllers faziam `(int) "abc"`, que é
`0`, e consultavam a conta 0. Um `user_id` presente que não vira inteiro positivo
passa a contar como órfão e derruba a sessão: é estado quebrado, e navegar com
ele é pior que recomeçar.

### Errar a senha não entrega quem tem conta

Três buracos pequenos do login, que só juntos ficavam claros.

#### A mensagem dizia demais

Quem errava a senha de uma conta bloqueada ouvia "Conta bloqueada
temporariamente". Quem errava a senha de um e-mail sem cadastro ouvia "Login ou
senha inválidos". A diferença não é cosmética: é uma consulta. Tentar uma senha
qualquer em cada e-mail de uma lista separava, pela resposta, quem tem conta de
quem não tem.

Agora senha errada responde **sempre a mesma frase**, nos três casos:

| situação | antes | agora |
|---|---|---|
| senha errada, conta existe | "Login ou senha inválidos." | "Login ou senha inválidos." |
| senha errada, conta não existe | "Login ou senha inválidos." | "Login ou senha inválidos." |
| senha errada, conta bloqueada | "Conta bloqueada… em 15 min." | "Login ou senha inválidos." |
| **senha certa**, conta bloqueada | "Conta bloqueada… em 15 min." | "Muitas tentativas erradas deste aparelho. Tente de novo em 15 min." |

A última linha é o ponto. Só se diz do bloqueio a **quem provou saber a senha** —
e quem provou saber a senha não aprende nada com isso. O dono continua sabendo
por que não entra e quanto falta; quem está chutando não ganha nem a confirmação
de que o e-mail existe. A senha certa durante o bloqueio **não** entra: o
bloqueio sem isso não bloquearia nada.

#### O tempo dizia o mesmo que a mensagem

Calar a mensagem não bastava. `password_verify()` só rodava quando a conta
existia, então e-mail sem cadastro respondia na hora e e-mail com cadastro
esperava o bcrypt inteiro — umas 500 vezes mais. A resposta ficava igual e o
relógio continuava contando.

Agora, quando a conta não existe, a senha é conferida contra um **hash de
isca** (`AuthService::HASH_DE_ISCA`, de um valor aleatório que não destranca
coisa nenhuma). O trabalho de CPU passou a ser o mesmo nos dois casos. Medido no
app rodando, cinco amostras de cada, mediana:

| e-mail | antes (esperado) | medido agora |
|---|---|---|
| com conta | ~115 ms | 114,7 ms |
| sem conta | ~0,2 ms | 123,9 ms |

Razão 1,08 — dentro do ruído da rede local.

#### O bloqueio protegia a conta atacando o dono

O pior dos três, e o que menos parecia bug. O contador morava em
`usuarios.tentativas_login`: era **da conta**, não de quem errou. Quem soubesse
o e-mail errava cinco senhas e trancava o dono por 15 minutos, de novo e de
novo, para sempre. A proteção era o ataque.

A contagem mudou para a tabela `tentativas_login`, com chave
**(usuario_id, ip)** (migração 009). O bloqueio passa a pertencer ao IP que o
mereceu: o dono, de outro lugar, nunca é trancado pelo erro de um terceiro.

Alternativas descartadas, e por quê:

| opção | por que não |
|---|---|
| atraso progressivo (`sleep`) | segura um worker PHP por tentativa; na InfinityFree, que tem pouquíssima concorrência, isso é uma negação de serviço pior que a que se queria resolver |
| guardar só o IP que bloqueou, numa coluna | o **contador** continuaria compartilhado: o atacante gastaria as cinco tentativas, e o primeiro erro de digitação do dono o trancaria |

O preço do desenho escolhido é real e vale dizer: **quem tiver muitos IPs ganha
cinco tentativas em cada um**. Mas quem tem muitos IPs já derrotava o bloqueio
por conta — usava-o justamente para trancar o dono. Trocamos uma negação de
serviço garantida por um limite mais fraco, e esse é o lado certo da troca.

Sobre o IP guardado: fica em claro. Um SHA-256 de IPv4 se quebra por força bruta
em segundos, então "hash" ali seria privacidade de fachada. A escolha foi guardar
pouco e apagar cedo — `limparAntigas()` roda de carona no login errado (a
hospedagem não tem cron) e apaga o que já não conta nem bloqueia, depois de
7 dias.

As colunas `tentativas_login` e `bloqueado_ate` saíram de `usuarios`. Eram
contadores transitórios, sem valor histórico, e duas contagens vivas ao mesmo
tempo seriam uma armadilha para quem lesse o código depois.

#### `strlen` contava bytes, o navegador contava letras

O formulário manda `minlength="8"`, que o navegador conta em **caracteres**. O
servidor conferia com `strlen()`, que conta **bytes** — e em UTF-8 cada letra
acentuada ocupa dois. `açúcaré` tem 7 letras e 10 bytes: o navegador recusava e
o servidor aceitava. Como quem posta na mão nem passa pelo navegador, quem valia
era o servidor, pelo lado errado. Agora é `mb_strlen()`, e cliente e servidor
falam da mesma coisa.

### Ver um mês que já passou

Antes o painel era `date('Y-m')` cravado, e `/historico` mostrava só quatro
números por mês — sem link para lugar nenhum. Os lançamentos de novembro
estavam no banco e não havia caminho até eles: "onde foi meu dinheiro no mês
passado?" não tinha resposta na tela.

Agora o painel aceita `?mes=AAAA-MM`, há setas ao redor do título e cada mês do
histórico é um link.

#### O mês vem da URL, então vem do usuário

`DashboardService::mesValido()` devolve o mês corrente para qualquer coisa fora
do formato, inexistente no calendário (`2026-13`) ou no futuro. Cai para o
corrente em vez de dar erro, e sem redirecionar: isso só acontece quando alguém
digita à mão, e o título da página já diz em alto e bom som qual mês está na
tela.

Mês futuro é recusado junto com o lixo — não há o que mostrar, e aceitar abriria
caminho para passear por milhares de meses vazios à frente.

#### A navegação para onde os dados param

A seta de voltar some quando não há lançamento mais antigo (`primeiroMes()`), e
a de avançar some no mês corrente. Sem isso o "anterior" caminharia para trás
indefinidamente, abrindo mês vazio atrás de mês vazio.

Onde não há destino fica um `<span>` do mesmo tamanho, e não nada: sem ele o
título escorrega para o lado ao trocar de mês, e a página parece ter pulado.

As setas levam o nome do destino para o leitor de tela ("Ver novembro de 2026"),
porque o glifo `‹` não diz nada em voz alta.

#### Esconder o formulário não é proteção

Mês passado é somente-leitura, e isso vale **no servidor**, não só na tela.
Conferido forjando os dois POSTs que o formulário escondido não impede:

| Tentativa | Resultado |
|---|---|
| Gravar gasto com data de novembro | recusado — "O mês 2026-11 já foi fechado" |
| Apagar um gasto de novembro | recusado, lançamento intacto |

`somenteLeitura` é `!ehMesCorrente`, e não `mesFechado`: são coisas diferentes.
Fechar é um registro que o `FechamentoMensalService` grava, e ele pode não ter
rodado ainda; "já virou o mês" basta e não depende de nada ter acontecido.

### O "+" da barra do celular

Lançar é o que mais se faz no app, e no celular era o que estava mais longe:
abrir o painel, rolar 1,2 telas, achar o formulário. O "+" encurta isso para um
toque, de qualquer tela.

Ele fica **no meio** da barra, que é o alcance natural do polegar.

#### Anel, não bloco

O "+" não é um destino como os outros quatro itens — é uma ação. Não havia cor
de destaque para gastar nisso: a paleta é tinta sobre papel, e as `--c-*` são
identidade de categoria, então pintar o "+" com uma delas mentiria sobre o que
aquela cor significa no resto do app.

A diferença se faz pelo **tipo de marca**:

| | Marca | Lê-se como |
|---|---|---|
| Item atual | bloco sólido atrás do ícone | você está aqui |
| `+` | anel vazado | isto faz algo |

E o rótulo é um verbo ("Lançar") entre substantivos ("Este mês", "Histórico",
"Cartões", "Mais").

#### Estando já no painel

De outra tela o `href="/dashboard#novo-gasto"` resolve tudo sozinho. Estando
**já** no painel, não: clicar num link para a mesma URL com a mesma âncora não
faz nada — nem rola, nem dispara o script do foco. E é justamente aí que o "+"
mais serve, porque lançar a segunda compra é exatamente ficar no painel. Nesse
caso quem rola e põe o cursor é o script.

O cursor vai para o primeiro campo **vazio**, não para a Descrição: com o
formulário preenchido pela metade, mandar o cursor para o começo apagaria o
lugar onde a pessoa parou.

#### O quinto item e o telefone estreito

Com cinco itens, num telefone de 320px cada fatia tem ~53px e "Este mês"
quebrava em duas linhas, deixando aquele item mais alto que os outros. Os
rótulos somados dão 209px numa barra de 284px úteis: eles cabem lado a lado, só
não cabem dentro da própria fatia. Então o errado era a quebra, não o tamanho —
daí o `white-space: nowrap`.

### Errar não apaga o que você digitou

No padrão post/redirect/get a resposta de um erro é um redirect, e um redirect
joga fora o corpo do POST. O resultado padrão é cruel: a mensagem "informe um
valor maior que zero" chega num formulário em branco, e quem errou **um** campo
redigita **todos**.

`App\Core\Digitado` é a irmã do `Flash` para isso — ela leva o que foi digitado
de uma requisição para a seguinte. Vale em gastos, categorias, cartões,
despesas fixas, renda e no cadastro.

O valor volta **cru**, não normalizado: quem escreveu `abc` no campo de valor
recebe `abc` de volta, senão a mensagem apontaria para um campo que já não
mostra o problema.

#### A lista é de permissão, não de proibição

O controller nomeia os campos; nunca se guarda o `$_POST` inteiro. A diferença
é o dia em que alguém acrescentar um campo sensível a um formulário: com uma
lista de proibição ele passaria a ser guardado por padrão, e ninguém notaria.
Aqui o padrão é não guardar.

Mesmo assim há uma segunda tranca, que recusa qualquer campo com `senha`,
`password`, `token`, `secret` ou `_csrf` no nome. Ela é redundante hoje, de
propósito: custa três linhas e o erro que evita é senha em texto puro no
arquivo de sessão, no disco do servidor.

> Conferido no `session.save_path` real: dos 374 arquivos de sessão da máquina,
> **zero** continham a senha de teste — e zero continham a chave `digitado`,
> que é consumida na renderização seguinte em vez de ficar.

#### Voltando de um erro, o cursor fica onde está

Depois de um gasto lançado com sucesso o cursor vai para a Descrição, porque é
por ela que a próxima compra começa. Depois de um **erro**, não vai: a
Descrição costuma estar certa — quem errou foi outro campo —, e levar o cursor
para longe do problema faz a pessoa tabular por cima do que já acertou.

### Lançar vários seguidos

Lançar um gasto é o que mais se faz no app, e o formulário fica depois do saldo
e dos dois gráficos — no celular, 1,2 telas abaixo. Duas decisões cuidam disso:

**O envio volta para o formulário, não para o topo.** O redirect vai para
`/dashboard#novo-gasto`. Sem a âncora, quem lança as cinco compras de uma nota
rolava 1,2 telas cinco vezes. Vale também no erro: a mensagem fala do
formulário, então ele precisa estar à vista quando ela aparece.

O cursor vai para a Descrição, mas **só quando a âncora está na URL** — isto é,
voltando de um envio. Numa visita comum, dar foco a um campo de texto
escancararia o teclado do celular por cima do que a pessoa veio ler.

O foco espera dois quadros. O script roda no fim do `body`, mas o navegador
trata o fragmento *depois* disso e mexe no foco por conta própria: focar na hora
resultava em foco nenhum. Isso foi medido, não suposto.

> O `id` na view e a âncora no controller são um acoplamento que nada mais liga.
> Se alguém renomear um dos dois, o navegador não reclama — só abre a página no
> topo, que é o bug de volta e calado. Por isso há teste conferindo os dois.

**A categoria já vem escolhida: a última que você usou.** Lançar as compras de
uma nota é lançar várias na mesma categoria seguidas; sem isso, cada uma
recomeça na primeira da lista.

A sugestão sai de uma consulta ao banco, não da sessão: "a categoria que usei
por último" é um fato que o banco já conhece. Assim ela sobrevive ao logout e
acompanha você para outro aparelho, sem coluna nova nem estado de sessão para
manter em dia. Ficam de fora os lançamentos gerados por despesa fixa — esses não
foram escolha de ninguém, e sugerir "Aluguel" só porque o mês virou atrapalharia
quem está lançando a compra do mercado.

### Mensagem que some e aviso que fica

Há dois tipos de recado na tela, e eles não se parecem porque não são a mesma coisa.

**Evento** é a mensagem de uma ação: "Gasto adicionado", "Categoria criada". Aconteceu
uma vez e não descreve o estado da tela. Vira *toast*: uma pílula escura que entra pela
direita, conta o tempo numa barra fina e sai sozinha. Dá para arrastar para o lado ou
fechar no ×.

**Estado** é o aviso de fatura: "fecha em 3 dias" continua verdade no próximo
carregamento, e por isso fica no fluxo da página. Um toast aqui seria perda de
informação — sumiria em quatro segundos e voltaria a aparecer a cada visita.

#### O pavio é o cronômetro

A barra que queima não acompanha um `setTimeout`: ela **é** a contagem. Quem dispensa o
toast é o `animationend` dela. Por isso pausar a animação no hover, uma linha de CSS,
pausa a contagem de verdade — sem o risco clássico de a barra parar enquanto um timer
invisível segue correndo e fecha o aviso na cara de quem estava lendo.

#### Erro não some sozinho

Sucesso tem pavio e vai embora; erro não tem e fica até alguém fechar. "Senha incorreta"
que evapora em quatro segundos é um erro que o usuário pode nunca ter lido — e ele é
justamente quem precisava de tempo. Por isso o erro usa `role="alert"` e o sucesso usa
`role="status"`: um interrompe o leitor de tela, o outro espera a vez.

#### Fundo escuro mesmo no tema claro

O toast flutua por cima da página e precisa se separar dela. O preto usado é o mesmo
`--carta` do tema escuro, então sai da paleta do projeto e não de um `#000` qualquer.
No tema escuro, em que inverter deixaria um retângulo branco gritando na tela, ele sobe
um degrau de luminosidade em vez de inverter.

As fontes ficam em `public/fonts/` e são servidas pelo próprio app: ele roda offline
no XAMPP e não deveria depender de CDN para ter a própria cara.

## Cartões

Um cartão aqui é só um calendário: nome, dia em que fecha e dia em que vence.
Número, bandeira e limite não são pedidos — nada disso é necessário para
responder "a fatura já fechou?", e o que não é guardado não vaza.

Três dias antes de fechar, o painel avisa:

> **Fatura do Nubank fecha em 3 dias**, em 26/12. Compras depois dessa data
> entram na fatura seguinte.

E quando fecha, avisa até o dia do vencimento:

> **Fatura do Nubank fechada** em 20/12. Vence 28/12, em 6 dias.

Passado o vencimento o aviso some, porque o sistema não sabe se foi pago —
e insistir seria afirmar o que não se sabe. Cartão desativado não avisa:
é para isso que desativar existe, em vez de apagar o cadastro.

#### Por que os dois avisos não têm a mesma cor

O âmbar é reservado para o que cobra uma ação com prazo: fatura a pagar, mês
travado. O aviso antecipado não cobra nada — ele informa de que lado do
fechamento a próxima compra vai cair. Pintar os dois de âmbar faria o urgente
desaparecer no meio do informativo, então o antecipado é neutro.

Um cartão rende um aviso só. Quando os dois valem ao mesmo tempo — o que
acontece quando o vencimento cai perto do fechamento seguinte — o pagamento
ganha, porque é o que tem prazo.

Três dias, e não uma semana, porque a decisão que o aviso apoia é de poucos
dias. Com sete ele ficaria no painel um quarto do mês e viraria paisagem.

### Por que o ciclo é calculado, não guardado

Uma data de fechamento gravada no banco nasce velha: no mês seguinte ela está
errada. O que se guarda é o **dia do mês**; a data de cada ciclo sai de
`App\Core\CicloDeFatura`, que não toca no banco e por isso é testável sozinho.

A conta tem mais armadilha do que parece, e cada uma virou teste:

- **Nem todo mês tem o dia 31.** Um cartão que fecha dia 31 fecha dia 28 em
  fevereiro, 29 em ano bissexto, 30 em abril.
- **Subtrair um mês não funciona.** `31/03` menos um mês dá `03/03` no PHP, não
  `28/02`. Todo salto de mês passa pelo primeiro dia do mês e só então escolhe
  o dia, limitado ao último daquele mês.
- **O vencimento pode cair no mês seguinte.** Fecha dia 28 e vence dia 5: o
  vencimento é 05 do mês que vem, não do mês do fechamento.
- **A hora do dia não entra na conta.** Com ela, "hoje é o dia do fechamento"
  seria falso durante as 24 horas do próprio dia.

Os valores foram conferidos contra uma fatura real: fechamento 05/12/2026,
vencimento 10/12/2026 e próximo fechamento 05/01/2027 — os três batem.

O banco também segura a faixa, com `CHECK (dia BETWEEN 1 AND 31)` nas duas
colunas: um dia inválido vindo por outro caminho viraria data errada silenciosa.

## Calendário das faturas

O site não consegue te procurar. A hospedagem não tem cron, `mail()` é bloqueada
e serviços externos de cron esbarram no desafio JavaScript — e-mail e Web Push
falham no *gatilho*, não no envio. O calendário inverte a direção: em vez de o
site procurar você, o seu celular vem buscar o arquivo sozinho, de tempos em
tempos, e quem toca o alarme é o sistema operacional. É a única forma de o app
avisar com o site fechado.

Em **Perfil → Calendário das faturas** você gera um link e assina ele na agenda
do celular. Para cada cartão ativo saem, por 12 meses:

- o **fechamento**, com alarme 3 dias antes — o mesmo prazo do aviso do painel;
- o **vencimento**, sem alarme, só para a data aparecer na agenda.

### O link é a senha

Um app de calendário não faz login: ele busca uma URL. Então o token na URL é a
credencial inteira, como nos feeds privados do Google Calendar. Daí as decisões
em volta dele:

- 32 bytes aleatórios (64 hex). A URL pode acabar num histórico, num print, num
  log de proxy; o custo de ser longa é zero.
- **Só existe se você pedir.** Gerar para todo mundo criaria uma URL secreta
  válida que ninguém sabe que existe — pior do que não ter.
- Revogável, e revogar invalida na hora. Gerar um novo derruba o anterior.
- **O feed não leva valor nenhum.** Nome do cartão e datas, só. Quem pegar o
  link descobre que existe um cartão chamado "Nubank" que fecha dia 26 — não
  quanto se gastou, nem em quê. O estrago possível é pequeno de propósito.

O token fica em claro no banco, e não com hash como as senhas. É escolha: com
hash, a URL apareceria uma única vez e não teria como ser recuperada para um
segundo aparelho. Como o feed não expõe valores, a usabilidade ganha.

### Por que não `RRULE`

A tentação é descrever "fecha todo dia 31" com uma regra de repetição. É uma
armadilha: `RRULE;BYMONTHDAY=31` **pula** os meses que não têm dia 31 em vez de
encurtar para o último dia. Fevereiro, abril, junho, setembro e novembro
simplesmente não apareceriam.

Por isso cada data é gerada explicitamente, por `CicloDeFatura::proximosCiclos()`,
e passa pelo mesmo encurtamento de mês que o resto do app usa. Um cartão que
fecha dia 31 rende 31/01, **28/02**, 31/03, **30/04** — doze meses, nenhum
pulado. Há teste para isso.

### As três armadilhas do formato

`App\Core\Ics` escreve o arquivo à mão — o runtime não tem dependência nenhuma,
e o pedaço do formato que o app precisa é pequeno. O que não é pequeno é a
chance de errar:

1. **As linhas terminam em CRLF.** Só `\n` faz o leitor recusar o arquivo
   inteiro, sem dizer por quê.
2. **Linha acima de 75 octetos dobra**, e a continuação começa com um espaço. O
   limite é em *octetos*: "ã" ocupa dois, e dobrar no meio de um deles entrega
   bytes inválidos. Por isso o corte usa `mb_strcut`, não `substr`.
3. **Vírgula, ponto e vírgula, barra invertida e quebra de linha precisam de
   escape.** Um cartão chamado `Nubank, azul` sem isso vira dois campos.

Cada uma tem teste, e o feed gerado foi validado com um parser iCalendar de
verdade — não só lido na tela.

O mesmo evento sai idêntico em duas buscas seguidas (`UID` estável, `DTSTAMP`
fixo na data do evento). Sem isso, cada atualização do feed empilharia uma cópia
nova de tudo no seu calendário.

## Importar extrato

Lê o CSV que o banco exporta e lança os gastos. **Em dois passos: analisar e
confirmar.** A primeira tela mostra o que entraria; nada é gravado até você
conferir e clicar.

Isso não é cerimônia. Importação de arquivo erra calada — valor grudado no
estabelecimento errado parece plausível e ninguém percebe meses depois. A
conferência humana é parte do desenho.

Entre os dois passos as linhas ficam **na sessão, não no formulário**: o que se
grava é o que foi lido do arquivo, não o que o navegador devolveu. Do formulário
vêm só as escolhas — quais linhas e em que categoria. E `confirmar()` refaz a
análise antes de gravar, porque entre ver a tela e clicar o mês pode ter fechado.

O arquivo nunca é guardado: é lido da pasta temporária e descartado. Um extrato
no disco é passivo sem contrapartida.

### O que cada linha vira

| Situação | O que acontece |
|---|---|
| **Novo** | entra, na categoria que você escolher |
| **Já lançado** | fica de fora — reenviar o mesmo arquivo não duplica |
| **Mês fechado** | fica de fora, pela mesma regra do resto do sistema |
| **Pagamento** | fica de fora: valor negativo é o pagamento da fatura, não gasto |

O pagamento é o caso que mais engana. Ele vem como `"- 340,34"`, e lançá-lo
contaria o dinheiro duas vezes — uma na compra, outra no pagamento dela.
`Entrada::dinheiro()` devolve `null` para negativo, então ler o extrato com ela
perderia a linha sem avisar; é por isso que `ExtratoCsv` lê o valor por conta
própria e separa sinal de grandeza.

A duplicata é reconhecida por `data|descrição|valor` do que já existe no período.
Comparar com `FORMAT(valor, 2)` não serviria: ela escreve `1,008.23`, com
separador de milhar, e nenhum valor acima de mil casaria.

### Formatos aceitos

Não há padrão entre bancos, então `App\Core\ExtratoCsv` lida com o que aparece:
cabeçalho em português ou inglês, vírgula ou ponto-e-vírgula separando colunas,
vírgula decimal, BOM do Excel, arquivo em Latin-1 e data em `AAAA-MM-DD` ou
`DD/MM/AAAA`. Linha ruim é pulada e relatada com o número da linha, em vez de
derrubar o arquivo inteiro.

Uma sutileza: `createFromFormat` aceita `31/02` e devolve `03/03` calado. A data
só é aceita se, convertida de volta a texto, continuar igual à original.

A fatura em PDF também é lida; a seção abaixo conta como.

## Ler a fatura em PDF

O mesmo `/importar` aceita a fatura do cartão em PDF. Ela passa pela mesma tela
de revisão e pela mesma gravação do CSV: muda só quem lê os bytes.

**Sem biblioteca nova.** O projeto continua com zero dependências de runtime.
Foi uma decisão medida, não teimosia: o trabalho que uma biblioteca de PDF faria
é extrair texto com coordenadas, e o parser do layout da fatura seria nosso de
qualquer jeito. Uma sonda no arquivo real mostrou que PHP puro dá conta — 6.694
caracteres, nenhum sem decodificar. A alternativa pesava LGPL num projeto MIT,
estava em "manutenção limitada", e neste PDF cinco dos sete `/ToUnicode` vêm
vazios, então ela também não teria o mapa pronto.

### A conferência que torna isso aceitável

A fatura imprime o próprio total. `ExtratoPdf` soma o que leu e compara. **Não
batendo, nada é importado.** Sem essa trava, um erro de layout entraria como um
número plausível e ninguém conferiria de novo; com ela, ou está certo ou falha
alto.

A trava já pegou um erro de verdade durante o desenvolvimento: a fatura traz
dois "Total" — o dos lançamentos (R$ 1.008,23) e, páginas adiante, o de
lançamentos futuros (R$ 8.669,07). Pegar o último fazia a conferência recusar
uma fatura perfeitamente legível. Vale o primeiro depois das transações.

### Em que mês o gasto entra

Todas as linhas entram na **data de vencimento da fatura**, não na data da
compra. Uma fatura de dezembro traz compras de abril, agosto e setembro — são
parcelas. Lançar cada uma no mês da compra espalharia uma fatura por oito meses,
a maioria já fechada, e não responderia a pergunta que importa: quanto esta
fatura custa. O número da parcela vai para a descrição
(`MERCADOLIVRE*ASUS (parcela 8/21)`), para a linha continuar dizendo a verdade.

Essa escolha dissolve um segundo problema de graça: as datas das compras vêm sem
ano, e adivinhar o ano de uma parcela 8 de 21 seria chute. O vencimento vem
completo no cabeçalho.

### Como o texto sai do PDF

`App\Core\Pdf` faz o trabalho mecânico, em três etapas que valem conhecer:

1. O arquivo é uma lista de objetos; os de conteúdo são streams comprimidos com
   zlib, que o PHP já tem.
2. O stream é uma sequência de operadores. Texto fica entre `BT` e `ET`,
   posicionado por `Td`/`TD`/`Tm`.
3. **O texto não são letras: são índices de glifo.** Quem traduz é o `/ToUnicode`
   da fonte. É este passo que derruba a leitura ingênua — sem o CMap, o stream
   devolve lixo que parece texto corrompido.

Depois `Pdf` agrupa os pedaços por altura. É esse agrupamento que resolve o
problema que condenaria a ideia inteira: ler o PDF por ordem de escrita entrega
as colunas desencontradas e gruda o valor de uma compra no nome de outra.

Um detalhe que quase custou caro: `mb_chr(0x30)` devolve `"0"`, que o PHP trata
como falso. Escrito com `?:`, todo zero do documento virava `?` e R$ 1.008,23
saía R$ 1.??8,23 sem erro nenhum. O teste `testOZeroNaoViraInterrogacao` existe
para isso.

### Limites

O leitor foi escrito para o layout da fatura do Mercado Pago; outro banco
provavelmente usa outro. Nesse caso ele recusa com explicação, e o caminho é o
CSV. PDF protegido por senha e fatura escaneada (texto em imagem) não são lidos
— a segunda precisaria de OCR.

Os testes montam PDFs pequenos em `tests/Unit/PdfDeMentira.php` em vez de
guardar uma fatura de exemplo: fatura é documento financeiro de alguém, e gerar
o arquivo deixa escrever de propósito o caso difícil — total que não fecha,
glifo sem mapa, stream comprimido.

## Exportar lançamentos

O sistema aprendeu a importar antes de saber exportar, e isso é uma dívida: um
app de finanças que só aceita dados prende quem o usa.

`/exportar` dá ao usuário o **CSV dos próprios lançamentos**, para abrir numa
planilha e conferir. Sai no formato que o Excel em português espera — separador
`;`, vírgula decimal e BOM, sem o qual ele come os acentos. Dá para filtrar por
ano.

Como esse formato é o mesmo que `ExtratoCsv` lê, **o arquivo exportado volta
pelo `/importar`**. Serve para levar dados de uma instalação para outra sem
mexer no banco. Tem teste fixando o ida-e-volta.

### Injeção de fórmula

É o motivo de `App\Core\Planilha` existir em vez de um `implode(';', ...)`.

Uma célula que começa com `=`, `+`, `-` ou `@` é **executada como fórmula** ao
abrir no Excel ou no Google Planilhas, não exibida como texto. Isso pesa mais
aqui do que na maioria dos sistemas: as descrições vêm de extrato bancário e de
fatura em PDF, texto que o usuário não escreveu nem revisou linha a linha. Um
estabelecimento chamado `=HYPERLINK(...)` viraria link clicável na planilha de
quem exportou.

A defesa é prefixar com apóstrofo, que o Excel lê como "isto é texto". Número
negativo escapa da regra: `-50` não é fórmula, e marcá-lo como texto estragaria
a soma na planilha — que é justamente para o que ela serve.

Baixar é `POST` com CSRF, não `GET`. Um GET que devolve todos os gastos da
pessoa é um link, e não há motivo para deixar a porta encostada quando fechá-la
custa um formulário.

## Backup de todas as contas

Coisa diferente da exportação acima, com outro dono e outro risco. A exportação
é do usuário e só enxerga os próprios dados; o backup é de quem administra a
instalação e enxerga tudo. Por isso ele **não fica na interface**: vive em
`/backup.php?token=...`, com `BACKUP_TOKEN` do `.env` (mínimo de 32 caracteres,
comparado com `hash_equals`).

### Onde o arquivo fica

Em `backups/`, **irmã de `public/`, não dentro dela** — não existe URL que
chegue até lá. O nome leva sufixo aleatório e a pasta ganha um `.htaccess` que
nega tudo, para o caso de um dia ser servida por configuração errada. `backups/`
está no `.gitignore`: um commit desse arquivo é irreversível no histórico.

A página **não entrega o arquivo**; ela grava e responde o que gravou. O token
viaja na URL e fica no histórico do navegador e no log do servidor — para rodar
a migração uma vez isso passa, para um arquivo com os dados de todo mundo,
baixável por quem vir o log, não. Pegue por FTP ou pelo gerenciador de arquivos
da hospedagem. Guarda os 5 mais recentes.

### Sem hash de senha, de propósito

Com o hash dentro, o arquivo deixa de ser "dados" e vira credencial: quem o
pegasse levaria material para quebrar senhas offline. **O custo é real:
restaurar recria os dados, não os logins** — as contas voltam sem senha
utilizável.

### Como ele roda sem cron

A InfinityFree não tem cron no plano gratuito (existiu e foi desligado),
serviços de cron externos esbarram na proteção deles, e não há shell, então
`mysqldump` está fora. Em vez de agendador, `BACKUP_AUTOMATICO_DIAS` faz o
backup **pegar carona**: quando alguém abre o painel e o último já passou do
prazo, gera um antes de responder. Vazio ou `0` desliga — é o padrão, e o certo
em desenvolvimento.

Parece remendo e é melhor do que parece: **se ninguém usou o site, não há nada
novo para guardar**. Um cron sobre dados parados só produziria cópias iguais. O
que a carona não garante é o intervalo — duas semanas sem entrar e o backup tem
duas semanas, mas também tem tudo, porque nada mudou.

A geração nunca derruba a página: se falhar, a falha vai para o log e o painel
responde normalmente.

### No celular

A barra lateral some e entra uma **barra de baixo**, flutuante e translúcida.
Duas razões, nenhuma estética: dez destinos não cabem numa linha — viravam
três fileiras de ícones sem rótulo — e o alto da tela é justamente onde o
polegar não chega.

A foto fica no alto da tela, como no desktop, e leva ao perfil. Ela rola com
a página de propósito: fixa, custaria uma faixa permanente numa tela pequena,
e o que precisa estar sempre ao alcance é a navegação — essa está embaixo.

São quatro alvos de ~81×55px (Este mês, Histórico, Cartões, Mais); o resto
mora na folha **Mais**, um `<dialog>` nativo. Nativo de propósito: ele prende
o foco dentro, fecha no Escape e deixa o fundo inerte sem uma linha de JS
para isso.

O vidro é `backdrop-filter`, com o fundo tirado do `--carta` do tema — por
isso ele acompanha claro e escuro em vez de ser um branco cravado. Onde
`backdrop-filter` não existe, o fundo vira sólido: feio é melhor que
ilegível. A inspiração veio do GlassSurface do React Bits, mas nada foi
instalado — o projeto continua sem dependência de runtime.

O item atual segue sendo o único bloco sólido, como na barra lateral; aqui o
bloco fica só atrás do ícone, porque sólido no item inteiro apagaria o vidro.

### Rolagem lateral

Resolvida na raiz. `.app-shell` usa `align-items: flex-start` para alinhar ao
topo enquanto é uma **linha**; virando **coluna** no celular, esse mesmo valor
passou a reger a largura, e `.app-content` esticava até 586px numa tela de
375. Todas as telas rolavam de lado por causa disso — não das tabelas nem do
gráfico. Em coluna o certo é `stretch`.

As caixas que rolam por dentro (`.tabela-wrapper`, `.grafico-rolagem`)
ganharam `min-width: 0`: sem isso elas crescem até o tamanho do conteúdo e
quem rola passa a ser a página.

### Barra lateral

Trilho estreito só de ícones (4,75rem), com a foto no topo. Abre de dois jeitos,
e eles **não** são a mesma coisa:

| | Como | O que faz com o espaço | Fica guardado? |
|---|---|---|---|
| **Espiar** | mouse parado em cima, 320 ms | o painel abre **por cima** do conteúdo | não |
| **Fixar** | clique no `»` | a moldura cresce, o conteúdo **cede lugar** | sim |

Por isso a barra é duas coisas: `.sidebar` é a moldura, que só reserva espaço na
página, e `.trilho` é o painel, que desenha. Se espiar empurrasse o conteúdo,
cada passada de mouse refluiria gráficos e tabelas embaixo do cursor.

Fechar demora um pouco mais que abrir (240 ms contra 320): atravessar o menu a
caminho de outra coisa não deve abrir nada, mas sair por um instante — passar
pela borda, mirar um item — não deve fechar. Quem está fixado ignora o espiar.

A foto acompanha: 2,75rem no trilho, 4,5rem com o menu aberto, sempre centrada.

Os ícones são SVG inline, escritos à mão, no mesmo gabarito (24×24, traço 1.6).
Não há CDN nem fonte de ícones de propósito: o app roda offline no XAMPP e não
tem etapa de build. Inline eles herdam `currentColor` e seguem o tema sozinhos.

`:focus-within` abre o painel também, senão quem anda de Tab nunca veria os
rótulos. E eles não usam `display: none` quando o menu está fechado — vão para
fora da tela com `clip-path`, então continuam existindo para o leitor de tela.

Em telas estreitas o trilho vira barra horizontal: o painel volta ao fluxo, o `»`
some e não há o que espiar, porque tudo já está à vista.

Os itens são agrupados em três camadas por função — o que se consulta, o que se
configura e a conta — separadas só por espaço e um fio.

### Modo escuro

Segue o sistema operacional por padrão, com um botão na barra lateral que
sobrepõe a escolha e persiste em `localStorage`. O tema é aplicado por um script
no `<head>`, antes da pintura, senão a página pisca no tema errado ao abrir.

Não é o claro invertido: os oito matizes foram **re-escalonados** para a superfície
escura e revalidados contra ela (banda de luminosidade, piso de croma, separação
para daltonismo e contraste ≥ 3:1), e os textos foram medidos (≥ 4,5:1; rótulos ≥ 3:1).
`Paleta::CATEGORICAS_ESCURAS` guarda o passo escuro de cada matiz claro.

Os SVG são montados no servidor, que não sabe o tema de quem está olhando. Por isso
`Paleta::corCss()` devolve `var(--c-azul, #257de0)` em vez de hex cravado, e quem
troca o tom é a folha de estilo. Esse valor **sempre** sai das constantes da classe,
nunca da string recebida — ele entra num atributo `style`, e ali não se injeta
entrada de usuário.

> Os tokens escuros aparecem **duas vezes** no CSS de propósito — uma sob
> `prefers-color-scheme`, outra sob `[data-theme="dark"]`, porque CSS puro não tem como
> reaproveitar o bloco. Mexeu num, mexa no outro; um teste do `PaletaTest` cobre a
> parte PHP, e os dois blocos têm de manter a mesma lista de tokens.

## Perfil

`/perfil` reúne os dados da conta. A barra lateral leva até lá pelo avatar e pelo
menu; antes, o avatar era um formulário de upload solto e **a foto era a única
coisa da conta que dava para mudar**.

O que exige a senha atual, e por quê:

| Ação | Pede a senha? |
|---|---|
| Trocar o nome | não — é cosmético |
| Trocar a foto / remover | não |
| **Trocar o e-mail** | **sim** — é a credencial de entrada |
| **Trocar a senha** | **sim** |
| **Excluir a conta** | **sim**, mais a palavra `EXCLUIR` digitada |

O e-mail pede senha porque é com ele que se entra: sem essa barreira, quem
pegasse uma sessão aberta trocaria o login e trancaria o dono para fora. Depois de
uma troca de senha bem-sucedida o identificador de sessão é regerado
(`session_regenerate_id(true)`), então um identificador antigo deixa de valer,
e o bloqueio por tentativas é zerado — quem provou a senha atual não deve seguir
preso a um bloqueio velho.

As regras vivem em `ProfileService`, que não toca sessão nem cabeçalho e devolve
só a lista de erros. É o que permite testá-las sem servidor nem banco.

### Excluir a conta

Dois freios, porque travam erros diferentes: a **senha** prova que é o dono e não
alguém numa sessão esquecida aberta; a **palavra digitada** prova que é
intencional — senha se digita no automático, `EXCLUIR` não. Antes de perguntar, a
tela mostra em números o que vai embora ("Some com 4 lançamentos, 1 despesa
fixa…"), porque "tudo será apagado" é abstrato e `4 lançamentos` não é.

> **A ordem da exclusão é obrigatória, não estilo.**
> `usuarios` cascateia para as cinco tabelas filhas, mas `lancamentos.categoria_id`
> e `despesas_fixas.categoria_id` apontam para `categorias` com `RESTRICT`. Um
> `DELETE FROM usuarios` direto morre com o **erro 1451**: a cascata tenta apagar
> as categorias enquanto ainda há linhas apontando para elas. Por isso
> `PdoUserRepository::excluirConta()` apaga as filhas à mão primeiro, e só depois
> as categorias e a conta — tudo numa transação, porque meia exclusão deixaria um
> login abrindo um app vazio.

`tests/Integration/ExclusaoDeContaTest.php` trava esse comportamento contra o
MySQL de verdade, inclusive o `DELETE` ingênuo falhando e o rollback no meio do
caminho. Um dublê em memória nunca pegaria um erro de ordem de chave estrangeira.

O arquivo da foto só é apagado **depois** do commit: se a transação voltasse
atrás, a conta continuaria de pé apontando para uma foto que não existe mais. O
pior caso na ordem escolhida é um arquivo órfão — chato, não destrutivo.

## Modelo de dados

Todas as tabelas de lançamento (`lancamentos`, `rendas`, `despesas_fixas`, `historico_mensal`) possuem `usuario_id` com chave estrangeira para `usuarios`, garantindo isolamento total entre contas. A tabela `usuarios` guarda `nome`, `email` (único), `senha` (hash), `foto`, `tentativas_login` e `bloqueado_ate` (controle de bloqueio por tentativas).

`categorias` também pertence a um usuário, com `UNIQUE (usuario_id, nome, tipo)`, e `lancamentos.despesa_fixa_id` liga cada lançamento gerado à despesa fixa que o originou, com `UNIQUE (despesa_fixa_id, data_competencia)` impedindo duplicata no mesmo mês.

> **Para apagar uma conta, apague na ordem.** `categorias` cascateia de `usuarios`, mas `lancamentos.categoria_id` é `RESTRICT` — de propósito, para que excluir uma categoria nunca apague histórico. O efeito colateral é que um `DELETE FROM usuarios` direto falha enquanto houver lançamentos: remova antes `lancamentos`, `despesas_fixas`, `rendas` e `historico_mensal` do usuário. É o que `PdoUserRepository::excluirConta()` faz, numa transação — ver a seção "Excluir a conta".

## Como rodar localmente

1. Copie `.env.example` para `.env` e configure:

   ```text
   APP_ENV=local

   DB_DRIVER=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_NAME=meus_gastos
   DB_USER=root
   DB_PASSWORD=

   MIGRATION_TOKEN=
   ADMIN_LOGIN=Admin
   ADMIN_EMAIL=
   ADMIN_PASSWORD=
   ```

   O `.env` é ignorado pelo Git e nunca deve ser versionado.

   `MIGRATION_TOKEN` é obrigatório e precisa ter **pelo menos 32 caracteres** — sem isso a migração
   se recusa a rodar. Gere o seu:

   ```bash
   php -r "echo bin2hex(random_bytes(32));"
   ```

   `ADMIN_PASSWORD` é opcional: deixe em branco para não criar nenhum usuário pela migração e se
   cadastrar pela própria tela `/registrar` — é o caminho recomendado. Se preencher, use uma senha
   forte; a conta é criada apenas na primeira vez e migrações seguintes nunca sobrescrevem a senha
   de um usuário existente.

2. Crie o banco de dados (uma vez):

   ```sql
   CREATE DATABASE meus_gastos CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

3. Suba um servidor PHP apontando para `public/`:

   ```bash
   php -S 127.0.0.1:8000 -t public
   ```

4. Rode a migração uma única vez, usando o mesmo token definido em `MIGRATION_TOKEN`:

   ```text
   http://127.0.0.1:8000/migrate.php?token=SEU_TOKEN
   ```

   Isso cria as tabelas e popula as categorias padrão. Depois de rodar, remova `public/migrate.php`
   do servidor ou bloqueie o acesso a ele.

5. Acesse `http://127.0.0.1:8000/login` e clique em **Criar conta** para se cadastrar.

   A pasta `public/uploads/avatars/` já vem no repositório e é onde as fotos de perfil são salvas —
   ela só precisa de permissão de escrita para o usuário do servidor web.

## Rotas

| Método | Rota | Descrição |
|---|---|---|
| GET/POST | `/login` | Autenticação |
| GET | `/logout` | Encerra a sessão |
| GET/POST | `/registrar` | Cadastro de novo usuário |
| GET | `/perfil` | Dados da conta: foto, nome, e-mail e senha |
| POST | `/perfil/nome` | Troca o nome |
| POST | `/perfil/email` | Troca o e-mail (exige a senha atual) |
| POST | `/perfil/senha` | Troca a senha (exige a senha atual) |
| POST | `/perfil/agenda` | Gera (ou troca) o link do calendário |
| POST | `/perfil/agenda/revogar` | Revoga o link do calendário |
| GET | `/agenda.ics` | Feed de calendário das faturas — **sem sessão**, autenticado pelo token `?t=` |
| POST | `/perfil/foto` | Envia a foto de perfil |
| POST | `/perfil/foto/remover` | Remove a foto de perfil |
| POST | `/perfil/excluir` | Exclui a conta e tudo que é dela |
| GET | `/dashboard` | Painel principal do mês corrente |
| POST | `/gastos` | Lança um gasto variável |
| POST | `/gastos/{id}/editar` | Edita um gasto variável |
| POST | `/gastos/{id}/excluir` | Remove um gasto variável |
| GET/POST | `/despesas-fixas` | Lista e cadastra despesas fixas |
| POST | `/despesas-fixas/{id}/editar` | Edita uma despesa fixa |
| POST | `/despesas-fixas/{id}/excluir` | Remove uma despesa fixa |
| GET/POST | `/renda` | Lista e registra rendas, com data de vigência |
| POST | `/renda/{id}/editar` | Edita uma renda |
| POST | `/renda/{id}/excluir` | Remove uma renda |
| GET | `/historico` | Histórico de meses fechados |
| GET/POST | `/categorias` | Lista e cria categorias |
| POST | `/categorias/{id}/editar` | Edita nome e cor (o tipo não muda) |
| POST | `/categorias/{id}/arquivar` | Arquiva ou reativa uma categoria |
| POST | `/categorias/{id}/excluir` | Exclui uma categoria sem uso |
| GET/POST | `/cartoes` | Lista os cartões, com o estado da fatura, e cadastra |
| POST | `/cartoes/{id}/editar` | Edita nome e os dias de fechamento e vencimento |
| POST | `/cartoes/{id}/ativar` | Desativa ou reativa (desativado não avisa) |
| POST | `/cartoes/{id}/excluir` | Remove um cartão |
| GET | `/importar` | Tela de envio do extrato |
| POST | `/importar` | Lê o arquivo e mostra a revisão (não grava) |
| POST | `/importar/confirmar` | Grava as linhas confirmadas |
| GET | `/exportar` | Tela de exportação |
| POST | `/exportar/csv` | Baixa os lançamentos em planilha |

## Segurança

- Senhas com `password_hash` / `password_verify` (nunca em texto puro)
- Token CSRF validado em todos os formulários que alteram dados
- Bloqueio temporário de conta após tentativas de login erradas consecutivas
- Todas as consultas usam **prepared statements** via PDO
- Views escapam HTML (`htmlspecialchars`) para evitar XSS
- Cada usuário só acessa seus próprios dados, reforçado em toda consulta por `usuario_id`
- **Apenas `public/` fica exposta na web** — `.env`, `.git/`, `app/` e as migrações SQL ficam fora do alcance do navegador
- Cookie de sessão com `HttpOnly`, `SameSite=Lax`, `Secure` em HTTPS e `use_strict_mode` (protege contra fixação de sessão)
- Redirecionamentos de "voltar" usam apenas o caminho do `Referer`, nunca a URL completa — não há como forjar um redirect para fora do site
- Upload de avatar validado por MIME **e** por decodificação real da imagem; a pasta de uploads não executa PHP
- `/migrate.php` exige um token de 32+ caracteres e nunca sobrescreve a senha de um usuário existente
- Três cabeçalhos de segurança em toda resposta (ver abaixo)

### Os três cabeçalhos, e os dois que ficaram de fora

`App\Core\CabecalhosDeSeguranca` manda, em toda resposta do app:

| Cabeçalho | Valor | Por quê |
|---|---|---|
| `X-Content-Type-Options` | `nosniff` | O navegador respeita o `Content-Type` declarado em vez de adivinhar pelo conteúdo. Importa porque a pasta de uploads recebe arquivo de usuário: sem isso, um "JPEG" com HTML dentro pode virar página e rodar script na origem do app. |
| `X-Frame-Options` | `DENY` | Contra clickjacking. `DENY` e não `SAMEORIGIN` porque o app não se coloca em iframe em lugar nenhum — permitir o mesmo domínio seria deixar aberta uma porta que ninguém usa. |
| `Referrer-Policy` | `same-origin` | Nenhuma URL daqui sai no `Referer` de requisição para fora. As URLs carregam contexto financeiro, e `same-origin` é viável porque o app não tem link externo nenhum. |

O mesmo trio está em `public/.htaccess`, e não é redundância: CSS, fontes e as
fotos enviadas são servidos pelo Apache direto, sem passar pelo PHP. Onde
`mod_headers` não existe o bloco é ignorado e as respostas do app seguem
protegidas pelo PHP — a proteção degrada, não some.

Lá o diretivo é `setifempty`, não `set`. `Header always set` não enxerga o
cabeçalho que o PHP já mandou: ele acrescenta em vez de substituir, e a resposta
sai com cada cabeçalho duplicado. Com `setifempty` o Apache só preenche o que
falta.

**Content-Security-Policy ficou de fora de propósito.** O app tem `<script>`
inline no header e no footer, então uma CSP honesta exigiria nonce por
requisição. Uma CSP frouxa o bastante para aceitar inline (`unsafe-inline`) não
protege contra quase nada e ainda dá a impressão de proteger — pior do que não
ter. Quando os scripts saírem para arquivo, vale a pena.

**Strict-Transport-Security também ficou de fora.** Ele diz ao navegador para
nunca mais usar HTTP neste domínio, e isso não se desfaz pelo servidor. Num app
que roda em `http://localhost` e numa hospedagem gratuita, é fácil se trancar do
lado de fora.