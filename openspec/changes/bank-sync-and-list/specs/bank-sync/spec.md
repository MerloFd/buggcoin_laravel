## ADDED Requirements

### Requirement: Autenticação no Pluggy só no servidor
O sistema SHALL autenticar no Pluggy apenas no servidor, com credenciais lidas do `.env`, e SHALL NOT expor client id, client secret ou API key ao navegador.

#### Scenario: Props do Inertia não carregam credenciais
- **WHEN** qualquer página do app é renderizada
- **THEN** nenhuma prop enviada ao Vue contém o client id, o client secret ou a API key do Pluggy

### Requirement: Sync idempotente de transações
O sistema SHALL gravar cada transação do Pluggy uma única vez, identificada por `pluggy_transaction_id`.

#### Scenario: Rodar o sync duas vezes
- **WHEN** o sync roda duas vezes seguidas com a mesma resposta do Pluggy contendo 3 transações
- **THEN** existem exatamente 3 transações com `source = pluggy`

#### Scenario: Transação muda de pendente para efetivada
- **WHEN** uma transação já gravada com `status = pending` volta do Pluggy com status efetivado
- **THEN** a mesma linha passa a `status = posted`, sem criar outra

### Requirement: Conversão de valores para centavos
O sistema SHALL gravar valores em centavos inteiros e positivos, com a direção derivada do tipo da transação.

#### Scenario: Débito com centavos
- **WHEN** o Pluggy devolve `amount = -52.9` e `type = DEBIT`
- **THEN** a transação é gravada com `amount_cents = 5290` (R$ 52,90) e `direction = out`

#### Scenario: Crédito com arredondamento binário
- **WHEN** o Pluggy devolve `amount = 0.29` e `type = CREDIT`
- **THEN** a transação é gravada com `amount_cents = 29` (R$ 0,29) e `direction = in`

### Requirement: Sync respeita o liga/desliga por conexão
O sistema SHALL sincronizar apenas conexões com `sync_enabled = true`.

#### Scenario: Conexão desligada
- **WHEN** o sync agendado roda e o Banco 2 está com `sync_enabled = false`
- **THEN** nenhuma chamada ao Pluggy é feita para o item do Banco 2, e as transações dele permanecem como estavam

### Requirement: Janela de busca
O sistema SHALL buscar, em todo sync, as transações dos últimos 90 dias, sem limite de data final.

#### Scenario: Sync seguinte
- **WHEN** uma conexão com `last_synced_at = 2026-11-15` sincroniza em 2026-11-16
- **THEN** a busca de transações usa a data inicial 2026-08-18 e nenhuma data final

### Requirement: Falha não apaga dados
O sistema SHALL registrar o erro na conexão e manter todas as transações já gravadas quando o Pluggy falhar.

#### Scenario: Pluggy responde 401
- **WHEN** a autenticação no Pluggy responde 401 após as três tentativas
- **THEN** a conexão fica com `status = error`, `last_error = auth_failed`, `last_synced_at` não muda e nenhuma transação é apagada

### Requirement: Transação que muda de id
O sistema SHALL reaproveitar a linha existente quando o Pluggy recriar uma transação com outro id.

#### Scenario: Pendente recriada como efetivada
- **WHEN** existe uma transação pendente de 5290 centavos (R$ 52,90), "iFood", em 2026-11-15, e o Pluggy devolve no lugar dela uma efetivada com outro id, mesma data, valor e direção, e descrição "IFOOD *RESTAURANTE"
- **THEN** existe uma única transação, com o id novo e `status = posted`

#### Scenario: Duas compras iguais no mesmo dia
- **WHEN** o Pluggy devolve, na mesma leitura, duas transações de 1000 centavos (R$ 10,00), "Padaria", em 2026-11-15, com ids diferentes
- **THEN** existem duas transações

### Requirement: Moeda estrangeira em reais
O sistema SHALL somar transações em moeda estrangeira pelo valor cobrado na conta.

#### Scenario: Compra em dólar
- **WHEN** o Pluggy devolve `amount = 10`, `currencyCode = USD` e `amountInAccountCurrency = 57.31`
- **THEN** a transação é gravada com `amount_cents = 5731` (R$ 57,31), `original_amount_cents = 1000` e `original_currency = USD`

### Requirement: Data do banco
O sistema SHALL gravar como data o dia que o Pluggy informa, sem conversão de fuso.

#### Scenario: Meia-noite UTC
- **WHEN** o Pluggy devolve `date = 2026-11-15T00:00:00.000Z`
- **THEN** a transação é gravada com `occurred_on = 2026-11-15`
