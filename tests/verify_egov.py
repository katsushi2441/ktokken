#!/usr/bin/env python3
"""一次情報との突き合わせ：ktokken_seido.php の間隔・保存年数・様式の名前・報告の方法を、e-Gov 法令API v2 の条文と版で確かめる。
  /usr/bin/python3 tests/verify_egov.py          （e-Gov から取り直して outputs/egov/ に置く）
  /usr/bin/python3 tests/verify_egov.py --cache  （手元に取ってあるものを使う）
版（law_revision_id）が ktokken_seido.php と違えば NG にする（新しい版が出たら条文を読み直して、seido と data/NOTICE.md を直す）。
"""
import json
import pathlib
import re
import subprocess
import sys

ROOT = pathlib.Path(__file__).resolve().parent.parent
sys.path.insert(0, str(ROOT / "scripts"))
from egov_fetch import LAWS, OLD, fetch  # noqa: E402
from egov_text import article, load, txt  # noqa: E402

EG = ROOT / "outputs" / "egov"
if "--cache" not in sys.argv:
    for i in LAWS:
        fetch(i)
    for i in OLD:
        fetch(i, old=True)

php = subprocess.run(["php", "-r", "require '" + str(ROOT / "public" / "ktokken_seido.php") + "'; echo json_encode(array('laws' => kt_laws(), 'g' => kt_gyomu(), 'm' => kt_measure_kinds(), 'k3s' => KT_K3_SAMPLING_MONTHS, 'k3f' => KT_K3_FIT_MONTHS, 'op' => KT_OPINION_MONTHS, 'r6' => KT_R6_DENSHI), JSON_UNESCAPED_UNICODE);"],
                     capture_output=True, text=True, check=True)
S = json.loads(php.stdout)
G, MK = S["g"], S["m"]
bad, n = [], [0]


def check(what, ok):
    n[0] += 1
    print(f"  {'OK' if ok else 'NG'}  {what}")
    if not ok:
        bad.append(what)


def flat(s):
    return re.sub(r"\s+", "", s)


ROOTS = {}


def law(key):
    lid = S["laws"][key]["id"]
    if key not in ROOTS:
        d, r = load(EG / f"{lid}.json")
        ROOTS[key] = (d["revision_info"]["law_revision_id"], r)
    return ROOTS[key][1]


def old(rid):
    return load(EG / "old" / f"{rid}.json")[1]


def art(key_or_root, num):
    r = law(key_or_root) if isinstance(key_or_root, str) else key_or_root
    a = article(r, num)
    return flat(txt(a)) if a is not None else ""


def para(key, num, p):
    a = article(law(key), num)
    if a is None:
        return ""
    for x in a.iter("Paragraph"):
        if x.get("Num") == str(p):
            return flat(txt(x))
    return ""


def has(key, num, *words, p=None):
    t = para(key, num, p) if p else art(key, num)
    return all(w in t for w in words)


print("■ 版（ktokken_seido.php の kt_laws と e-Gov の現行の版）")
for k, l in S["laws"].items():
    law(k)
    check(f"{l['name']}：{ROOTS[k][0]}", ROOTS[k][0] == l["ver"])

print("■ 有機溶剤中毒予防規則")
check("第29条第2項：雇入れ・配置替えの際とその後六月以内ごとに一回（yuki months=6）", has("yuki", "29", "雇入れの際", "配置替えの際", "六月以内ごとに一回", p=2) and G["yuki"]["months"] == 6)
t = para("yuki", "29", 6)
check("第29条第6項：連続して三回 第一管理区分・連続した三回の健診で新たな異常所見なし・作業方法の変更なし → 一年以内ごとに一回（relax=env3）",
      all(w in t for w in ("連続して三回、第一管理区分", "直近の連続した三回", "新たに当該業務に係る有機溶剤による異常所見があると認められなかつた", "作業方法を変更", "一年以内ごとに一回")) and G["yuki"]["relax"] == "env3")
check("第29条第6項は令和5年4月1日施行の版から（20220531 の版には無い）", "一年以内ごとに一回" not in art(old("347M50002000036_20220531_504M60000100091"), "29"))
check("第30条：有機溶剤等健康診断個人票（様式第三号）を五年間（keep=5）", has("yuki", "30", "有機溶剤等健康診断個人票（様式第三号）", "五年間") and G["yuki"]["keep"] == 5 and "様式第3号" in G["yuki"]["form"])
check("第30条の2：健診の日から三月以内に医師の意見（KT_OPINION_MONTHS=3）", has("yuki", "30_2", "三月以内") and S["op"] == 3)
check("第30条の3：遅滞なく・電子情報処理組織で報告", has("yuki", "30_3", "遅滞なく", "電子情報処理組織", "所轄労働基準監督署長に報告") and "電子申請" in G["yuki"]["report"])
check("改正前の第30条の3：有機溶剤等健康診断結果報告書（様式第三号の二）", "有機溶剤等健康診断結果報告書（様式第三号の二）" in art(old("347M50002000036_20240401_504M60000100091"), "30_3"))
sp = "".join(flat(txt(x)) for x in law("yuki").iter("SupplProvision") if x.get("AmendLawNum", "").startswith("令和六年三月一八日厚生労働省令第四五号"))
check("令和6年厚労省令第45号 附則第2条：有機則第30条の3・様式第3号の2、安衛則第52条・様式第6号〜第6号の3、じん肺則第37条第1項・様式第8号は当分の間なお従前の例によることができる",
      all(w in sp for w in ("有機溶剤中毒予防規則第三十条の三及び様式第三号の二", "第五十二条", "様式第六号から様式第六号の三まで", "じん肺法施行規則第三十七条第一項及び様式第八号", "当分の間、なお従前の例によることができる")) and "第45号" in S["r6"])
check("第28条：六月以内ごとに一回・記録は三年間（measure yuki 6・3）", has("yuki", "28", "六月以内ごとに一回", "三年間") and MK["yuki"]["months"] == 6 and MK["yuki"]["keep"] == 3)
check("第28条第3項：記録の事項（測定日時・方法・箇所・条件・結果・実施者の氏名・措置の概要）", has("yuki", "28", "測定日時", "測定方法", "測定箇所", "測定条件", "測定結果", "測定を実施した者の氏名", "当該措置の概要", p=3))
check("第28条の2：第一〜第三管理区分に区分・評価の記録（評価日時・箇所・結果・実施者）三年間", has("yuki", "28_2", "第一管理区分、第二管理区分又は第三管理区分", "評価日時", "評価箇所", "評価結果", "評価を実施した者の氏名", "三年間"))
check("第28条の3：第3管理区分は直ちに点検・改善、効果を確認する測定と評価、周知（掲示・書面・ファイルと機器）", has("yuki", "28_3", "直ちに", "点検", "その効果を確認するため", "掲示", "書面", "機器"))
t = art("yuki", "28_3_2")
check("第28条の3の2：作業環境管理専門家（事業場に属さない者）の意見・困難なら個人サンプリング法などで測定・装着の確認・保護具着用管理責任者・周知",
      all(w in t for w in ("作業環境管理専門家", "当該事業場に属さない者に限る", "個人サンプリング法", "適切に装着されていること", "保護具着用管理責任者", "意見の概要")))
t5 = para("yuki", "28_3_2", 5)
check("第28条の3の2第5項：六月以内ごとに一回の測定・一年以内ごとに一回の装着の確認・三年間（KT_K3 6・12）", "六月以内ごとに一回" in t5 and "一年以内ごとに一回" in t5 and "三年間" in t5 and S["k3s"] == 6 and S["k3f"] == 12)
check("第28条の3の2は令和6年4月1日施行の版から（20230421 の版には無い）", article(old("347M50002000036_20230421_505M60000100069"), "28_3_2") is None and article(old("347M50002000036_20240401_504M60000100091"), "28_3_2") is not None)

print("■ 特定化学物質障害予防規則")
check("第39条第1項：別表第三の中欄の期間以内ごとに一回", has("tokka", "39", "別表第三", "中欄に掲げる期間以内ごとに一回", p=1))
tab = None
for t in law("tokka").iter("AppdxTable"):
    if flat(txt(t.find("AppdxTableTitle"))).startswith("別表第三"):
        tab = t
periods = set()
for r in tab.iter("TableRow"):
    cols = [flat(txt(x)) for x in r.findall("TableColumn")]
    if len(cols) >= 4:
        periods.add(cols[2])
    elif len(cols) == 2 and cols[0] == "一年":
        periods.add("一年（" + cols[1] + "）")
check(f"別表第三の期間：{sorted(periods)}（6月・胸部エックス線直接撮影だけ1年）", periods == {"六月", "一年（胸部のエツクス線直接撮影による検査）"} and G["tokka"]["months"] == 6)
check("第39条第2項：配置転換後（令第22条第2項）も別表第三の期間", has("tokka", "39", "常時従事させたことのある労働者で、現に使用しているもの", p=2) and G["tokka_past"]["months"] == 6)
t = para("tokka", "39", 4)
check("第39条第4項：特別管理物質と令第16条の物を除き、条件を満たせば「六月」を「一年」（relax=env3）", all(w in t for w in ("特別管理物質に係るものを除く", "連続して三回、第一管理区分", "「六月」とあるのは、「一年」とする", "作業方法を変更")) and G["tokka"]["relax"] == "env3")
check("第40条：特定化学物質健康診断個人票（様式第二号）五年間・特別管理物質は三十年間（keep 5・30）", has("tokka", "40", "特定化学物質健康診断個人票（様式第二号）", "五年間", "特別管理物質", "三十年間") and G["tokka"]["keep"] == 5 and G["tokka"]["keep_special"] == 30)
check("第40条の2：三月以内", has("tokka", "40_2", "三月以内"))
check("第41条：特定化学物質健康診断結果報告書（様式第三号）を遅滞なく", has("tokka", "41", "遅滞なく", "特定化学物質健康診断結果報告書（様式第三号）") and "様式第3号" in G["tokka"]["report"])
check("第36条：六月以内ごとに一回・三年間・一部は三十年間（measure tokka 6・3・30）", has("tokka", "36", "六月以内ごとに一回", "三年間", "三十年間") and MK["tokka"]["months"] == 6 and MK["tokka"]["keep"] == 3 and MK["tokka"]["keep_special"] == 30)
check("第36条の3の2：作業環境管理専門家", has("tokka", "36_3_2", "作業環境管理専門家", "保護具着用管理責任者"))

print("■ 鉛中毒予防規則")
t = para("namari", "53", 1)
check("第53条第1項：六月（令別表第四第十七号・第一条第五号リからルの業務とその清掃は一年）以内ごと（special=year1）", all(w in t for w in ("六月（令別表第四第十七号及び第一条第五号リからルまで", "一年）以内ごとに一回")) and G["namari"]["special"]["effect"] == "year1")
check("第53条第4項：条件を満たせば一年以内ごとに一回（relax=env3）", has("namari", "53", "連続して三回、第一管理区分", "一年以内ごとに一回", p=4) and G["namari"]["relax"] == "env3")
check("第54条：鉛健康診断個人票（様式第二号）五年間", has("namari", "54", "鉛健康診断個人票（様式第二号）", "五年間") and G["namari"]["keep"] == 5)
check("第54条の2：三月以内", has("namari", "54_2", "三月以内"))
check("第55条：鉛健康診断結果報告書（様式第三号）", has("namari", "55", "遅滞なく", "鉛健康診断結果報告書（様式第三号）"))
check("第52条：一年以内ごとに一回・三年間（measure namari 12・3）", has("namari", "52", "一年以内ごとに一回", "三年間") and MK["namari"]["months"] == 12 and MK["namari"]["keep"] == 3)
check("第52条の3の2：作業環境管理専門家", has("namari", "52_3_2", "作業環境管理専門家"))

print("■ 四アルキル鉛中毒予防規則")
check("第22条第1項：六月以内ごとに一回", has("alkyl", "22", "六月以内ごとに一回", p=1) and G["alkyl"]["months"] == 6)
t = para("alkyl", "22", 4)
check("第22条第4項：作業方法の変更なし＋連続した三回で新たな異常所見なし → 一年以内ごと（作業環境の条件なし・relax=exam3）", all(w in t for w in ("作業方法を変更", "直近の連続した三回", "一年以内ごとに一回")) and "管理区分" not in t and G["alkyl"]["relax"] == "exam3")
check("第23条：四アルキル鉛健康診断個人票（様式第二号）五年間", has("alkyl", "23", "四アルキル鉛健康診断個人票（様式第二号）", "五年間"))
check("第23条の2：三月以内", has("alkyl", "23_2", "三月以内"))
check("第24条：四アルキル鉛健康診断結果報告書（様式第三号）", has("alkyl", "24", "四アルキル鉛健康診断結果報告書（様式第三号）"))

print("■ 電離放射線障害防止規則")
check("第56条第1項：管理区域に立ち入る放射線業務・六月以内ごとに一回", has("denri", "56", "管理区域に立ち入るもの", "六月以内ごとに一回", p=1) and G["denri"]["months"] == 6)
check("第57条：電離放射線健康診断個人票（様式第一号の二）三十年間・五年間保存後に指定機関へ引き渡すときは除く（keep=30）", has("denri", "57", "電離放射線健康診断個人票（様式第一号の二）", "三十年間", "五年間保存した後", "厚生労働大臣が指定する機関に引き渡す") and G["denri"]["keep"] == 30)
check("第57条の2：三月以内", has("denri", "57_2", "三月以内"))
check("第58条：電離放射線健康診断結果報告書（様式第二号）", has("denri", "58", "遅滞なく", "電離放射線健康診断結果報告書（様式第二号）"))
check("第54条：一月以内（固定の装置・三・七ギガベクレル以下は六月以内）ごと・五年間（measure denri 1・5）", has("denri", "54", "一月以内", "三・七ギガベクレル以下", "六月以内）ごとに一回", "五年間", p=1) and MK["denri"]["months"] == 1 and MK["denri"]["keep"] == 5)
check("第55条：放射性物質の濃度 一月以内ごとに一回・五年間", has("denri", "55", "一月以内ごとに一回", "五年間"))

print("■ 石綿障害予防規則")
check("第40条第1項・第2項：六月以内ごとに一回", has("sekimen", "40", "六月以内ごとに一回", p=1) and has("sekimen", "40", "六月以内ごとに一回", p=2) and G["sekimen"]["months"] == 6 and G["sekimen_past"]["months"] == 6)
check("第41条：石綿健康診断個人票（様式第二号）・従事しないこととなった日から四十年間（keep=40・keep_from_end）", has("sekimen", "41", "石綿健康診断個人票（様式第二号）", "常時当該業務に従事しないこととなった日から四十年間") and G["sekimen"]["keep"] == 40 and G["sekimen"]["keep_from_end"])
check("第42条：三月以内", has("sekimen", "42", "三月以内"))
check("第43条：石綿健康診断結果報告書（様式第三号）", has("sekimen", "43", "遅滞なく", "石綿健康診断結果報告書（様式第三号）"))
check("第36条：六月以内ごとに一回・四十年間（measure sekimen 6・40）", has("sekimen", "36", "六月以内ごとに一回", "四十年間") and MK["sekimen"]["months"] == 6 and MK["sekimen"]["keep"] == 40)
check("第37条：評価の記録 四十年間", has("sekimen", "37", "第三管理区分", "四十年間"))
allsek = "".join(flat(txt(a)) for a in law("sekimen").find(".//MainProvision").iter("Article"))
check("石綿則の本則に「作業環境管理専門家」は無い（第3管理区分の措置は第38条まで）", "作業環境管理専門家" not in allsek and has("sekimen", "38", "第三管理区分に区分された場所", "直ちに"))
check("石綿則 第38条：点検と改善・効果の確認・呼吸用保護具・周知（画面と README の言い方）", has("sekimen", "38", "点検を行い", "効果を確認", "呼吸用保護具", "周知させなければならない"))

print("■ 高気圧作業安全衛生規則")
check("第38条：高圧室内業務又は潜水業務・六月以内ごとに一回", has("koatsu", "38", "高圧室内業務又は潜水業務", "六月以内ごとに一回") and G["koatsu"]["months"] == 6)
check("第39条：高気圧業務健康診断個人票（様式第一号）五年間", has("koatsu", "39", "高気圧業務健康診断個人票（様式第一号）", "五年間") and G["koatsu"]["keep"] == 5)
check("第39条の2：三月以内", has("koatsu", "39_2", "三月以内"))
check("第40条：高気圧業務健康診断結果報告書（様式第二号）", has("koatsu", "40", "遅滞なく", "高気圧業務健康診断結果報告書（様式第二号）"))

print("■ 改正の時期（e-Gov の改正前後の版で、条文が現れた版を確かめる）")
def oldpara(rid, num, p):
    a = article(old(rid), num)
    return "".join(flat(txt(x)) for x in a.iter("Paragraph") if x.get("Num") == str(p)) if a is not None else ""
check("特化則 第39条第4項（緩和）：20230118 の版に無く、20230401 の版にある", "連続して三回" not in oldpara("347M50002000039_20230118_505M60000100005", "39", 4) and "連続して三回" in oldpara("347M50002000039_20230401_504M60000100091", "39", 4))
check("鉛則 第53条第4項（緩和）：20220531 の版に無く、20230401 の版にある", "連続して三回" not in oldpara("347M50002000037_20220531_504M60000100091", "53", 4) and "連続して三回" in oldpara("347M50002000037_20230401_504M60000100091", "53", 4))
check("特化則 第36条の3の2：20240101 の版に無く、20240401 の版にある", article(old("347M50002000039_20240101_505M60000100066"), "36_3_2") is None and article(old("347M50002000039_20240401_505M60000100069"), "36_3_2") is not None)
check("鉛則 第52条の3の2：20231227 の版に無く、20240401 の版にある", article(old("347M50002000037_20231227_505M60000100165"), "52_3_2") is None and article(old("347M50002000037_20240401_504M60000100091"), "52_3_2") is not None)
check("粉じん則 第26条の3の2：20231001 の版に無く、20240401 の版にある", article(old("354M50002000018_20231001_505M60000100029"), "26_3_2") is None and article(old("354M50002000018_20240401_504M60000100091"), "26_3_2") is not None)

print("■ じん肺法・じん肺法施行規則・粉じん障害防止規則")
t = art("jinpai", "8")
check("じん肺法第8条：常時粉じん作業 三年・管理二又は管理三 一年（months=36 と 12）", "常時粉じん作業に従事する労働者（次号に掲げる者を除く。）三年" in t and "管理二又は管理三であるもの一年" in t and G["jinpai"]["months"] == 36)
check("じん肺法第7条：就業の際・第9条：定期外", has("jinpai", "7", "就業の際") and has("jinpai", "9", "遅滞なく"))
check("じん肺法第17条第2項：記録とエックス線写真を七年間（keep=7）", has("jinpai", "17", "七年間") and G["jinpai"]["keep"] == 7)
check("じん肺則第22条：記録を様式第三号により作成", has("jinpaik", "22", "様式第三号"))
check("じん肺則第37条：電子情報処理組織・毎年十二月三十一日現在・翌年二月末日まで", has("jinpaik", "37", "電子情報処理組織", "十二月三十一日現在", "翌年二月末日まで", p=1))
check("改正前のじん肺則第37条：様式第八号", "様式第八号" in art(old("335M50002000006_20201225_502M60000100208"), "37"))
check("粉じん則第26条：六月以内ごとに一回・七年間（measure funjin 6・7）", has("funjin", "26", "六月以内ごとに一回", "七年間") and MK["funjin"]["months"] == 6 and MK["funjin"]["keep"] == 7)
check("粉じん則第26条の2：評価の記録 七年間", has("funjin", "26_2", "第三管理区分", "七年間"))
check("粉じん則第26条の3の2：作業環境管理専門家", has("funjin", "26_3_2", "作業環境管理専門家"))

print("■ 労働安全衛生規則・施行令・作業環境測定法")
check("安衛則第48条：歯科医師による健康診断・六月以内ごとに一回（shika months=6）", has("anei", "48", "歯科医師による健康診断", "六月以内ごとに一回") and G["shika"]["months"] == 6)
check("安衛則第51条：健康診断個人票（様式第五号）五年間", has("anei", "51", "健康診断個人票（様式第五号）", "五年間") and G["shika"]["keep"] == 5)
check("安衛則第51条の2：三月以内", has("anei", "51_2", "三月以内"))
t = para("anei", "52", 2)
check("安衛則第52条第2項：第48条の定期の健診は電子情報処理組織で報告（常時五十人以上の条件は第1項だけ）", "第四十八条の健康診断" in t and "電子情報処理組織" in t and "五十人" not in t and "五十人" in para("anei", "52", 1))
check("改正前の安衛則第52条第2項：有害な業務に係る歯科健康診断結果報告書（様式第六号の二）", "有害な業務に係る歯科健康診断結果報告書（様式第六号の二）" in art(old("347M50002000032_20241213_506M60000100160"), "52"))
check("安衛令第22条第3項：塩酸、硝酸、硫酸、亜硫酸、弗化水素、黄りん その他歯又はその支持組織に有害な物", has("rei", "22", "塩酸、硝酸、硫酸、亜硫酸、弗化水素、黄りんその他歯又はその支持組織に有害な物", p=3))
check("安衛則第577条の2第2項：厚生労働大臣が定める濃度の基準以下", has("anei", "577_2", "厚生労働大臣が定める濃度の基準以下", p=2))
check("安衛則第577条の2第5項：様式第二十四号の二・五年間・がん原性物質は三十年間（ra keep 5・30）", has("anei", "577_2", "リスクアセスメント対象物健康診断個人票（様式第二十四号の二）", "五年間", "三十年間", p=5) and G["ra"]["keep"] == 5 and G["ra"]["keep_special"] == 30)
check("安衛則第577条の2第6項：三月以内", has("anei", "577_2", "三月以内", p=6))
check("安衛則第577条の2第11項：一年を超えない期間ごとに記録・三年間（がん原性物質は三十年間）", has("anei", "577_2", "一年を超えない期間ごとに一回", "三年間", "三十年間", p=11))
check("作業環境測定法第2条第3号：個人ばく露測定の定義", has("sokutei", "2", "個人ばく露測定作業環境測定のうち、作業環境における労働者の有害な因子へのばく露の程度を把握するために行うもの"))
check("作業環境測定法第3条：作業環境測定士に実施させ、できないときは作業環境測定機関に委託", has("sokutei", "3", "作業環境測定士", "作業環境測定機関に委託"))

print(f"\n確かめた数: {n[0]}  違い: " + ("・".join(bad) if bad else "なし"))
sys.exit(1 if bad else 0)
