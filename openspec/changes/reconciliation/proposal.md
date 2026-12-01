# Proposta: reconciliation

## Por quê

Sem conciliação, os totais mentem em dois casos: uma compra lançada à mão e depois trazida pelo banco conta duas vezes, e um TED entre as próprias contas aparece como gasto numa e renda na outra.

## O que muda

- Tabela `reconciliations` (`kind`, `transaction_a_id`, `transaction_b_id`, `status`, `decided_at`), único por par e tipo.
- `transactions` ganha `is_transfer` e `merged_into_id`.
- A busca dispara quando entra uma transação de qualquer origem, e quando um lançamento manual muda de valor, data ou direção. Ela só sugere: nada muda nos totais até o usuário responder.
- **Duplicata (banco × manual)**: origem oposta, mesma direção, diferença de até 1 centavo ou 2% (o que for maior), datas a até 3 dias.
  - "É o mesmo": o manual ganha `merged_into_id` apontando para o do banco, que vira a fonte da verdade. O manual some das listas e dos totais.
  - "São diferentes": `rejected`, e o par nunca é sugerido de novo.
- **Transferência entre contas**: saída numa conta e entrada em outra, mesmo valor exato, até 1 dia.
  - Confirmada: as duas ganham `is_transfer` e saem dos totais.
- Respondida uma sugestão, as outras pendentes com as mesmas transações são descartadas.
- Banners na tela de Transações, um por sugestão, com os dois lados e as duas respostas.
- Os dados de demonstração trazem um TED entre os dois bancos e uma compra também lançada à mão.

## Decisões a confirmar pelo dono

- Os 2% da duplicata são calculados sobre o valor do banco (a fonte da verdade), para o resultado não depender da ordem de chegada.
- Um saque lançado à mão na Carteira é sugerido como transferência, não como renda.
- Os casos de teste da conciliação são do dono do projeto. Os testes em `tests/Feature/Screens/ReconciliationTest.php` foram derivados do modelo de dados e ficam para revisão.

## Fora do escopo

- Desfazer uma conciliação confirmada.
- Pagamento de fatura: continua reconhecido pelo `operationType` do Pluggy (`PAGAMENTO_FATURA`), sem pedir confirmação.
