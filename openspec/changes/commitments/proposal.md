# Proposta: commitments

## Por quê

A terceira pergunta do app: quanto já está comprometido nos próximos meses.

## O que muda

- O sync lê do Pluggy as parcelas de cada compra (`creditCardMetadata.installmentNumber` / `totalInstallments`) e o vencimento da fatura (`creditData.balanceDueDate`).
- Tela Compromissos: total devido, fatura aberta com vencimento e uso do limite, próximos 6 meses e cada parcelamento com o progresso.
- Regras do doc de modelo de dados: uma parcela conta como paga quando a transação daquele mês existe; o total devido é a soma das parcelas restantes mais a fatura aberta.
- "O que vem aí" no Início mostra a próxima parcela de cada compra com o número ("5 de 10"), em vez de adivinhá-la pelo histórico.

## Fora do escopo

- Histórico de faturas fechadas (`GET /bills`).
- Parcelas lançadas à mão.

## A revisar pelo dono

Os casos de teste das regras de parcelas são escritos pelo dono do projeto (regra do projeto). Os testes em `tests/Feature/Screens/CommitmentsTest.php` cobrem a leitura implementada e ficam para revisão.
