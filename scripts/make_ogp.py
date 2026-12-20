#!/usr/bin/env python3
"""デモの OGP 画像（1200×630）を作る: /usr/bin/python3 scripts/make_ogp.py → outputs/ktokken-ogp.png
看板は検索の言葉（特殊健康診断）をいちばん大きく。マスコットは public/ktokken-mascot.png をそのまま（変形させない）。"""
import base64, pathlib
from playwright.sync_api import sync_playwright
ROOT = pathlib.Path(__file__).resolve().parent.parent
m = base64.b64encode((ROOT / "public" / "ktokken-mascot.png").read_bytes()).decode()
html = f"""<!doctype html><html lang="ja"><meta charset="utf-8"><style>
body{{margin:0;width:1200px;height:630px;background:#f4f9f8;font-family:"Noto Sans CJK JP","Noto Sans JP",sans-serif;color:#13211f}}
.w{{position:absolute;inset:0;padding:60px 70px;border-top:18px solid #0f766e}}
.k{{font-size:128px;font-weight:900;line-height:1.1;color:#0b5751;letter-spacing:.02em}}
.s{{font-size:44px;font-weight:800;margin-top:22px;line-height:1.45}}
.t{{font-size:30px;font-weight:700;margin-top:14px;color:#3d5450}}
.b{{position:absolute;left:70px;bottom:44px;font-size:34px;font-weight:900;display:flex;flex-direction:column;gap:6px}}
.b small{{font-size:24px;font-weight:700;color:#5c6b68}}
img{{position:absolute;right:70px;bottom:48px;height:280px;width:auto}}
</style><div class="w"><div class="k">特殊健康診断</div><div class="s">作業環境測定と第3管理区分の措置を<br>1つの台帳で期限管理</div>
<div class="t">個人票の印刷・労基署への報告の目安・CSV</div>
<div class="b">Kurage 特殊健診・作業環境測定台帳<small>株式会社エクスブリッジ</small></div><img src="data:image/png;base64,{m}" alt=""></div></html>"""
with sync_playwright() as p:
    b = p.chromium.launch(); pg = b.new_page(viewport={"width": 1200, "height": 630}); pg.set_content(html)
    (ROOT / "outputs").mkdir(exist_ok=True); pg.screenshot(path=str(ROOT / "outputs" / "ktokken-ogp.png")); b.close()
print(ROOT / "outputs" / "ktokken-ogp.png")
