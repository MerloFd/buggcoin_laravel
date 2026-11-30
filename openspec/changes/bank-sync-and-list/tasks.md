# Tarefas: bank-sync-and-list

## 1. Fundação
- [x] 1.1 `laravel new buggcoin` com o starter kit de Vue (Inertia, TypeScript, shadcn-vue, Fortify, Wayfinder) e Pest
- [x] 1.2 `docker-compose.yml` só com MySQL 8.4; `.env.example` com `PLUGGY_CLIENT_ID`, `PLUGGY_CLIENT_SECRET`, `PLUGGY_BASE_URL`
- [x] 1.3 Larastan nível 7, Pint, `npm run types:check` (vue-tsc) e `npm run check` configurados e passando no projeto vazio
- [x] 1.4 2FA ativado no Fortify; registro de novos usuários desligado (um usuário criado por seeder)
- [x] 1.5 Tokens do design system no tema do shadcn-vue (escuro como padrão), fontes Familjen Grotesk, Inter e IBM Plex Mono
- [x] 1.6 Interface do starter kit em pt-BR (telas de login e configurações, componentes e mensagens do servidor)

## 2. Dados
- [x] 2.1 Migration e model `BankConnection`
- [x] 2.2 Migration e model `Account`
- [x] 2.3 Migration e model `Transaction` com índice único em `pluggy_transaction_id`, enums `source`, `direction`, `status` e `pluggy_category` (texto, nulo); só as colunas desta mudança
- [x] 2.4 Factories dos três models

## 3. Client do Pluggy
- [x] 3.1 Ler a doc atual de `POST /auth`, `GET /items/{id}`, `GET /accounts` e `GET /v2/transactions` (paginação) e anotar os endpoints no topo do service
- [x] 3.2 `app/Services/Pluggy/PluggyClient.php` com auth em cache e os três métodos de leitura, todos testados com `Http::fake()`
- [x] 3.3 Action `ConnectBank` (busca o item, cria a `BankConnection` com nome e logo, recusa item inexistente ou duplicado) e comando `bank:connect {itemId}` que a usa

## 4. Sync (testes primeiro)
- [x] 4.1 Testes dos cenários de `specs/bank-sync/spec.md`, todos falhando
- [x] 4.2 Conversão de valores (`amount` + `type` → `amount_cents` + `direction`)
- [x] 4.3 Job `SyncBankConnection` com upsert, janela de datas e tratamento de falha
- [x] 4.4 Comando `bank:sync` e agendamento a cada 4 horas
- [x] 4.5 Todos os testes de 4.1 passando
- [x] 4.6 Códigos de falha na conexão e Pluggy simulado (`PLUGGY_FAKE`) fora de produção

## 5. Telas
- [x] 5.1 Layout mobile com a barra de navegação inferior (Início, Transações, Compromissos, Bancos); Início e Compromissos como placeholders
- [x] 5.2 Tela Transações seguindo o artboard Transações (sem os banners de conciliação)
- [x] 5.3 Tela Bancos seguindo o artboard Bancos, com liga/desliga e "Sincronizar agora"
- [x] 5.3b Botão "Adicionar banco" na tela Bancos: campo para colar o item ID, usando a action `ConnectBank`, com os erros de item inexistente e duplicado
- [x] 5.3c Modo privacidade (ocultar valores), seletor de mês e estados vazio, carregando e erro nas duas telas
- [x] 5.4 Teste de navegador do Pest: login → Bancos → Sincronizar agora (Pluggy falso) → Transações lista os itens
- [x] 5.5 Início com resumo descritivo do mês (saldo, entradas e saídas, destaques, ritmo do mês, categorias, onde mais gastou, recentes) e o logo do besouro

## 6. Fechamento
- [ ] 6.1 Rodar `bank:connect` com os dois item IDs reais e `bank:sync` contra o Pluggy de verdade
- [ ] 6.2 Conferir no app 5 transações recentes contra o app de cada banco
- [ ] 6.3 Responder no `design.md` as perguntas abertas (id de pendente, atraso real)
- [ ] 6.4 `composer test`, Pint, PHPStan e typecheck passando; arquivar a mudança
