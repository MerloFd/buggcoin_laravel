# Proposta: manual-entries

## Por quê

O banco não traz tudo, nem na hora: dinheiro em espécie, um Pix que ainda não apareceu. Sem lançamento manual, o mês fica incompleto.

## O que muda

- Botão "+" (celular), "Novo lançamento" (desktop) e comando na paleta abrem o formulário: saída ou entrada, valor, descrição, categoria e data.
- O valor digitado ("52,90", "1.234,56", "R$ 10") vira centavos inteiros, sem passar por `float`.
- Os lançamentos ficam numa conta "Carteira" (`type = manual`), sem banco por trás.
- Lançamentos manuais podem ser excluídos pelo detalhe da transação; transações do banco, nunca.
- A coluna `pluggy_category` passa a se chamar `category`: guarda a categoria do banco ou a digitada.

## Fora do escopo

- Editar um lançamento (por enquanto: excluir e lançar de novo).
- Tabela de categorias próprias.
- Conciliação com a transação do banco (mudança `reconciliation`).
