#!/usr/bin/env bash
# 手元で画面を試す: tests/serve_local.sh ポート [demo]
# ポートは決める前に ss -ltn で空きを確かめる（18300番台→18400番台の空きの最若番号）。常駐させない。試験が終わったら止める。
# outputs/local/ に public の写し（シンボリックリンク）と試験用の設定を置いて php -S で開く。データは outputs/local/ktokken_data（demo のときは outputs/local_demo/）
set -euo pipefail
cd "$(dirname "$0")/.."
port=${1:?ポート}; d=outputs/local${2:+_$2}; mkdir -p "$d"
for f in ktokken.php ktokken_seido.php ktokken_print.php ktokken-mascot.png; do ln -sf "$PWD/public/$f" "$d/$f"; done
ln -sfn "$PWD/demo/demo_seed" "$d/demo_seed"
ln -sf "$PWD/demo/index.php" "$d/index.php"
[ -f outputs/ktokken-ogp.png ] && ln -sf "$PWD/outputs/ktokken-ogp.png" "$d/ktokken-ogp.png"
if [ "${2:-}" = demo ]; then
  printf "<?php\ndefine('KT_DEMO', true);\ndefine('KT_ORG_NAME', 'くらげ塗装メッキ工業（デモ・架空）');\n" > "$d/ktokken_config.php"
else
  printf "<?php\ndefine('KT_API_TOKEN', 'testtoken123');\ndefine('KT_PASS', 'localtest');\ndefine('KT_ORG_NAME', '試験工業株式会社');\n" > "$d/ktokken_config.php"
fi
exec php -S 127.0.0.1:$port -t "$d"
