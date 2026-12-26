<?php
/**
 * Kurage 特殊健診・作業環境測定台帳 — 印刷（独自の書式）。
 * 個人票は、法定の個人票（有機溶剤等健康診断個人票〔有機則 様式第3号〕など）の写しではない。台帳に入れた事項を A4 縦に並べたもの。
 * 作業環境測定の記録は、各規則が記録を求める事項（測定日時・方法・箇所・条件・結果・実施者・措置の概要／評価日時・箇所・結果・実施者）を欄にした。
 * MIT License / (c) 株式会社エクスブリッジ
 */
function kt_print_head(string $title, string $size): void
{
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff');
    if (!KT_DEMO) header('X-Robots-Tag: noindex');
    echo '<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' . (!KT_DEMO ? '<meta name="robots" content="noindex">' : '') . '<title>' . h($title) . '</title><style>'
       . '@page{size:' . $size . ';margin:12mm}*{box-sizing:border-box}body{margin:0;font-family:"Hiragino Mincho ProN","Yu Mincho","Noto Serif JP","Noto Sans JP",serif;color:#000;font-size:10pt;line-height:1.5;background:#e9eeed}'
       . '.sheet{background:#fff;max-width:' . (str_contains($size, 'landscape') ? '277mm' : '190mm') . ';margin:12px auto;padding:10mm;box-shadow:0 1px 4px rgba(0,0,0,.15)}h1{font-size:15pt;text-align:center;margin:0 0 4mm;letter-spacing:.1em}'
       . 'table{border-collapse:collapse;width:100%;margin:0 0 3mm}th,td{border:1px solid #000;padding:1.4mm 2mm;vertical-align:top;text-align:left;word-break:break-word}th{background:#f0f0f0;font-weight:700;white-space:nowrap;font-size:9pt}td.n{text-align:right}td.d{white-space:nowrap}'
       . '.meta{display:flex;justify-content:space-between;font-size:9pt;margin:0 0 2mm}.foot{font-size:8pt;color:#333;margin-top:3mm}.bar{max-width:190mm;margin:10px auto 0;display:flex;gap:8px;font-family:sans-serif}.bar button,.bar a{font-size:14px;padding:7px 14px;border-radius:8px;border:1px solid #0f766e;background:#fff;color:#0b544e;text-decoration:none;cursor:pointer}'
       . '.sign{display:flex;gap:4mm;justify-content:flex-end;margin-top:3mm}.sign div{border:1px solid #000;width:24mm;height:20mm;font-size:8pt;text-align:center;padding-top:1mm}'
       . '@media print{body{background:#fff}.sheet{box-shadow:none;margin:0;padding:0;max-width:none}.bar{display:none}.pb{page-break-after:always}th{-webkit-print-color-adjust:exact;print-color-adjust:exact}}'
       . '@media(max-width:760px){.sheet{padding:4mm;margin:6px}.scroll{overflow-x:auto}}'
       . '</style></head><body><div class="bar"><button onclick="print()">印刷する</button><a href="' . h(kt_u()) . '">台帳に戻る</a></div>';
}
function kt_page_print(): void
{
    $f = (string)($_GET['f'] ?? ''); $id = (int)($_GET['id'] ?? 0);
    if ($f === 'kojin') { $a = kt_get('assigns', $id); if (!$a) { kt_404(); return; } kt_print_kojin($a); return; }
    if ($f === 'sokutei') { kt_print_sokutei($id); return; }
    kt_404();
}
/** 特殊健康診断の個人票（独自の書式）。業務1件ぶん。 */
function kt_print_kojin(array $a): void
{
    $w = kt_get('workers', (int)$a['worker_id']); $g = kt_g((string)$a['gyomu']); $p = kt_get('places', (int)($a['place_id'] ?? 0));
    $es = array_reverse(kt_exams_of((int)$a['id'])); $n = kt_exam_next($a);
    kt_print_head('個人票 ' . $w['name'] . '｜' . KT_NAME, 'A4 portrait');
    echo '<div class="sheet"><h1>特殊健康診断 個人票（' . h($g['name']) . '）</h1><div class="meta"><span>' . h(KT_ORG_NAME) . '</span><span>印刷した日 ' . h(kt_wareki(kt_today())) . '</span></div>'
       . '<table><tr><th>氏名</th><td>' . h($w['name']) . '</td><th>フリガナ</th><td>' . h($w['kana']) . '</td></tr>'
       . '<tr><th>生年月日</th><td>' . h($w['birth'] ? kt_wareki((string)$w['birth']) : '') . '</td><th>性別</th><td>' . h($w['sex']) . '</td></tr>'
       . '<tr><th>社員番号・所属</th><td>' . h(trim($w['emp_no'] . '　' . $w['dept'])) . '</td><th>雇入年月日</th><td>' . h($w['hired_on'] ? kt_wareki((string)$w['hired_on']) : '') . '</td></tr>'
       . '<tr><th>業務</th><td colspan="3">' . h($g['name']) . '（' . h($g['basis']) . '）' . ((int)$a['special'] && isset($g['special']) ? '・' . h($g['special']['label']) . ((int)$a['keep5'] ? '・' . h(KT_KEEP5_LABEL) : '') : '') . '</td></tr>'
       . '<tr><th>物質</th><td>' . h($a['substance']) . '</td><th>作業場所</th><td>' . h($p['name'] ?? '') . '</td></tr>'
       . '<tr><th>従事した期間</th><td colspan="3">' . h($a['start_on'] ? kt_wareki((string)$a['start_on']) : '') . ' 〜 ' . h($a['end_on'] ? kt_wareki((string)$a['end_on']) : '（従事中）') . '</td></tr></table>';
    echo '<div class="scroll"><table><tr><th>実施日</th><th>種類</th><th>医療機関・医師</th><th>検査の項目</th><th>結果</th><th>医師の意見（聴いた日・医師）</th><th>事後措置</th></tr>';
    foreach ($es as $e) echo '<tr><td class="d">' . h($e['done_on']) . '</td><td class="d">' . h(kt_exam_kinds()[$e['kind']] ?? '') . '</td><td>' . h($e['clinic']) . '<br>' . h($e['doctor']) . '</td><td>' . h($e['items']) . '</td><td>' . h(kt_findings()[$e['finding']] ?? '') . ($e['jinpai_kanri'] ? '<br>' . h(kt_jinpai_kanri()[$e['jinpai_kanri']] ?? '') : '') . ($e['finding_detail'] ? '<br>' . nl2br(h($e['finding_detail'])) : '') . '</td><td>' . h($e['opinion']) . ($e['opinion_detail'] ? '<br>' . nl2br(h($e['opinion_detail'])) : '') . '<br>' . h($e['opinion_on']) . ' ' . h($e['opinion_doctor']) . '</td><td>' . nl2br(h($e['measures'])) . '</td></tr>';
    if (!$es) echo '<tr><td colspan="7">健診の記録がありません。</td></tr>';
    echo '</table></div><table><tr><th>次の健診の目安</th><td>' . h($n['next'] ?: '—') . '（' . h($n['note']) . '）</td></tr><tr><th>保存</th><td>' . h($g['keep_basis']) . '</td></tr></table>'
       . '<div class="sign"><div>衛生管理者</div><div>産業医</div></div>'
       . '<p class="foot">この個人票は、台帳に入れた事項を並べた独自の書式です。法令で作成と保存が求められる「' . h($g['form']) . '」の様式の写しではありません。法定の様式の項目は、' . h(kt_laws()[$g['law']]['name']) . 'の様式で確かめてください。次の健診の目安は条文の間隔から出したもので、最終判断は産業医・衛生管理者が行います。</p></div></body></html>';
}
/** 作業環境測定の記録の一覧（作業場所1か所、または全部）。 */
function kt_print_sokutei(int $place_id): void
{
    $ps = $place_id ? array_filter(array(kt_get('places', $place_id))) : kt_all('SELECT * FROM places ORDER BY name');
    if ($place_id && !$ps) { kt_404(); return; }
    kt_print_head('作業環境測定の記録｜' . KT_NAME, 'A4 landscape');
    echo '<div class="sheet"><h1>作業環境測定の記録</h1><div class="meta"><span>' . h(KT_ORG_NAME) . '</span><span>印刷した日 ' . h(kt_wareki(kt_today())) . '</span></div>';
    foreach ($ps as $p) {
        $k = kt_mk((string)$p['kind']); $n = kt_meas_next($p);
        echo '<table><tr><th>単位作業場所</th><td>' . h($p['name']) . '　' . h($p['building']) . '</td><th>種類・物質</th><td>' . h($k['name']) . '・' . h($p['substances']) . '</td><th>間隔・保存</th><td>' . h(kt_months_label((int)$n['months'])) . '以内ごと・' . kt_meas_keep(array('measured_on' => kt_today()), $p)['years'] . '年（' . h($k['basis']) . '）</td></tr></table>';
        echo '<div class="scroll"><table><tr><th>測定日時</th><th>物質</th><th>測定方法</th><th>測定箇所</th><th>測定条件</th><th>測定結果</th><th>測定を実施した者</th><th>評価（日・実施者）</th><th>管理区分</th><th>措置の概要</th></tr>';
        $ms = kt_meas_of((int)$p['id']);
        foreach ($ms as $m) echo '<tr><td class="d">' . h($m['measured_on']) . '<br>' . h($m['measured_time']) . '</td><td>' . h($m['substance']) . '</td><td>' . h(kt_methods()[$m['method']] ?? '') . '</td><td>' . h($m['point']) . '</td><td>' . h($m['conditions']) . '</td><td>' . h($m['result_1']) . ($m['result_2'] ? '<br>' . h($m['result_2']) : '') . '</td><td>' . h($m['measurer']) . '<br>' . h($m['org']) . '</td><td>' . h($m['evaluated_on']) . '<br>' . h($m['evaluator']) . '</td><td>' . h($k['kanri'] ? (kt_kanri()[$m['kanri']] ?? '') : '—') . '</td><td>' . nl2br(h($m['measures'])) . '</td></tr>';
        if (!$ms) echo '<tr><td colspan="10">記録がありません。</td></tr>';
        echo '</table></div>';
    }
    echo '<p class="foot">欄は、各規則が記録を求める事項（有機則 第28条第3項・第28条の2第2項、特化則 第36条第2項・第36条の2第2項 など）に合わせた独自の書式です。管理区分は測定機関の評価をそのまま写しています。測定機関から受け取った結果の書面があれば、あわせて保存してください。</p></div></body></html>';
}
