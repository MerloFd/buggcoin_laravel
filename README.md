<p align="center">
  <img src="public/images/logo-buggcoin.png" alt="BuggCoin" height="72">
</p>

# BuggCoin

[![tests](https://github.com/MerloFd/buggcoin_laravel/actions/workflows/tests.yml/badge.svg)](https://github.com/MerloFd/buggcoin_laravel/actions/workflows/tests.yml)
![PHP 8.4](https://img.shields.io/badge/PHP-8.4-777BB4?logo=php&logoColor=white)
![Laravel 13](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![Vue 3](https://img.shields.io/badge/Vue-3-4FC08D?logo=vuedotjs&logoColor=white)
![TypeScript](https://img.shields.io/badge/TypeScript-3178C6?logo=typescript&logoColor=white)

Aplicação web de finanças pessoais que importa as contas bancárias via Open Finance e responde três perguntas: **quanto gastei no mês, quanto ainda posso gastar e quanto já está comprometido nos próximos meses.**

## Funcionalidades

- **Sincronização bancária** via [Pluggy](https://pluggy.ai) (Open Finance): contas, cartões e transações dos últimos 90 dias, agendada a cada 4 horas e sob demanda, sem duplicar nada.
- **Início:** saldo do mês, ritmo de gasto contra o mês anterior, destaques automáticos, gráfico do gasto acumulado, gastos por categoria, onde mais gastou e o que vem nos próximos 30 dias.
- **Transações:** lista por dia com busca, filtro por origem e categoria, detalhe da transação e navegação entre meses.
- **Lançamento manual** para o que o banco não traz, como dinheiro em espécie.
- **Compromissos:** fatura aberta com vencimento e uso do limite, parcelamentos com progresso e quanto vence em cada um dos próximos meses.
- **Bancos:** status de cada conexão, sincronização por banco, liga/desliga e cadastro de nova conexão.
- **Uso no celular e no PC:** barra inferior no celular; menu lateral recolhível, header com busca e paleta de comandos (`Ctrl+K`) no desktop.
- **Privacidade e segurança:** modo que oculta todos os valores, tema claro e escuro, login com 2FA e passkeys, usuário único.

## Destaques técnicos

| Desafio                            | Solução                                                                                           | Código                                                                       |
| ---------------------------------- | ------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------- |
| Valores sem erro de arredondamento | Dinheiro em centavos inteiros, com a direção em coluna própria                                    | [`Transaction`](app/Models/Transaction.php)                                  |
| Importar sem duplicar              | Índice único no id externo e reconhecimento de transação recriada pelo banco com outro id         | [`SyncBank`](app/Actions/SyncBank.php)                                       |
| Dados do banco que mudam           | Janela de 90 dias, compras em moeda estrangeira somadas em reais, dia do banco preservado         | [`PluggyTransactionMapper`](app/Services/Pluggy/PluggyTransactionMapper.php) |
| API externa com segurança          | Credenciais só no servidor, chave em cache criptografada, erros sem dados sensíveis, retentativas | [`PluggyClient`](app/Services/Pluggy/PluggyClient.php)                       |
| Demonstrar sem banco real          | Um Pluggy simulado alimenta o fluxo real de sincronização e nunca sobe em produção                | [`FakePluggyClient`](app/Services/Pluggy/FakePluggyClient.php)               |
| Compromissos futuros               | Parcelas a partir do que o banco informa e projeção mês a mês                                     | [`Commitments`](app/Actions/Commitments.php)                                 |
| Previsões honestas                 | "O que vem aí" separa fatura, agendado, parcela e provável, e nada disso entra nos totais         | [`UpcomingItems`](app/Actions/UpcomingItems.php)                             |

## Arquitetura

```mermaid
flowchart LR
    bank["Bancos"] --> pluggy["Pluggy<br/>Open Finance"]
    pluggy --> client["PluggyClient"]
    scheduler["Agendador<br/>a cada 4h"] --> job["Job de sincronização"]
    button["Sincronizar agora"] --> job
    job --> client
    job --> db[("MySQL")]
    manual["Lançamento manual"] --> db
    db --> actions["Resumo do mês<br/>Compromissos<br/>O que vem aí"]
    actions --> ui["Laravel + Inertia + Vue"]
```

### Modelo de dados

```mermaid
erDiagram
    BANK_CONNECTION |o--o{ ACCOUNT : possui
    ACCOUNT ||--o{ TRANSACTION : registra

    BANK_CONNECTION {
        string pluggy_item_id UK
        string connector_name
        enum status
        boolean sync_enabled
    }
    ACCOUNT {
        string pluggy_account_id UK
        enum type
        bigint balance_cents
        date bill_due_on
    }
    TRANSACTION {
        string pluggy_transaction_id UK
        enum source
        enum direction
        bigint amount_cents
        date occurred_on
        int installment_number
        int installment_total
    }
```

## Stack

- **Back-end:** PHP 8.4, Laravel 13, Fortify, MySQL 8.4; fila e agendador no próprio banco
- **Front-end:** Vue 3, TypeScript, Inertia 3, Tailwind CSS 4, shadcn-vue
- **Testes e qualidade:** Pest 5 (inclusive testes de navegador com Playwright), Larastan nível 7, Pint, vue-tsc, GitHub Actions

## Qualidade

Cada push na `main` roda no CI testes, análise estática, checagem de tipos, lint e formatação. Nos testes, qualquer requisição HTTP não simulada falha, então a suíte nunca acessa a API bancária real.

```bash
composer ci:check
```

## Como executar

**Requisitos:** PHP 8.4 com `pdo_mysql`, `pdo_sqlite` e `sockets`, Composer, Node 22+ e Docker.

```bash
git clone https://github.com/MerloFd/buggcoin_laravel.git
cd buggcoin_laravel
cp .env.example .env
```

Preencha `DB_PASSWORD`, `OWNER_NAME`, `OWNER_EMAIL` e `OWNER_PASSWORD` no `.env`. Depois:

```bash
docker compose up -d --wait
composer setup
php artisan db:seed
composer dev
```

**Sem conta no Pluggy:** com `PLUGGY_FAKE=true` no `.env`, rode `php artisan bank:demo` para conectar dois bancos fictícios com transações, cartão e parcelamentos.

## Deploy

O app roda numa VPS Ubuntu 24.04 com Nginx, PHP-FPM e MySQL em Docker, HTTPS do Let's Encrypt e backup diário criptografado. Os arquivos ficam em [`deploy/`](deploy), e um assistente guia cada passo, da contratação da VPS ao app instalado no celular:

```bash
bash scripts/deploy-wizard.sh
```

O ambiente `demo` usa as regras de produção com dados fictícios e um aviso visível; `production` exige o Pluggy real.

## Roadmap

- [x] Autenticação com 2FA e passkeys, design system com tema claro e escuro
- [x] Sincronização bancária, telas de transações e bancos
- [x] Início com resumo do mês, lançamento manual e compromissos
- [x] Layout desktop com menu lateral, busca e paleta de comandos
- [ ] Conciliação assistida (duplicatas e transferências entre contas)
- [ ] Limite do mês e "quanto ainda posso gastar"
- [x] PWA instalável e scripts de deploy
- [ ] App no ar

As especificações e as decisões de cada etapa ficam em [`openspec/`](openspec/changes).
