# Proposta: home-free-to-spend

## Por quê

O Início respondia "quanto gastei", mas não "quanto ainda posso gastar". Entradas menos saídas não basta: parte do dinheiro já tem destino no mês (parcelas, contas que ainda não caíram).

## O que muda

- O destaque do mês corrente passa a ser **livre para gastar até o fim do mês**:
  `livre = entradas do mês − saídas do mês − compromissos ainda a pagar no mês`.
- **Por dia** = livre ÷ dias restantes, contando hoje. Livre negativo: sem valor por dia, com aviso.
- **A pagar no mês** = o que é do mês e ainda não apareceu como transação: a próxima parcela de cada compra parcelada, lançamentos agendados pelo banco e repetições mensais prováveis.
- A fatura aberta do cartão **não** entra no "a pagar": as compras já contaram quando foram feitas, e o pagamento da fatura só move dinheiro entre contas.
- Transferências e lançamentos unidos pela conciliação ficam fora de todos os totais.
- Mês fechado continua mostrando entradas − saídas.
- **Limite do mês** (tabela `budgets`, um valor fixo por mês, independente das entradas): cartão com gasto, a pagar (listrado), marcador do ritmo ideal e estado (dentro do ritmo, acima do ritmo, limite estourado). Vazio remove o limite.
- O gráfico do mês ganha a **projeção** tracejada (média diária até hoje + vencimentos de cada dia) e a linha do limite.
- O texto digitado como valor vira centavos numa única classe (`App\Support\TypedAmount`), usada pelo lançamento manual e pelo limite.

## Decisões a confirmar pelo dono

- Os casos de teste das regras de saldo livre são do dono do projeto. Os testes em `tests/Feature/Screens/FreeToSpendTest.php` foram derivados do modelo de dados, palavra por palavra, e ficam para revisão.
- A fatura aberta fora do "a pagar no mês" (ver acima).

## Fora do escopo

- Limite por categoria.
- Repetir o limite automaticamente no mês seguinte.
