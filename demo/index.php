<?php
// デモのトップ：Kurage 特殊健診・作業環境測定台帳 の説明。台帳の画面は ktokken.php
$base = is_file(__DIR__ . '/ktokken_seido.php') ? __DIR__ : dirname((string)$_SERVER['SCRIPT_FILENAME']);   // 手元の試験ではリンクで置くので、開いた場所の表を読む
require $base . '/ktokken_seido.php';
$url = 'https://proto.exbridge.jp/ktokken/';
$kapp = '';   // kappstore の商品ID（出品したら入れる）
$title = '特殊健康診断・作業環境測定の台帳システム｜有機溶剤・特定化学物質の健診の期限と第3管理区分（Kurage 特殊健診・作業環境測定台帳）';
$desc = '特殊健康診断（有機溶剤・特定化学物質・鉛・石綿・電離放射線・じん肺・歯科）と作業環境測定を台帳で管理するシステムのデモです。作業員ごとの従事と健診の結果・医師の意見・事後措置、次の健診の期限、令和5年の改正による「1年以内ごとに1回」にできる条件の目安、第3管理区分の場所の措置、個人ばく露測定の記録、労働基準監督署への報告と保存期間の目安まで。個人票と測定の記録を印刷、CSV で入出力。';
$share = '【Kurage 特殊健診・作業環境測定台帳】特殊健康診断の期限、1年以内ごとにできる条件の目安、作業環境測定の管理区分と第3管理区分の措置、個人ばく露測定の記録を1つの台帳に。条文は e-Gov で確かめた値だけ。';
$G = kt_gyomu();
$faq = array(
    array('特殊健康診断はどのくらいの間隔で受けますか？', '有機溶剤業務（有機則 第29条）、特定化学物質業務（特化則 第39条・別表第三）、鉛業務（鉛則 第53条）、四アルキル鉛等業務、放射線業務（電離則 第56条）、石綿業務（石綿則 第40条）、高気圧業務（高圧則 第38条）、歯科健診（安衛則 第48条）は、雇入れの際・配置替えの際と、その後6月以内ごとに1回です。じん肺健康診断は管理区分により3年以内または1年以内ごとです（じん肺法 第8条）。この台帳は前回の健診の日からこの間隔で次の期限の目安を出します。'),
    array('有機溶剤や特定化学物質の健診を1年に1回にできる条件は？', '令和5年4月1日施行の改正で加わった条文（有機則 第29条第6項・特化則 第39条第4項・鉛則 第53条第4項）で、作業環境測定の評価が直近3回続けて第1管理区分、直近3回の健診で新たな異常所見がない、直近の健診のあと作業方法を変えていない、のすべてに当たる人は1年以内ごとに1回でよいとされています。特化則の特別管理物質などは対象外です。この台帳は記録から「条件を満たす目安」を出しますが、異常所見があるかは医師が判断し、最終判断は産業医・衛生管理者が行います。'),
    array('第3管理区分になったら何を記録しますか？', '直ちに点検と改善の措置をして、効果を確かめる測定と評価をし、労働者に周知します（有機則 第28条の3 など）。改善しても第1・第2管理区分にならないときは、事業場に属さない作業環境管理専門家の意見を聴き、困難とされたときは個人サンプリング法などで濃度を測って呼吸用保護具を使わせ（6月以内ごと）、装着の確認（1年以内ごと・記録は3年）、保護具着用管理責任者の選任、周知が要ります（有機則 第28条の3の2 など。令和6年4月1日施行）。台帳はこの手順ごとに日付を記録し、まだのものを一覧に出します。'),
    array('健診の記録は何年保存しますか？', '個人票は原則5年です。特化則の特別管理物質は30年、電離放射線健康診断は30年（5年保存したあと厚生労働大臣が指定する機関に引き渡すときは除く）、石綿は常時その業務に従事しないこととなった日から40年、じん肺健康診断の記録とエックス線写真は7年です。作業環境測定の記録は、有機溶剤・特定化学物質・鉛が3年（特化則の一部の物は30年）、粉じんが7年、石綿が40年です。台帳は記録ごとに保存の期限の目安を出します。'),
    array('労働基準監督署への報告はどうなっていますか？', '定期の特殊健診をしたら遅滞なく報告します。有機溶剤と歯科の健診は電子申請（有機則 第30条の3・安衛則 第52条第2項）で、改正前の様式による書面も当分の間は使えます。特定化学物質・鉛・石綿などは各規則の結果報告書（様式第3号など）を提出します。じん肺は毎年12月31日現在の実施状況を翌年2月末日までに報告します。台帳は報告した日が入っていない定期健診を業務と月ごとにまとめて出します（報告書の作成と申請そのものはしません）。'),
    array('化学物質管理台帳とつながりますか？', '当社の「Kurage 化学物質管理台帳」の「製品と成分」の CSV を取り込むと、成分の名前が業務・作業場所・測定の「物質」の欄に候補として出ます。リスクアセスメントと SDS の管理は化学物質管理台帳、健診と作業環境測定はこの台帳、と分けて使えます。'),
    array('健診の結果を AI に読ませても大丈夫ですか？', 'AI（MCP）の窓口は読むだけで、既定では氏名・社員番号と一人ひとりの所見・医師の意見を返しません（作業員ID と所属、件数だけ）。返してよいと社内で決めたときだけ、設定で切り替えます。データは自社のサーバーに置いた PHP と SQLite のファイルに入り、外部のクラウドサービスへは送りません。'),
);
$ld = array('@context' => 'https://schema.org', '@graph' => array(
    array('@type' => 'WebPage', 'name' => $title, 'url' => $url, 'description' => $desc, 'inLanguage' => 'ja'),
    array('@type' => 'SoftwareApplication', 'name' => 'Kurage 特殊健診・作業環境測定台帳', 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Web（PHP）',
          'url' => $url, 'image' => $url . 'ktokken-ogp.png', 'description' => $desc, 'publisher' => array('@type' => 'Organization', 'name' => '株式会社エクスブリッジ', 'url' => 'https://exbridge.jp/')),
    array('@type' => 'FAQPage', 'mainEntity' => array_map(fn($q) => array('@type' => 'Question', 'name' => $q[0], 'acceptedAnswer' => array('@type' => 'Answer', 'text' => $q[1])), $faq)),
    array('@type' => 'BreadcrumbList', 'itemListElement' => array(
        array('@type' => 'ListItem', 'position' => 1, 'name' => 'デモ一覧', 'item' => 'https://proto.exbridge.jp/'),
        array('@type' => 'ListItem', 'position' => 2, 'name' => 'Kurage 特殊健診・作業環境測定台帳', 'item' => $url))),
));
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
?><!doctype html>
<html lang="ja"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<link rel="canonical" href="<?= e($url) ?>">
<meta name="robots" content="index,follow,max-image-preview:large">
<meta name="color-scheme" content="light only">
<meta property="og:type" content="website"><meta property="og:site_name" content="株式会社エクスブリッジ">
<meta property="og:title" content="<?= e($title) ?>"><meta property="og:description" content="<?= e($desc) ?>">
<meta property="og:url" content="<?= e($url) ?>"><meta property="og:image" content="<?= e($url) ?>ktokken-ogp.png"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630"><meta property="og:locale" content="ja_JP">
<meta name="twitter:card" content="summary_large_image"><meta name="twitter:image" content="<?= e($url) ?>ktokken-ogp.png">
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<style>
:root{--b:#0f766e;--bd:#0b544e;--ink:#17201f;--mut:#5b6866;--line:#dbe5e3;--paper:#f5f9f8}
*{box-sizing:border-box}html,body{overflow-x:hidden;max-width:100%}
body{margin:0;background:var(--paper);color:var(--ink);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Hiragino Sans","Noto Sans JP",sans-serif;line-height:1.8}
img{max-width:100%;height:auto}a{color:var(--bd)}
.wrap{width:min(1060px,calc(100% - 32px));margin:0 auto}
header{background:#fff;border-bottom:1px solid var(--line)}
header .wrap{display:flex;align-items:center;gap:10px;padding:12px 0}
header a.brand{display:flex;align-items:center;gap:9px;color:var(--ink);text-decoration:none;font-weight:900}
.brand-mark{width:32px;height:32px;object-fit:contain}
.hero{display:grid;grid-template-columns:minmax(0,1.4fr) minmax(0,.8fr);gap:28px;align-items:center;padding:36px 0 18px}
.hero>*{min-width:0}
.eyebrow{display:inline-block;background:#e3f2ef;color:var(--bd);border-radius:99px;padding:4px 12px;font-size:12.5px;font-weight:900}
h1{font-size:clamp(25px,5.4vw,40px);line-height:1.35;margin:12px 0}
.lead{color:var(--mut);font-size:16.5px;margin:0 0 14px}
.mascot{width:240px;height:auto;object-fit:contain;justify-self:center}
.btns{display:flex;gap:10px;flex-wrap:wrap}
.btn{display:inline-flex;align-items:center;gap:6px;background:var(--b);color:#fff;font-weight:900;text-decoration:none;padding:13px 24px;border-radius:999px;border:0;font-size:16px;font-family:inherit;cursor:pointer}
.btn.ghost{background:#fff;color:var(--bd);border:1.5px solid var(--b)}
.pshare{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:0 0 18px}
.pshare .btn{padding:7px 15px;font-size:13.5px;background:#fff;color:var(--ink);border:1.5px solid #c9d4d2}
.pshare .btn.xb{background:#17201f;color:#fff;border-color:#17201f}.pshare .ok{font-size:13px;color:var(--bd);font-weight:800}
.hint{font-size:13px;color:var(--mut);margin-top:8px}
section{padding:22px 0}
h2{font-size:23px;margin:0 0 12px}
h3{font-size:17px;margin:0 0 6px}
.grid3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.grid2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:18px 20px;box-shadow:0 1px 2px rgba(23,32,31,.04);min-width:0}
.card p{margin:0;font-size:15px;color:#2c3634}
.tag{display:inline-block;font-size:12px;font-weight:900;color:var(--bd);background:#e3f2ef;border-radius:99px;padding:2px 10px;margin-bottom:8px}
.rule{border-left:6px solid var(--b)}
.scroll-x{overflow-x:auto;-webkit-overflow-scrolling:touch}
table{border-collapse:collapse;width:100%;font-size:14.5px;background:#fff}th,td{border:1px solid var(--line);padding:8px 10px;text-align:left;vertical-align:top}th{background:#ecf4f2}
.steps{counter-reset:s;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.steps .card::before{counter-increment:s;content:counter(s);display:inline-flex;width:30px;height:30px;border-radius:50%;background:var(--b);color:#fff;font-weight:900;align-items:center;justify-content:center;margin-bottom:8px}
details{background:#fff;border:1px solid var(--line);border-radius:12px;padding:12px 16px;margin:0 0 10px}
summary{font-weight:800;cursor:pointer}details p{margin:8px 0 0;color:#2c3634}
footer{padding:26px 0 36px;text-align:center;font-size:13px;color:var(--mut)}footer a{color:var(--mut)}
[hidden]{display:none!important}
@media(max-width:760px){.hero,.grid3,.grid2,.steps{grid-template-columns:minmax(0,1fr)}.mascot{width:170px}}
</style><script>(function(){var s=document.createElement("script");s.src="https://kurage.exbridge.jp/simpletrack.php?url="+encodeURIComponent(location.href)+"&ref="+encodeURIComponent(document.referrer);s.async=true;document.head.appendChild(s)})();</script></head><body>
<header><div class="wrap"><a class="brand" href="./"><img class="brand-mark" src="https://exbridge.jp/images/logo-mark-128.png" width="32" height="32" alt="株式会社エクスブリッジ">Kurage 特殊健診・作業環境測定台帳</a></div></header>
<main class="wrap">
<div class="hero">
  <div>
    <span class="eyebrow">特殊健康診断・作業環境測定・個人ばく露測定に</span>
    <h1>特殊健診の期限も、第3管理区分の措置も、1つの台帳で追う。</h1>
    <p class="lead">作業員ごとに有機溶剤・特定化学物質・鉛・石綿・放射線・じん肺・歯科などの業務への従事を入れると、健診の結果と医師の意見・事後措置、次の健診の期限、1年以内ごとにできる条件の目安が並びます。作業場所ごとの作業環境測定と管理区分、第3管理区分の場所の措置、個人ばく露測定も同じ台帳に記録し、報告と保存期間の目安まで一覧にします。</p>
    <div class="pshare">
      <a class="btn xb" target="_blank" rel="noopener" href="https://x.com/intent/post?<?= e(http_build_query(array('text' => $share, 'url' => $url . '#ref=x-share-ktokken'))) ?>">𝕏 Xで共有</a>
      <button class="btn cp" type="button" data-copy="<?= e($share . "\n" . $url . '#ref=copy-ktokken') ?>">紹介文とURLをコピー</button>
      <span class="ok" hidden>コピーしました</span>
    </div>
    <div class="btns"><a class="btn" href="ktokken.php">デモを開く</a></div>
    <p class="hint">デモには、架空の塗装・メッキ工場の見本（作業員15人と退職者1人・作業場所5か所・健診と測定の記録・期限切れの例・第3管理区分の例・個人ばく露測定）が入っています。あなた専用で、2日で消えます。</p>
  </div>
  <img class="mascot" src="https://kurage.exbridge.jp/images/kurage-mascot-cutout.png" width="240" height="240" alt="Kurage のマスコット">
</div>

<section><h2>できること</h2><div class="grid3">
  <div class="card"><span class="tag">従事の台帳</span><h3>だれが、どの業務に、いつから</h3><p>作業員ごとに業務・物質・作業場所・従事した期間を記録。特別管理物質やがん原性物質の印で、保存年数と緩和の対象かどうかを切り替えます。作業員は CSV で取り込めます。</p></div>
  <div class="card"><span class="tag">特殊健康診断</span><h3>結果・医師の意見・事後措置</h3><p>実施日・医療機関・所見の有無・医師の意見と聴いた日・事後措置・本人への通知・報告した日。次の健診の期限と、所見があった人の意見聴取の期限（健診の日から3月）を出します。</p></div>
  <div class="card"><span class="tag">1年以内ごと</span><h3>緩和の条件の目安</h3><p>作業環境測定が直近3回とも第1管理区分、直近3回の健診で所見なし、作業方法の変更なし。有機則・特化則・鉛則の条文のとおりに、条件を1つずつ確かめて目安を出します。</p></div>
  <div class="card"><span class="tag">作業環境測定</span><h3>管理区分と次の測定</h3><p>単位作業場所ごとに測定日・測定機関・A測定／B測定（C測定／D測定）の結果・管理区分・措置を記録。有機溶剤6月・鉛1年・放射線1月など、種類ごとの間隔で次の期限を出します。</p></div>
  <div class="card"><span class="tag">第3管理区分</span><h3>令和6年4月からの措置</h3><p>点検と改善、作業環境管理専門家の意見、効果の測定、保護具を選ぶための測定（6月ごと）、装着の確認（1年ごと）、保護具着用管理責任者、周知。まだの手順を一覧に出します。</p></div>
  <div class="card"><span class="tag">印刷・CSV・AI</span><h3>個人票と測定の記録</h3><p>業務ごとの個人票（独自の書式）、作業環境測定の記録一覧、期限の一覧を印刷。CSV で書き出し。Claude などから読む MCP の窓口は、既定で氏名と所見を返しません。</p></div>
</div></section>

<section><h2>特殊健康診断の間隔と保存（条文で確かめた値）</h2>
<div class="scroll-x"><table><tr><th>業務</th><th>定期の間隔</th><th>個人票の保存</th></tr>
<?php foreach ($G as $g): if ($g['months'] <= 0) continue; ?><tr><td><?= e($g['name']) ?><br><small><?= e($g['basis']) ?></small></td><td><?= e($g['months'] % 12 === 0 ? ($g['months'] / 12) . '年' : $g['months'] . 'か月') ?>以内ごと<?= !empty($g['months_note']) ? '<br><small>' . e($g['months_note']) . '</small>' : '' ?></td><td><?= e($g['keep_basis']) ?></td></tr>
<?php endforeach; ?></table></div>
<p class="hint">e-Gov 法令API で各規則の現行の版を取り、間隔・保存年数・様式の名前を試験で突き合わせています。目安です。最終判断は産業医・衛生管理者が行います。</p>
</section>

<section><h2>作業環境測定の間隔と記録の保存</h2>
<div class="scroll-x"><table><tr><th>種類</th><th>間隔</th><th>記録の保存</th><th>根拠</th></tr>
<?php foreach (kt_measure_kinds() as $k): ?><tr><td><?= e($k['name']) ?></td><td><?= e($k['months'] % 12 === 0 ? ($k['months'] / 12) . '年' : $k['months'] . 'か月') ?>以内ごと</td><td><?= (int)$k['keep'] ?>年<?= isset($k['keep_special']) ? '（一部の物は' . (int)$k['keep_special'] . '年）' : '' ?></td><td><?= e($k['basis']) ?></td></tr>
<?php endforeach; ?></table></div>
</section>

<section><h2>使い方</h2><div class="steps">
  <div class="card"><h3>作業場所と作業員を入れる</h3><p>単位作業場所と測定の種類を登録し、作業員（CSV でも）と従事する業務を入れます。化学物質管理台帳の CSV から物質の名前を取り込めます。</p></div>
  <div class="card"><h3>健診と測定の結果を記録する</h3><p>健診の結果・医師の意見・事後措置、作業環境測定の結果と管理区分、第3管理区分の措置、個人ばく露測定を入れます。</p></div>
  <div class="card"><h3>期限と報告を追う</h3><p>期限の一覧で次の健診・測定・意見聴取・報告を追い、個人票と測定の記録を印刷します。</p></div>
</div></section>

<section><h2>できないこと</h2><div class="grid2">
  <div class="card rule"><h3>判定はしません</h3><p>測定値から管理区分を決めたり、濃度基準値を超えたかを判定したりはしません。所見があるか、1年以内ごとにしてよいかは医師・産業医・衛生管理者が判断します。台帳の表示は目安です。</p></div>
  <div class="card rule"><h3>報告書の作成と申請はしません</h3><p>労働基準監督署への結果報告の電子申請や、法定様式そのものの印刷はしません。報告がまだの健診を一覧にし、報告した日を記録します。個人票は独自の書式です。</p></div>
</div></section>

<section><h2>よくあるご質問</h2>
<?php foreach ($faq as $q): ?><details><summary><?= e($q[0]) ?></summary><p><?= e($q[1]) ?></p></details>
<?php endforeach; ?>
</section>

<section><div class="card" style="text-align:center"><h2 style="margin-bottom:6px">自社の事業場で使いたい方へ</h2>
<p>PHP が動く社内のサーバーやレンタルサーバーに置くだけで動くシステムです。ソースコードごとお渡しするので、月額はかかりません。今お使いの健診の一覧（Excel など）の取り込みや、設置までご相談いただけます。SDS とリスクアセスメントの管理は <a href="https://proto.exbridge.jp/kkagaku/">Kurage 化学物質管理台帳</a> と組み合わせて使えます。</p>
<p class="btns" style="justify-content:center;margin-top:12px"><?php if ($kapp !== ''): ?><a class="btn" href="https://kappstore.exbridge.jp/app.php?id=<?= e($kapp) ?>#ref=ktokken-demo">導入版を見る</a><?php endif; ?><a class="btn ghost" href="https://exbridge.jp/contact.php?ref=ktokken-demo&amp;subject=<?= rawurlencode('「Kurage 特殊健診・作業環境測定台帳」の導入について') ?>#form">導入について相談する</a></p></div></section>
</main>
<footer><a href="https://proto.exbridge.jp/">デモ一覧</a>　｜　<a href="https://exbridge.jp/">株式会社エクスブリッジ</a>
<p style="margin:6px 0">これはデモです。デモの会社・人名・医療機関・測定機関・結果の値は架空の見本です。</p><script src="https://kurage.exbridge.jp/partner-bar.js" defer></script></footer>
<script>document.querySelectorAll("[data-copy]").forEach(function(b){b.onclick=function(){var t=b.dataset.copy,ok=b.parentNode.querySelector(".ok");function done(){if(ok){ok.hidden=false;setTimeout(function(){ok.hidden=true},2500)}}
if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(t).then(done)}else{var a=document.createElement("textarea");a.value=t;document.body.appendChild(a);a.select();document.execCommand("copy");a.remove();done()}}});</script>
</body></html>
