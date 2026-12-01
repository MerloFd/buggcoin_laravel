# Proposta: pwa-and-deploy

## Por quê

O app é usado principalmente no celular e precisa estar no ar para isso.

## O que muda

- PWA sem biblioteca nova: manifesto, ícones (normal e maskable) com o besouro sobre o fundo claro, service worker registrado só no build de produção e página offline.
- O service worker nunca guarda páginas nem dados financeiros: só arquivos de build com hash, ícones e imagens.
- Ambiente `demo`: regras de produção (sem debug, senhas fortes, comandos destrutivos bloqueados) com o Pluggy simulado, aviso visível "Dados de demonstração" e `noindex`. Em `production`, o Pluggy simulado continua proibido.
- `deploy/`: provisionamento do Ubuntu 24.04 (Nginx, PHP 8.4-FPM, Node 22, Docker para o MySQL, Certbot, UFW), pool PHP-FPM e worker da fila como o usuário `buggcoin`, agendador e backup diário criptografado por cron, script de deploy.
- `scripts/deploy-wizard.sh`: assistente que guia o dono da conta da VPS até o app no ar.

## Fora do escopo

- Deploy automático pelo GitHub Actions.
- Cloudflare na frente do servidor (o HTTPS é do Let's Encrypt direto no Nginx).
- Notificações push.
