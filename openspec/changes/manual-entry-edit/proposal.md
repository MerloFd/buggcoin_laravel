# Proposta: manual-entry-edit

## Por quê

A mudança `manual-entries` deixou a edição de fora: para corrigir um valor era preciso excluir e lançar de novo.

## O que muda

- `PATCH /transactions/{id}` altera direção, valor, descrição, categoria e data de um lançamento manual.
- Transações do banco nunca são alteradas aqui (403).
- Criar e editar usam a mesma validação, e o valor passa por `TypedAmount` (centavos inteiros, sem `float`).
- O detalhe da transação ganha "Editar lançamento", que abre o mesmo diálogo do "Novo lançamento" já preenchido.
- A lista de transações passa a enviar a data ISO (`occurredOn`) que o diálogo precisa.
- Editar valor, data ou direção faz a conciliação procurar candidatos de novo (mudança `reconciliation`).

## Fora do escopo

- Mover um lançamento manual para outra conta.
- Histórico de alterações.
