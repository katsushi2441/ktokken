#!/usr/bin/env python3
"""画面を通しで確かめる（playwright・/usr/bin/python3）。
デモの置き場（tests/serve_local.sh <ポート> demo）:
  説明のページ → ホーム（見本）→ 作業員の CSV → 作業員を足す → 業務を足す → 健診の結果 → 期限の一覧
  → 作業場所を足す → 測定（第3管理区分）→ 第3管理区分の措置 → 個人ばく露測定 → 物質（kkagaku の CSV）
  → 結果の報告 → CSV の書き出し → 印刷（個人票・測定の記録・期限の一覧。PNG と PDF）→ 決まりと出どころ → スマホ幅
普通の置き場（tests/serve_local.sh <ポート>・合言葉 localtest・AI の窓口の合言葉 testtoken123）も --plain で:
  ログイン前は入れない → noindex → ログイン → AI の窓口（?api=mcp）を合言葉あり・なしで・氏名を返さない
  /usr/bin/python3 tests/e2e.py http://127.0.0.1:18406/ktokken.php --plain http://127.0.0.1:18407/ktokken.php
撮影は outputs/shots/、印刷は outputs/print/（PNG と PDF）。
"""
import json
import pathlib
import re
import sys
import urllib.request

from playwright.sync_api import sync_playwright

ROOT = pathlib.Path(__file__).resolve().parent.parent
argv = sys.argv[1:]
PLAIN = None
if "--plain" in argv:
    i = argv.index("--plain"); PLAIN = argv[i + 1]; del argv[i:i + 2]
URL = argv[0] if argv else "http://127.0.0.1:18406/ktokken.php"
LP = URL.rsplit("/", 1)[0] + "/"
SHOTS = ROOT / "outputs" / "shots"; SHOTS.mkdir(parents=True, exist_ok=True)
PRINT = ROOT / "outputs" / "print"; PRINT.mkdir(parents=True, exist_ok=True)
errors, n = [], [0]


def check(what, got, want):
    n[0] += 1
    ok = got == want
    print(f"  {'OK' if ok else 'NG'}  {what}: {got!r}" + ("" if ok else f"（答え {want!r}）"))
    if not ok:
        errors.append(what)


def no_overflow(page):
    """ページが横にはみ出さない（横に送れる表の箱 .scroll-x の中は除く。body の overflow-x:hidden で隠れた分も数える）。"""
    return page.evaluate("""() => { const w = window.innerWidth;
        if (document.scrollingElement.scrollWidth > w + 1 || document.body.scrollWidth > w + 1) return false;
        return ![...document.querySelectorAll('body *')].some(e => !e.closest('.scroll-x') && e.getBoundingClientRect().right > w + 2); }""")


def mcp(url, token, cmd, args=None):
    req = urllib.request.Request(url + "?api=mcp", data=json.dumps({"cmd": cmd, "args": args or {}}).encode(), method="POST",
                                 headers={"Content-Type": "application/json", **({"X-KTOKKEN-Token": token} if token else {})})
    try:
        with urllib.request.urlopen(req, timeout=30) as r:
            return r.status, json.loads(r.read())
    except urllib.error.HTTPError as e:
        return e.code, json.loads(e.read() or b"{}")


with sync_playwright() as p:
    b = p.chromium.launch()
    ctx = b.new_context(viewport={"width": 1280, "height": 900}, locale="ja-JP", accept_downloads=True, user_agent="Mozilla/5.0 (X11; Linux x86_64) Chrome/130 e2e-browser")
    page = ctx.new_page()
    page.on("pageerror", lambda e: errors.append(f"JS: {e}"))
    page.on("dialog", lambda d: d.accept())

    def dl(url):
        with page.expect_download() as d:
            page.evaluate("u => { const a = document.createElement('a'); a.href = u; document.body.appendChild(a); a.click(); a.remove(); }", url)
        return pathlib.Path(d.value.path()).read_text(encoding="utf-8-sig")

    def body():
        return page.inner_text("body")

    def save():
        page.click("button:has-text('保存')")
        page.wait_for_load_state()

    print("■ 説明のページ")
    r = page.goto(LP)
    check("説明のページ 200", r.status, 200)
    check("題名に特殊健康診断", "特殊健康診断" in page.title(), True)
    check("noindex が無い", page.locator('meta[name="robots"]').get_attribute("content"), "index,follow,max-image-preview:large")
    check("OGP 画像", page.locator('meta[property="og:image"]').get_attribute("content").endswith("ktokken-ogp.png"), True)
    check("横にはみ出さない", no_overflow(page), True)
    page.screenshot(path=str(SHOTS / "e2e_01_lp.png"), full_page=True)

    print("■ ホーム（見本）")
    r = page.goto(URL)
    t = body()
    check("デモの注意", "これはデモです" in t, True)
    check("デモの画面は noindex を出さない", r.headers.get("x-robots-tag"), None)
    check("第3管理区分の場所が出る", "第2塗装ブース" in t, True)
    page.screenshot(path=str(SHOTS / "e2e_02_home.png"), full_page=True)

    print("■ 作業員と健診（見本）")
    page.click("nav.tabs >> text=作業員と健診")
    t = body()
    check("見本の作業員（海野）", "海野 一郎" in t, True)
    check("見本の作業員（真砂）", "真砂 翔" in t, True)
    page.screenshot(path=str(SHOTS / "e2e_03_workers.png"), full_page=True)
    page.click("text=海野 一郎")
    t = body()
    check("緩和の条件を満たす目安（海野）", "条件を満たす目安" in t, True)
    check("1年以内ごとで運用", "1年以内ごとで運用" in t, True)
    page.screenshot(path=str(SHOTS / "e2e_04_worker_relax.png"), full_page=True)

    print("■ 作業員の CSV を取り込む")
    page.goto(URL + "?p=import")
    page.fill("textarea[name=csv_text]", "社員番号,氏名,フリガナ,性別,生年月日,所属,雇入年月日\nE901,試験 次郎,シケン ジロウ,男,1988/8/8,塗装課,令和8年4月1日\nE902,試験 三郎,,男,昭和50年1月2日,めっき課,\n")
    page.click("button:has-text('取り込む')")
    check("CSV を取り込んだ", "作業員を 2 人足し" in body(), True)
    page.fill("textarea[name=csv_text]", "社員番号,氏名,所属\nE902,試験 三郎,前処理課\n")
    page.click("button:has-text('取り込む')")
    check("社員番号が同じ人は上書き", "1 人を直しました" in body(), True)

    print("■ 作業員を足す → 業務 → 健診")
    page.goto(URL + "?p=workers")
    page.click("text=＋ 作業員を足す")
    page.fill("#f_name", "試験 花子"); page.fill("#f_kana", "シケン ハナコ"); page.fill("#f_emp_no", "E900")
    page.select_option("#f_sex", "女"); page.fill("#f_birth", "平成2年5月3日"); page.fill("#f_dept", "塗装課"); page.fill("#f_hired_on", "2020-04-01")
    save()
    check("作業員の画面に移った", "試験 花子" in body(), True)
    check("生年月日を揃えた（和暦→西暦）", "1990-05-03" in body(), True)
    worker_url = page.url
    page.click("text=＋ 業務を足す")
    page.select_option("#f_gyomu", "yuki"); page.fill("#f_substance", "トルエン"); page.select_option("#f_place_id", label="第1塗装ブース（有機溶剤）"); page.fill("#f_start_on", "2025-04-01")
    page.screenshot(path=str(SHOTS / "e2e_05_assign_form.png"), full_page=True)
    save()
    check("業務が入った", "有機溶剤業務" in body(), True)
    check("健診の記録が無いと出る", "健診の記録がありません" in body(), True)
    page.click("text=＋ 健診の結果を入れる")
    page.select_option("#f_kind", "teiki"); page.fill("#f_done_on", "2026-06-20"); page.fill("#f_clinic", "くらげ健診クリニック（架空）")
    page.select_option("#f_finding", "ari"); page.fill("#f_finding_detail", "肝機能の値が高め（試験）")
    page.screenshot(path=str(SHOTS / "e2e_06_exam_form.png"), full_page=True)
    save()
    t = body()
    check("健診が入った", "くらげ健診クリニック（架空）" in t, True)
    check("次の健診の目安＝6月後の 2026-12-20", "2026-12-20" in t, True)
    page.screenshot(path=str(SHOTS / "e2e_07_worker.png"), full_page=True)
    m = re.search(r"f=kojin&(?:amp;)?id=(\d+)", page.content())
    kojin_id = m.group(1) if m else ""
    check("個人票のリンク", bool(kojin_id), True)

    print("■ 期限の一覧")
    page.click("nav.tabs >> text=期限の一覧")
    t = body()
    check("期限が過ぎた見本（岬）", "岬 花子" in t, True)
    check("健診の記録が無い見本（真砂）", "真砂 翔" in t, True)
    check("医師の意見がまだ（足した試験 花子）", "試験 花子" in t, True)
    check("第3管理区分の措置の欄", "第3管理区分" in t, True)
    page.screenshot(path=str(SHOTS / "e2e_08_due.png"), full_page=True)

    print("■ 作業場所 → 測定（第3管理区分）→ 措置")
    page.click("nav.tabs >> text=作業場所と測定")
    check("見本の作業場所が5つ", all(x in body() for x in ("第1塗装ブース", "第2塗装ブース", "クロムめっき槽", "前処理（酸洗い）室", "バフ研磨室")), True)
    page.screenshot(path=str(SHOTS / "e2e_09_places.png"), full_page=True)
    page.click("text=＋ 作業場所を足す")
    page.fill("#f_name", "試験 乾燥炉前（e2e）"); page.select_option("#f_kind", "yuki"); page.fill("#f_substances", "キシレン")
    save()
    check("作業場所が入った", "試験 乾燥炉前（e2e）" in body(), True)
    page.click("text=＋ 測定を記録する")
    page.fill("#f_measured_on", "2026-11-10"); page.fill("#f_substance", "キシレン"); page.fill("#f_org", "くらげ環境測定（架空）")
    page.select_option("#f_method", "AB"); page.fill("#f_result_1", "第1評価値 60 ppm"); page.fill("#f_result_2", "70 ppm"); page.select_option("#f_kanri", "3")
    save()
    t = body()
    check("測定が入った", "くらげ環境測定（架空）" in t, True)
    check("第3管理区分の措置の欄が出る", "第3管理区分の措置" in t, True)
    check("次の測定の目安＝2027-05-10", "2027-05-10" in t, True)
    place_url = page.url
    page.click("text=措置を記録する")
    page.fill("#f_kaizen_on", "2026-11-12"); page.fill("#f_kaizen", "局所排気装置のフードを点検し、吸引を強めた（試験）"); page.fill("#f_shuchi_on", "2026-11-13")
    page.fill("#f_expert_on", "2026-11-20"); page.fill("#f_expert_name", "試験 専門家（架空）")
    save()
    t = body()
    check("措置が入った（改善の日）", "2026-11-12" in t, True)
    page.screenshot(path=str(SHOTS / "e2e_10_place_k3.png"), full_page=True)

    print("■ 個人ばく露測定")
    page.click("nav.tabs >> text=個人ばく露測定")
    page.click("text=＋ 記録する")
    page.select_option("#f_worker_id", label="試験 花子（塗装課）"); page.fill("#f_measured_on", "2026-11-15"); page.fill("#f_substance", "トルエン")
    page.fill("#f_value", "8時間TWA 6.2 ppm（試験）"); page.fill("#f_standard", "20 ppm（試験の記録）")
    save()
    t = body()
    check("個人ばく露測定が入った", "8時間TWA 6.2 ppm（試験）" in t, True)
    check("判定はしないと書いてある", "判定" in t, True)
    page.screenshot(path=str(SHOTS / "e2e_11_exposures.png"), full_page=True)

    print("■ 物質（kkagaku の CSV）")
    page.click("nav.tabs >> text=物質")
    page.fill("textarea[name=csv_text]", "製品名,メーカー,用途,事業場,保管場所,使用部署,年間使用量,単位,SDS作成日,SDS改訂日,SDSを受け取った日,SDSのPDF,成分,CAS,含有率,照合,照合の結果\n"
              "試験シンナーA,架空化学,塗装,本社工場,危険物倉庫,塗装課,200,L,2024-01-01,,,,トルエン,108-88-3,40%,1,一覧に載っている\n"
              "試験シンナーA,架空化学,塗装,本社工場,危険物倉庫,塗装課,200,L,2024-01-01,,,,酢酸エチル（試験）,,30%,1,一覧に載っている\n"
              "試験塗料B,架空塗料,塗装,本社工場,塗料庫,塗装課,50,kg,2025-02-01,,,,トルエン,108-88-3,10%,1,一覧に載っている\n")
    page.click("button:has-text('取り込む')")
    t = body()
    check("物質を取り込んだ（2件・同じ成分はまとめる）", "物質を 2 件取り込みました" in t, True)
    check("製品名を残した", "試験塗料B" in t, True)
    page.screenshot(path=str(SHOTS / "e2e_12_substances.png"), full_page=True)

    print("■ 結果の報告")
    page.click("nav.tabs >> text=結果の報告")
    t = body()
    check("報告がまだのまとまり", "報告した日を入れる" in t, True)
    check("じん肺の報告の目安（2月末日）", "2月" in t or "2 月" in t, True)
    page.screenshot(path=str(SHOTS / "e2e_13_reports.png"), full_page=True)
    before = page.locator("button:has-text('報告した日を入れる')").count()
    page.locator("input[name=reported_on]").last.fill("2026-12-10")
    page.locator("button:has-text('報告した日を入れる')").last.click(); page.wait_for_load_state()
    check("報告した日を入れると一覧から1つ減る", page.locator("button:has-text('報告した日を入れる')").count(), before - 1)

    print("■ CSV の書き出し")
    csv = dl(URL + "?p=csv&t=workers")
    check("作業員の CSV の見出し", csv.splitlines()[0].startswith("社員番号,氏名,フリガナ,性別,生年月日,所属"), True)
    check("作業員の CSV に試験 花子", "試験 花子" in csv, True)
    csv = dl(URL + "?p=csv&t=exams")
    check("健診の CSV に保存の期限の目安", "保存の期限の目安" in csv.splitlines()[0], True)
    csv = dl(URL + "?p=csv&t=meas")
    check("測定の CSV に試験の場所", "試験 乾燥炉前（e2e）" in csv, True)
    csv = dl(URL + "?p=csv&t=due")
    check("期限の CSV に行がある", len(csv.splitlines()) > 3, True)
    csv = dl(URL + "?p=csv&t=exposures")
    check("個人ばく露の CSV", "8時間TWA 6.2 ppm（試験）" in csv, True)

    print("■ 印刷")
    for name, u, landscape in (("kojin", URL + f"?p=print&f=kojin&id={kojin_id}", False), ("sokutei", URL + "?p=print&f=sokutei", True)):
        r = page.goto(u)
        check(f"印刷 {name} 200", r.status, 200)
        page.screenshot(path=str(PRINT / f"{name}.png"), full_page=True)
        page.pdf(path=str(PRINT / f"{name}.pdf"), format="A4", landscape=landscape, print_background=True, prefer_css_page_size=True)
    page.goto(URL + f"?p=print&f=kojin&id={kojin_id}")
    t = body()
    check("個人票に法令の様式ではない注意", "様式" in t, True)
    check("個人票に確認欄", "産業医" in t and "衛生管理者" in t, True)
    page.goto(URL + "?p=due")
    page.emulate_media(media="print")
    page.pdf(path=str(PRINT / "due.pdf"), format="A4", print_background=True)
    page.screenshot(path=str(PRINT / "due.png"), full_page=True)
    page.emulate_media(media="screen")

    print("■ 決まりと出どころ")
    page.goto(URL + "?p=rules")
    t = body()
    check("e-Gov の版を出す", "347M50002000036_20261001_508M60000100116" in t, True)
    check("告示は未確認と出す", "未確認" in t, True)
    page.screenshot(path=str(SHOTS / "e2e_14_rules.png"), full_page=True)

    print("■ デモで AI の窓口は開かない")
    st, js = mcp(URL, "testtoken123", "summary")
    check("デモの窓口は 404", st, 404)

    print("■ スマホ幅（390px）")
    m = b.new_context(viewport={"width": 390, "height": 844}, locale="ja-JP", device_scale_factor=2, is_mobile=True, user_agent="Mozilla/5.0 (iPhone) e2e-mobile")
    mp = m.new_page()
    for name, u in (("lp", LP), ("home", URL), ("workers", URL + "?p=workers"), ("due", URL + "?p=due"), ("places", URL + "?p=places"), ("reports", URL + "?p=reports"), ("rules", URL + "?p=rules")):
        mp.goto(u)
        check(f"スマホで横にはみ出さない（{name}）", no_overflow(mp), True)
        mp.screenshot(path=str(SHOTS / f"e2e_m_{name}.png"), full_page=True)
    mp.goto(URL + "?p=workers"); mp.click("text=湊 さくら")
    check("スマホで横にはみ出さない（worker）", no_overflow(mp), True)
    mp.screenshot(path=str(SHOTS / "e2e_m_worker.png"), full_page=True)
    m.close()

    if PLAIN:
        print("■ 普通の置き場（合言葉）")
        pc = b.new_context(viewport={"width": 1280, "height": 900}, locale="ja-JP")
        pp = pc.new_page()
        r = pp.goto(PLAIN)
        check("ログインの画面", "合言葉" in pp.inner_text("body"), True)
        check("noindex（見出し）", "noindex" in (r.headers.get("x-robots-tag") or ""), True)
        check("noindex（meta）", "noindex" in (pp.locator('meta[name="robots"]').get_attribute("content") or ""), True)
        pp.goto(PLAIN + "?p=workers")
        check("入る前は台帳を見せない", "作業員と健診" not in pp.title(), True)
        pp.fill("input[name=pass]", "違う合言葉"); pp.click("button:has-text('入る')")
        check("違う合言葉では入れない", "合言葉" in pp.inner_text("body") and "ログアウト" not in pp.inner_text("body"), True)
        pp.fill("input[name=pass]", "localtest"); pp.click("button:has-text('入る')")
        check("入れた", "ログアウト" in pp.inner_text("body"), True)
        pp.screenshot(path=str(SHOTS / "e2e_20_plain_home.png"), full_page=True)
        pp.goto(PLAIN + "?p=worker_edit")
        pp.fill("#f_name", "窓口 試験太郎"); pp.fill("#f_emp_no", "P001"); pp.fill("#f_dept", "試験課"); pp.click("button:has-text('保存')"); pp.wait_for_load_state()
        pp.click("text=＋ 業務を足す"); pp.select_option("#f_gyomu", "tokka"); pp.fill("#f_start_on", "2025-01-01"); pp.click("button:has-text('保存')"); pp.wait_for_load_state()
        pp.click("text=＋ 健診の結果を入れる"); pp.fill("#f_done_on", "2026-08-01"); pp.select_option("#f_finding", "ari"); pp.fill("#f_finding_detail", "窓口に出してはいけない所見")
        pp.click("button:has-text('保存')"); pp.wait_for_load_state()

        print("■ AI の窓口（MCP）")
        st, js = mcp(PLAIN, "", "summary")
        check("合言葉なしは 401", st, 401)
        st, js = mcp(PLAIN, "wrong", "summary")
        check("違う合言葉は 401", st, 401)
        st, js = mcp(PLAIN, "testtoken123", "summary")
        check("合言葉ありは 200", st, 200)
        check("概要に業務ごとの人数", any(x["gyomu"] == "特定化学物質業務" for x in js["result"]["workers_by_gyomu"]), True)
        st, js = mcp(PLAIN, "testtoken123", "workers")
        raw = json.dumps(js, ensure_ascii=False)
        check("作業員を返す", len(js["result"]["workers"]) >= 1, True)
        check("既定で氏名を返さない", "窓口 試験太郎" not in raw, True)
        check("既定で社員番号を返さない", "P001" not in raw, True)
        check("既定で所見の内容を返さない", "窓口に出してはいけない所見" not in raw, True)
        st, js = mcp(PLAIN, "testtoken123", "due")
        check("期限を返す", st == 200 and "exams" in js["result"], True)
        check("期限に氏名が無い", "窓口 試験太郎" not in json.dumps(js, ensure_ascii=False), True)
        st, js = mcp(PLAIN, "testtoken123", "rules")
        check("決まりを返す", st == 200 and len(js["result"]["gyomu"]) >= 10, True)
        st, js = mcp(PLAIN, "testtoken123", "nope")
        check("知らない命令は 400", st, 400)
        pc.close()

    b.close()

print(f"\n確かめた数: {n[0]}  違い: {len(errors)}")
for e in errors:
    print("  NG:", e)
sys.exit(1 if errors else 0)
