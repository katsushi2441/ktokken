#!/usr/bin/env bash
# 配布用の zip を作る（設定の見本・説明書つき。合言葉・データ・デモの設定と見本は入れない）
set -euo pipefail
cd "$(dirname "$0")/.."
out=outputs/kurage-tokken.zip; tmp=$(mktemp -d); d="$tmp/kurage-tokken"
mkdir -p "$d/docs"
cp public/ktokken.php public/ktokken_seido.php public/ktokken_print.php public/ktokken_mcp.php public/ktokken_config.php.example public/ktokken-mascot.png public/.htaccess README.md LICENSE "$d/"
cp data/NOTICE.md "$d/NOTICE.md"
cp docs/01_setup.md docs/02_ai_mcp.md "$d/docs/"
for f in ktokken.php ktokken_seido.php ktokken_print.php ktokken_mcp.php; do php -l "$d/$f" >/dev/null; done
[ ! -e "$d/ktokken_config.php" ] && [ ! -e "$d/ktokken_data" ] && [ ! -e "$d/demo_seed" ] || { echo "設定かデータが混ざった。止める" >&2; exit 1; }
if find "$d" -name '*.sqlite*' | grep -q .; then echo "データベースが混ざった。止める" >&2; exit 1; fi
if grep -rqE 'sk-[A-Za-z0-9]{20}|KT_API_TOKEN'"'"', *'"'"'[0-9a-f]{16}' "$d"; then echo "鍵らしい文字がある。止める" >&2; exit 1; fi
rm -f "$out"; (cd "$tmp" && zip -qr - kurage-tokken) > "$out"; rm -rf "$tmp"
unzip -l "$out" | tail -3
