#!/usr/bin/env bash
#
# A wizard walks a human through a manual procedure, step by step.
#
# Everything above the "STAGES" marker is the wizard library: do not hand-edit
# it. Author the per-step stages below the marker.

set -euo pipefail

# ──────────────────────────────────────────────────────────────────────────
# Wizard library: delightful, consistent UX, identical across every wizard.
# ──────────────────────────────────────────────────────────────────────────

if [[ -t 1 ]] && command -v tput >/dev/null 2>&1 && [[ "$(tput colors 2>/dev/null || echo 0)" -ge 8 ]]; then
  BOLD=$(tput bold); DIM=$(tput dim); RESET=$(tput sgr0)
  BLUE=$(tput setaf 4); GREEN=$(tput setaf 2); YELLOW=$(tput setaf 3)
else
  BOLD=""; DIM=""; RESET=""; BLUE=""; GREEN=""; YELLOW=""
fi

# Author sets this at the top of the stages section.
TOTAL_STAGES=0

_STAGE_INDEX=0
ENV_FILE="${ENV_FILE:-.env}"
WRITTEN_ENV=()    # KEYs written to ENV_FILE this run
WRITTEN_SECRET=() # secret NAMEs set this run
SKIPPED=()        # things we couldn't do (e.g. gh missing)

# _clear wipes the terminal so only the current step is on screen. No-op when
# output isn't a terminal, so piped logs stay readable.
_clear() {
  [[ -t 1 ]] || return 0
  if command -v tput >/dev/null 2>&1 && tput clear 2>/dev/null; then return 0; fi
  printf '\033[2J\033[3J\033[H'
}

# banner "Title" shows the opening frame: what this wizard does.
banner() {
  _clear
  printf '\n%s%s  %s%s\n' "$BOLD" "$BLUE" "$1" "$RESET"
  printf '%s  %s stages%s\n\n' "$DIM" "$TOTAL_STAGES" "$RESET"
  printf '%s  You drive the browser; this wizard tells you exactly what to do and\n' "$DIM"
  printf '  captures the values you copy back. Stop any time with Ctrl-C and re-run\n'
  printf '  later, since it remembers values already saved.%s\n' "$RESET"
  pause "Ready to start?"
}

# stage "Name" clears the screen, then announces a stage and shows progress.
# Clearing keeps only the current step on screen.
stage() {
  _clear
  _STAGE_INDEX=$((_STAGE_INDEX + 1))
  printf '\n%s%s▸ Stage %s/%s · %s%s\n' \
    "$BOLD" "$BLUE" "$_STAGE_INDEX" "$TOTAL_STAGES" "$1" "$RESET"
}

# say "..." prints a plain instruction line.
say()  { printf '  %s\n' "$1"; }
# step "..." is a numbered-feeling action the human takes in the browser.
step() { printf '  %s•%s %s\n' "$BLUE" "$RESET" "$1"; }
note() { printf '  %s%s%s\n' "$DIM" "$1" "$RESET"; }
warn() { printf '  %s⚠ %s%s\n' "$YELLOW" "$1" "$RESET"; }

# open_url URL opens it in the human's browser, cross-platform incl. WSL.
open_url() {
  local url="$1"
  printf '  %s↗ opening%s %s\n' "$GREEN" "$RESET" "$url"
  { if   command -v wslview     >/dev/null 2>&1; then wslview "$url"
    elif command -v explorer.exe >/dev/null 2>&1; then explorer.exe "$url"
    elif command -v xdg-open    >/dev/null 2>&1; then xdg-open "$url"
    elif command -v open        >/dev/null 2>&1; then open "$url"
    else false; fi
  } >/dev/null 2>&1 || warn "couldn't open a browser, so visit it manually: $url"
}

# pause "msg" waits for the human to confirm they've done the manual part.
pause() {
  printf '  %s%s%s ' "$DIM" "${1:-Press Enter to continue}" "$RESET"
  read -r _ || true
}

# confirm "question" is a y/N gate; returns success on yes.
confirm() {
  local reply=""
  printf '  %s? %s [y/N] ' "$YELLOW" "$1"
  read -r reply || true
  [[ "$reply" =~ ^[Yy] ]]
}

# _existing KEY: current value of KEY in ENV_FILE, if any, with write_env's single
# quotes or a plain dotenv double-quoted value undone.
_existing() {
  [[ -f "$ENV_FILE" ]] || return 1
  local line value sq="'\\''"; line=$(grep -E "^${1}=" "$ENV_FILE" | tail -n1) || return 1
  value="${line#*=}"
  if [[ "$value" == \'*\' ]]; then value="${value:1:${#value}-2}"; value="${value//"$sq"/\'}"
  elif [[ "$value" == \"*\" ]]; then
    value="${value:1:${#value}-2}"
    [[ "$value" == *[\\\$\"]* ]] && return 1   # escapes, $ or ": can't decode safely; ask again
  fi
  printf '%s' "$value"
}

# ask KEY "Prompt" reads a value into $KEY. Offers the existing .env value as
# a default on re-runs (Enter keeps it). Visible input (non-secret), edited
# with Readline. Fails at EOF with no input.
ask() {
  local key="$1" prompt="$2" current input s=$'\001' e=$'\002' p rc=0
  current=$(_existing "$key" || true)
  # Readline needs the colour codes wrapped in \001..\002 to place the cursor.
  p="  $s$BOLD$e$prompt$s$RESET$e "
  [[ -n "$current" ]] && p+="$s$DIM$e[Enter keeps current]$s$RESET$e "
  read -e -r -p "$p" input || rc=1
  if (( rc )) && [[ -z "$input" ]]; then return 1; fi
  [[ -z "$input" && -n "$current" ]] && input="$current"
  printf -v "$key" '%s' "$input"
}

# ask_secret KEY "Prompt" is like ask, but input is hidden.
ask_secret() {
  local key="$1" prompt="$2" current input rc=0
  current=$(_existing "$key" || true)
  if [[ -n "$current" ]]; then
    printf '  %s%s%s %s[Enter keeps current]%s ' "$BOLD" "$prompt" "$RESET" "$DIM" "$RESET"
  else
    printf '  %s%s%s ' "$BOLD" "$prompt" "$RESET"
  fi
  read -rs input || rc=1
  printf '\n'
  if (( rc )) && [[ -z "$input" ]]; then return 1; fi
  [[ -z "$input" && -n "$current" ]] && input="$current"
  printf -v "$key" '%s' "$input"
}

# write_env KEY VALUE upserts KEY='VALUE' into ENV_FILE (replaces any existing
# line) and sets $KEY. Idempotent. Creates ENV_FILE at mode 0600; writes through
# a symlink and keeps an existing file's mode.
write_env() {
  local key="$1" value="$2" tmp sq="'\\''"
  [[ -e "$ENV_FILE" ]] || (umask 077 && : > "$ENV_FILE")
  tmp=$(mktemp)
  grep -vE "^${key}=" "$ENV_FILE" > "$tmp" || true
  printf "%s='%s'\n" "$key" "${value//\'/$sq}" >> "$tmp"
  cat "$tmp" > "$ENV_FILE"
  rm -f "$tmp"
  printf -v "$key" '%s' "$value"
  WRITTEN_ENV+=("$key")
  printf '  %s✓ wrote%s %s → %s\n' "$GREEN" "$RESET" "$key" "$ENV_FILE"
}

# set_secret NAME VALUE sets a GitHub Actions repo secret via gh. Falls back
# to a warning (and records it) if gh is unavailable or unauthenticated.
set_secret() {
  local name="$1" value="$2"
  if command -v gh >/dev/null 2>&1 && gh auth status >/dev/null 2>&1; then
    if printf '%s' "$value" | gh secret set "$name" >/dev/null 2>&1; then
      WRITTEN_SECRET+=("$name")
      printf '  %s✓ set%s GitHub secret %s\n' "$GREEN" "$RESET" "$name"
      return
    fi
  fi
  SKIPPED+=("GitHub secret $name (set it manually: gh secret set $name)")
  warn "skipped GitHub secret $name: gh not ready; set it later"
}

# set_var NAME VALUE sets a GitHub Actions repo variable (non-secret).
set_var() {
  local name="$1" value="$2"
  if command -v gh >/dev/null 2>&1 && gh auth status >/dev/null 2>&1; then
    if gh variable set "$name" --body "$value" >/dev/null 2>&1; then
      printf '  %s✓ set%s GitHub variable %s\n' "$GREEN" "$RESET" "$name"
      return
    fi
  fi
  SKIPPED+=("GitHub variable $name")
  warn "skipped GitHub variable $name, gh not ready; set it later"
}

# finish clears, then shows a closing summary of everything configured.
finish() {
  _clear
  printf '\n%s%s  ✓ Setup complete%s\n' "$BOLD" "$GREEN" "$RESET"
  (( ${#WRITTEN_ENV[@]} ))    && note "wrote ${#WRITTEN_ENV[@]} value(s) to $ENV_FILE: ${WRITTEN_ENV[*]}"
  (( ${#WRITTEN_SECRET[@]} )) && note "set ${#WRITTEN_SECRET[@]} GitHub secret(s): ${WRITTEN_SECRET[*]}"
  if (( ${#SKIPPED[@]} )); then
    printf '\n'; warn "still to do by hand:"
    for s in "${SKIPPED[@]}"; do note "  - $s"; done
  fi
  printf '\n'
}

# ──────────────────────────────────────────────────────────────────────────
# STAGES: author this section. One stage() per step the human takes.
# Replace the example below. Set TOTAL_STAGES to match the stages you write.
# Keep every stage inside run_wizard and the last line as is: bash then parses
# the whole file before the first prompt, so an edit mid-run can't break it.
# ──────────────────────────────────────────────────────────────────────────

run_wizard() {

TOTAL_STAGES=11

# Deploy settings live in .deploy.env (git-ignored). Secrets are sent to the server
# and never written here.
ENV_FILE="${ENV_FILE:-.deploy.env}"
[[ -f deploy/provision.sh ]] || { warn "Rode a partir da raiz do projeto: bash scripts/deploy-wizard.sh"; exit 1; }

# ssh to the server as root (asks for the key passphrase if it has one).
remote() { ssh -o ConnectTimeout=15 "root@$DEPLOY_HOST" "$@"; }

# Bash 5.2 treats & in a  replacement as the match: values must stay literal.
shopt -u patsub_replacement 2>/dev/null || true

banner "BuggCoin: publicar a demonstração numa VPS"

# ── 1 ─────────────────────────────────────────────────────────────────────
stage "Chave SSH no seu computador"
say "A VPS vai aceitar entrar só com esta chave, sem senha."
if [[ -f "$HOME/.ssh/id_ed25519.pub" ]]; then
  note "Você já tem uma chave em ~/.ssh/id_ed25519.pub; vou usar essa."
else
  say "Vou criar uma. Se pedir uma senha para a chave, crie uma e guarde no seu gerenciador."
  ssh-keygen -t ed25519 -C "buggcoin-deploy" -f "$HOME/.ssh/id_ed25519"
fi
printf '\n'
cat "$HOME/.ssh/id_ed25519.pub"
printf '\n'
if command -v clip.exe >/dev/null 2>&1; then
  clip.exe < "$HOME/.ssh/id_ed25519.pub"
  note "Já copiei a chave pública acima para a sua área de transferência."
fi
say "Esta é a chave PÚBLICA: pode colar em painéis. A privada nunca sai do seu computador."
pause "Enter para continuar"

# ── 2 ─────────────────────────────────────────────────────────────────────
stage "Contratar a VPS na Hostinger"
open_url "https://www.hostinger.com.br/"
step "Entre (ou crie a conta) e contrate um plano VPS: o KVM 2 é o decidido no projeto."
step "Sistema operacional: Ubuntu 24.04 'puro', sem painel de controle."
step "Localização: escolha o Brasil (São Paulo) se aparecer como opção."
step "Quando pedir acesso, adicione a chave SSH (cole a da etapa anterior)."
step "Se pedir uma senha de root, crie uma forte e guarde no seu gerenciador de senhas."
note "As telas da Hostinger mudam com frequência: se algo estiver em outro lugar,"
note "procure por 'VPS', 'Sistema operacional' e 'Chaves SSH' no hPanel."
pause "Enter quando a VPS estiver ativa (a Hostinger mostra o IP dela)"
open_url "https://hpanel.hostinger.com/"
step "No hPanel, abra a VPS e copie o endereço IP (algo como 203.0.113.10)."
until ask DEPLOY_HOST "IP da VPS:" && [[ "$DEPLOY_HOST" =~ ^[0-9]{1,3}(\.[0-9]{1,3}){3}$ ]]; do
  warn "Isso não parece um IPv4. Tente de novo."
done
write_env DEPLOY_HOST "$DEPLOY_HOST"

# ── 3 ─────────────────────────────────────────────────────────────────────
stage "Domínio"
say "HTTPS e o app instalável no celular exigem um domínio."
say "Opções: um .com.br no Registro.br (cerca de R\$ 40 por ano) ou na própria Hostinger."
say "Se já tem um domínio, pode usar um subdomínio, como app.seudominio.com.br."
open_url "https://registro.br/"
pause "Enter quando tiver o domínio"
until ask DEPLOY_DOMAIN "Domínio (sem https://), ex.: buggcoin.com.br:" && [[ "$DEPLOY_DOMAIN" =~ ^[a-z0-9.-]+\.[a-z]{2,}$ ]]; do
  warn "Use só letras minúsculas, números, pontos e hífens, sem https://."
done
write_env DEPLOY_DOMAIN "$DEPLOY_DOMAIN"

# ── 4 ─────────────────────────────────────────────────────────────────────
stage "DNS: apontar o domínio para a VPS"
say "Onde o domínio foi registrado, edite a zona de DNS e crie:"
step "Tipo A · Nome: @ (ou o subdomínio, ex.: app) · Valor: $DEPLOY_HOST · TTL: 300"
step "Se existir outro registro A ou AAAA para o mesmo nome, apague-o."
note "No Registro.br: domínio → DNS → Editar zona. Na Hostinger: Domínios → DNS / Nameservers."
pause "Enter depois de salvar o registro"
until nslookup "$DEPLOY_DOMAIN" 2>/dev/null | grep -q "$DEPLOY_HOST"; do
  warn "$DEPLOY_DOMAIN ainda não aponta para $DEPLOY_HOST (a propagação leva de minutos a algumas horas)."
  if confirm "Seguir mesmo assim? (o HTTPS da etapa 9 só funciona depois que propagar)"; then break; fi
  pause "Enter para testar de novo"
done

# ── 5 ─────────────────────────────────────────────────────────────────────
stage "Testar o acesso SSH"
say "Vou entrar na VPS como root com a sua chave."
until ssh -o StrictHostKeyChecking=accept-new -o ConnectTimeout=15 "root@$DEPLOY_HOST" true; do
  warn "Não consegui entrar. Confira no hPanel se a chave SSH foi adicionada a esta VPS."
  open_url "https://hpanel.hostinger.com/"
  pause "Enter para tentar de novo"
done
say "Acesso ok."
pause "Enter para continuar"

# ── 6 ─────────────────────────────────────────────────────────────────────
stage "Preparar o servidor"
say "Instala Nginx, PHP 8.4, Node 22, Docker, Certbot e firewall; cria o usuário 'buggcoin',"
say "baixa o código do GitHub e configura fila, agendador e backup diário."
note "Leva de 5 a 10 minutos. Rodar de novo é seguro."
if confirm "Preparar a VPS $DEPLOY_HOST agora?"; then
  # Strip CR so a Windows checkout still runs under bash on the server.
  tr -d '\r' < deploy/provision.sh | remote "DOMAIN='$DEPLOY_DOMAIN' bash -s"
else
  SKIPPED+=("Preparar o servidor (etapa 6)")
fi
pause "Enter para continuar"

# ── 7 ─────────────────────────────────────────────────────────────────────
stage "Configurar o app no servidor"
say "Estes dados criam a sua conta de acesso à demonstração."
ask OWNER_NAME "Seu nome:"
until ask OWNER_EMAIL "E-mail de login:" && [[ "$OWNER_EMAIL" == *@*.* ]]; do warn "E-mail inválido."; done
write_env OWNER_NAME "$OWNER_NAME"
write_env OWNER_EMAIL "$OWNER_EMAIL"
while :; do
  ask_secret OWNER_PASSWORD "Senha de login (12+ caracteres, sem aspas simples):"
  if (( ${#OWNER_PASSWORD} < 12 )) || [[ "$OWNER_PASSWORD" == *"'"* || "$OWNER_NAME" == *"'"* ]]; then
    warn "Use pelo menos 12 caracteres e nenhuma aspa simples (nem no nome)."
    continue
  fi
  ask_secret OWNER_PASSWORD_AGAIN "Repita a senha:"
  [[ "$OWNER_PASSWORD" == "$OWNER_PASSWORD_AGAIN" ]] && break
  warn "As senhas não conferem."
done
note "A senha vai direto para o .env do servidor; não fica salva neste computador."

if remote "test -f /var/www/buggcoin/.env" && ! confirm "Já existe um .env no servidor. Substituir? (troca a senha do banco: só faça antes do primeiro deploy)"; then
  note "Mantive o .env do servidor."
else
  DB_PASSWORD=$(LC_ALL=C tr -dc 'A-Za-z0-9' < /dev/urandom | head -c 32 || true)
  content=$(tr -d '\r' < deploy/env.demo.example)
  content=${content//__DOMAIN__/$DEPLOY_DOMAIN}
  content=${content//__DB_PASSWORD__/$DB_PASSWORD}
  content=${content//__OWNER_NAME__/$OWNER_NAME}
  content=${content//__OWNER_EMAIL__/$OWNER_EMAIL}
  content=${content//__OWNER_PASSWORD__/$OWNER_PASSWORD}
  printf '%s\n' "$content" | remote "install -m 600 -o buggcoin -g buggcoin /dev/stdin /var/www/buggcoin/.env"
  say "Arquivo .env criado no servidor (só o usuário buggcoin lê)."
fi
unset OWNER_PASSWORD OWNER_PASSWORD_AGAIN DB_PASSWORD content
pause "Enter para continuar"

# ── 8 ─────────────────────────────────────────────────────────────────────
stage "Primeiro deploy"
say "Sobe o banco, instala dependências, gera o front, roda as migrations,"
say "cria a sua conta e os bancos fictícios da demonstração."
note "Leva alguns minutos."
if confirm "Fazer o primeiro deploy agora?"; then
  remote "sudo -u buggcoin -H bash -c '/var/www/buggcoin/deploy/deploy.sh --first' && systemctl restart buggcoin-worker"
else
  SKIPPED+=("Primeiro deploy (etapa 8)")
fi
pause "Enter para continuar"

# ── 9 ─────────────────────────────────────────────────────────────────────
stage "HTTPS (Let's Encrypt)"
say "O certificado é gratuito e renova sozinho. O domínio já precisa apontar para a VPS."
until ask LETSENCRYPT_EMAIL "E-mail para avisos do certificado:" && [[ "$LETSENCRYPT_EMAIL" == *@*.* ]]; do warn "E-mail inválido."; done
write_env LETSENCRYPT_EMAIL "$LETSENCRYPT_EMAIL"
open_url "https://letsencrypt.org/repository/"
if confirm "Você leu e aceita os termos do Let's Encrypt (abertos no navegador)?"; then
  remote "certbot --nginx -d '$DEPLOY_DOMAIN' --non-interactive --agree-tos -m '$LETSENCRYPT_EMAIL' --redirect" \
    || SKIPPED+=("HTTPS: rode de novo depois que o DNS propagar (etapa 9)")
else
  SKIPPED+=("HTTPS (etapa 9): sem aceitar os termos não há certificado")
fi
pause "Enter para continuar"

# ── 10 ────────────────────────────────────────────────────────────────────
stage "Backup diário criptografado"
say "Todo dia às 03:30 o banco é copiado e criptografado com uma frase-senha."
warn "Sem a frase-senha, nenhum backup pode ser restaurado: guarde-a no seu gerenciador."
while :; do
  ask_secret BACKUP_PASSPHRASE "Frase-senha dos backups (16+ caracteres):"
  (( ${#BACKUP_PASSPHRASE} >= 16 )) || { warn "Use pelo menos 16 caracteres."; continue; }
  ask_secret BACKUP_PASSPHRASE_AGAIN "Repita a frase-senha:"
  [[ "$BACKUP_PASSPHRASE" == "$BACKUP_PASSPHRASE_AGAIN" ]] && break
  warn "As frases não conferem."
done
printf '%s' "$BACKUP_PASSPHRASE" | remote "install -m 600 -o buggcoin -g buggcoin /dev/stdin /home/buggcoin/.backup-passphrase"
unset BACKUP_PASSPHRASE BACKUP_PASSPHRASE_AGAIN
remote "sudo -u buggcoin -H /var/www/buggcoin/deploy/backup.sh" || warn "O primeiro backup falhou: veja /home/buggcoin/backup.log no servidor."
say "Para guardar uma cópia fora do servidor (decisão do projeto), configure um remoto do"
say "rclone chamado exatamente 'backup' (Google Drive, Dropbox, S3…)."
if confirm "Configurar a cópia externa agora? (abre o assistente do rclone no servidor)"; then
  note "Em 'name' digite: backup. Para Google Drive num servidor sem navegador, responda"
  note "'n' em 'Use auto config' e siga as instruções que o rclone mostrar."
  ssh -t "root@$DEPLOY_HOST" "sudo -u buggcoin -H rclone config"
else
  SKIPPED+=("Cópia externa dos backups: ssh -t root@$DEPLOY_HOST 'sudo -u buggcoin -H rclone config' (remoto 'backup')")
fi
pause "Enter para continuar"

# ── 11 ────────────────────────────────────────────────────────────────────
stage "Conferir e instalar no celular"
if curl -fsS -o /dev/null "https://$DEPLOY_DOMAIN/up"; then
  say "O app respondeu em https://$DEPLOY_DOMAIN."
else
  warn "https://$DEPLOY_DOMAIN/up não respondeu. Se o HTTPS ficou pendente, teste http://$DEPLOY_DOMAIN."
fi
open_url "https://$DEPLOY_DOMAIN"
step "Entre com o e-mail e a senha da etapa 7. O topo mostra 'Dados de demonstração'."
step "Android (Chrome): menu ⋮ → Instalar app."
step "iPhone (Safari): Compartilhar → Adicionar à Tela de Início."
say "Próximos deploys, depois de enviar para a main:"
note "ssh root@$DEPLOY_HOST \"sudo -u buggcoin -H /var/www/buggcoin/deploy/deploy.sh\""
pause "Enter para concluir"

finish
}

run_wizard "$@"; exit
