#!/usr/bin/env bash
set -e

DIR="$(cd "$(dirname "$(readlink -f "$0")")" && pwd)"
BOT_DIR="$DIR/bot"
SERVER_DIR="$DIR/server"
EXT_DIR="$DIR/extension"

need_node() {
  if ! command -v node >/dev/null 2>&1; then
    echo "Node.js belum terpasang. Install: sudo apt install nodejs npm"
    exit 1
  fi
}

install_deps() {
  if [ ! -d "$1/node_modules/$2" ]; then
    echo "Memasang dependensi (sekali saja)..."
    (cd "$1" && npm install --silent --no-audit --no-fund)
  fi
}

need_node

if [ "$1" = "--browser" ]; then
  shift
  [ "$1" = "--exit" ] && export WA_EXIT_ON_LOGIN=1
  install_deps "$SERVER_DIR" qrcode-terminal
  BROWSER=""
  for b in google-chrome google-chrome-stable chromium chromium-browser brave-browser microsoft-edge; do
    if command -v "$b" >/dev/null 2>&1; then BROWSER="$b"; break; fi
  done
  if [ -n "$BROWSER" ]; then
    "$BROWSER" --load-extension="$EXT_DIR" "https://web.whatsapp.com" >/dev/null 2>&1 &
  else
    xdg-open "https://web.whatsapp.com" >/dev/null 2>&1 || true
  fi
  pkill -f "server/server.js" 2>/dev/null && sleep 0.5 || true
  exec node "$SERVER_DIR/server.js"
fi

ARGS=()
for a in "$@"; do [ "$a" != "--exit" ] && ARGS+=("$a"); done

install_deps "$BOT_DIR" puppeteer-core

exec node "$BOT_DIR/bot.js" "${ARGS[@]}"
