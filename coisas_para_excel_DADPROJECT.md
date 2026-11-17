# Conteúdo para o Excel da entrega intermédia

Grupo 36 — DAD Checkers. Texto pronto a copiar para `grp_intermediate_report_36.xlsx`.

O template tem um `FIM` na linha 17: não acrescentar linhas, apenas preencher as células existentes.

---

## Células já preenchidas (confirmar)

| Célula | Conteúdo |
|---|---|
| B2 | `36` |
| B4 / E4 | `2021154586` / `Nuno Miguel de Sousa Ferreira` |
| B5 / E5 | `2024148136` / `Simão Pedro Ferreira Monteiro` |
| B6 / E6 | `2023146786` / `João Pedro Eugénio Fernandes` |

---

## Colunas B e E (linhas 14, 15 e 16)

- **B14, B15, B16 — Estado da Implementação:** `Implementado`
- **E14, E15, E16 — Origem da Implementação:** `Própria (evolução do código dos laboratórios 03–05)`

> Se a célula for uma lista fechada que só permita `Não Implementado` / `Implementação Fornecida`,
> escolher `Implementação Fornecida` e acrescentar na coluna H: “implementação própria, baseada nos labs”.

---

## A9 — Instruções especiais para validar as funcionalidades

```text
A plataforma está disponível em http://web-dad-group-36-172.22.21.253.sslip.io,
acessível a partir da rede da escola ou da VPN institucional.

R1 (API): abrir a aplicação, escolher Login no menu e autenticar com
test@example.com / password. Após o login o menu mostra o nome do utilizador e a
página inicial identifica a sessão; alternativamente, GET /api/users/me com
"Authorization: Bearer <token>" devolve o utilizador e o mesmo pedido sem token
devolve 401.

R2 (WebSocket): escolher About no menu e, na secção de teste de WebSockets,
enviar uma mensagem; a mensagem devolvida pelo servidor (echo) aparece
imediatamente na página.

R3 (SPA): os dois testes acima são feitos exclusivamente pela interface Vue,
sem ferramentas externas.

Credenciais: test@example.com / password (existem mais 10 utilizadores de
demonstração com a mesma password).
```

---

## A11 — Observações Gerais

```text
A plataforma está dividida em três componentes: SPA em Vue 3 servida por Nginx,
API REST em Laravel 13 com autenticação por tokens Sanctum e base de dados
SQLite, e servidor Node.js com Socket.IO. Os três são expostos por um único
host no ingress, com os caminhos /, /api e /socket.io; o frontend usa caminhos
relativos, pelo que não existe configuração de CORS nem URLs fixas no código.

A base de dados SQLite reside num PersistentVolumeClaim, pelo que os dados
sobrevivem a reinícios e a novos deploys do pod da API (uma única réplica, por
limitação do SQLite). As migrações correm no arranque e o seed é automático e
idempotente, criando os utilizadores de demonstração.

O deploy local é reproduzível com docker compose (inclui um gateway Nginx que
replica o ingress) e o deploy no cluster é feito a partir dos manifests em k8s/
e do script scripts/deploy.ps1.

Para a entrega final falta implementar o jogo: motor de regras das damas
portuguesas, multiplayer, bot, espetadores, carteira e pagamentos, ranking,
torneios e painel de administração.
```

---

## H14 — Observações de R1 (REST Endpoints (Laravel))

```text
POST /api/login valida as credenciais e devolve um token Bearer; GET
/api/users/me devolve o utilizador autenticado; /api/users está protegido por
auth:sanctum; pedidos sem token devolvem 401. Testado localmente e no cluster
através do ingress.
```

---

## H15 — Observações de R2 (Web Sockets Echo)

```text
Servidor Node.js + Socket.IO no caminho /socket.io, com o evento echo que
devolve a mensagem recebida. Expõe também /health para as probes do Kubernetes.
Validado com os transportes websocket e polling.
```

---

## H16 — Observações de R3 (Vue UI App for Testing R1 and R2)

```text
SPA em Vue 3 com Vue Router e Pinia: página de Login (R1), página About com
teste de echo e leitura de /api/metadata (R2), estados de erro visíveis e
fallback de rotas no Nginx para funcionar em refresh direto.
```

---

## Avisos

1. O URL das instruções (A9) só é válido **depois do deploy**. Se o hostname final for
   diferente, atualizar a primeira linha.
2. A coluna H pede “identificação do que foi feito ou do que falta fazer”; por isso a
   observação geral (A11) termina com o que falta para a entrega final. A intermédia é
   assumidamente um baseline.
