<?php
/**
 * 論理の試験（画面を開かずに関数を呼ぶ）。  php tests/logic_cli.php
 * データは outputs/test_logic/（毎回作り直す）。間隔・期限・1年以内ごとにできる条件・保存年数・第3管理区分・報告・CSV・MCP を確かめ、
 * 最後に「php tests/logic_cli.php demo」を別に動かして、デモの見本が思ったとおりに出るかを確かめる。
 */
declare(strict_types=1);
error_reporting(E_ALL);
set_error_handler(function (int $no, string $msg, string $file, int $line) { if (str_starts_with($msg, 'Cannot modify header') || str_contains($msg, 'headers already sent')) return true; throw new ErrorException($msg . ' (' . basename($file) . ':' . $line . ')', 0, $no, $file, $line); });
$root = dirname(__DIR__);
$demo = ($argv[1] ?? '') === 'demo';
$dir = $root . '/outputs/test_logic' . ($demo ? '_demo' : '');
if (is_dir($dir)) exec('rm -rf ' . escapeshellarg($dir));
mkdir($dir, 0700, true);
define('KT_DATA_DIR', $dir);
define('KT_PASS', 'x');
define('KT_ORG_NAME', '試験工業');
require $root . '/public/ktokken.php';

$n = 0; $bad = array();
function ok(string $what, $got, $want): void
{
    global $n, $bad; $n++;
    $g = $got === $want;
    echo ($g ? '  OK  ' : '  NG  ') . $what . ': ' . json_encode($got, JSON_UNESCAPED_UNICODE) . ($g ? '' : '（答え ' . json_encode($want, JSON_UNESCAPED_UNICODE) . '）') . "\n";
    if (!$g) $bad[] = $what;
}
$M = fn(int $m, int $d = 0) => date('Y-m-d', strtotime(kt_add_months(kt_today(), $m) . ' ' . ($d >= 0 ? '+' : '') . $d . ' days'));
function fin(): void { global $n, $bad; echo "\n確かめた数: {$n}  違い: " . ($bad ? implode('・', $bad) : 'なし') . "\n"; exit($bad ? 1 : 0); }

if ($demo) {
    echo "■ デモの見本\n";
    require $root . '/demo/demo_seed/seed.php';
    kt_demo_seed_run(kt_db());
    ok('作業員（在籍15人＋退職1人）', count(kt_all('SELECT id FROM workers')), 16);
    ok('在籍している作業員', count(kt_active_workers()), 15);
    ok('作業場所', count(kt_all('SELECT id FROM places')), 5);
    $k3 = kt_k3_places();
    ok('第3管理区分の場所は第2塗装ブース', array_map(fn($x) => $x['p']['name'], $k3), array('第2塗装ブース'));
    ok('第3管理区分で、まだ記録していないことに専門家の意見', in_array('作業環境管理専門家の意見を聴いた日', $k3[0]['todo'], true), true);
    $by = array(); foreach (kt_due_exams(true) as $x) $by[$x['a']['wname'] . '|' . $x['a']['gyomu']] = $x['n'];
    ok('海野（有機・3回第1管理区分・所見なし・印あり）は1年以内ごと', $by['海野 一郎|yuki']['months'], 12);
    ok('海野の条件の目安は ok', $by['海野 一郎|yuki']['relax']['state'], 'ok');
    ok('岬（有機・前回7か月前）は期限切れ', $by['岬 花子|yuki']['lv'], 'over');
    ok('湊（特化・特別管理物質）は緩和の対象外', $by['湊 さくら|tokka']['relax']['state'], 'na');
    ok('湊は期限切れ', $by['湊 さくら|tokka']['lv'], 'over');
    ok('真砂（歯科・健診なし）は記録が無い', $by['真砂 翔|shika']['lv'], 'none');
    ok('藻谷（じん肺・管理二）は1年以内ごと', $by['藻谷 剛|jinpai']['months'], 12);
    ok('藻谷は近い', $by['藻谷 剛|jinpai']['lv'], 'near');
    ok('貝塚（じん肺・管理一）は3年以内ごと', $by['貝塚 修|jinpai']['months'], 36);
    ok('退職した岩瀬は健診の期限に出ない', isset($by['岩瀬 和夫|tokka']), false);
    ok('医師の意見がまだ：汐見と渚', array_map(fn($x) => $x['e']['wname'], kt_due_opinions()), array('汐見 亮', '渚 拓海'));
    $mn = array(); foreach (kt_due_meas(true) as $x) $mn[$x['p']['name']] = $x['n'];
    ok('クロムめっき槽の測定は期限切れ（7か月前）', $mn['クロムめっき槽']['lv'], 'over');
    ok('第1塗装ブースの次の測定は前回の6か月後', $mn['第1塗装ブース']['next'], kt_add_months($M(-4), 6));
    $rp = kt_due_reports();
    ok('報告がまだのまとまりがある', count($rp) >= 3, true);
    $jr = kt_jinpai_report();
    ok('じん肺の年1回の報告が出る', $jr !== null && $jr['people'] === 3, true);
    $ret = kt_one("SELECT e.*, a.gyomu, a.special, a.keep5, a.end_on FROM exams e JOIN assigns a ON a.id = e.assign_id JOIN workers w ON w.id = e.worker_id WHERE w.name = '岩瀬 和夫'");
    ok('岩瀬のクロム酸（めっき）の健診は5年保存', kt_exam_keep($ret, $ret)['years'], 5);
    $ret = kt_one("SELECT e.*, a.gyomu, a.special, a.keep5, a.end_on FROM exams e JOIN assigns a ON a.id = e.assign_id JOIN workers w ON w.id = e.worker_id WHERE w.name = '島田 恵'");
    ok('島田のニッケル化合物の健診は30年保存', kt_exam_keep($ret, $ret)['years'], 30);
    ok('クロムめっき槽の測定は3年保存', kt_meas_keep(array('measured_on' => '2026-01-20'), kt_one("SELECT * FROM places WHERE name = 'クロムめっき槽'"))['years'], 3);
    ok('MCP の due は氏名を返さない', array_key_exists('name', kt_mcp_cmd('due', array())['exams'][0]), false);
    ok('MCP の workers は所見を返さない', array_key_exists('last_finding', kt_mcp_cmd('workers', array())['workers'][0]['assignments'][0]), false);
    ok('MCP の summary に第3管理区分の場所', kt_mcp_cmd('summary', array())['kanri3_places'], array('第2塗装ブース'));
    fin();
}

echo "■ 小さな部品\n";
ok('日付 2026/4/1', kt_date('2026/4/1'), '2026-04-01');
ok('日付 令和8年4月1日', kt_date('令和8年4月1日'), '2026-04-01');
ok('日付 昭和60年4月1日', kt_date('昭和60年4月1日'), '1985-04-01');
ok('日付 全角 ２０２６年４月１日', kt_date('２０２６年４月１日'), '2026-04-01');
ok('日付 無い日 2025-02-30', kt_date('2025-02-30'), '');
ok('和暦 2027-02-28', kt_wareki('2027-02-28'), '令和9年2月28日');
ok('6か月後 2026-04-15', kt_add_months('2026-04-15', 6), '2026-10-15');
ok('6か月後 2026-08-31 → 2027-02-28（月末に寄せる）', kt_add_months('2026-08-31', 6), '2027-02-28');
ok('6か月後 2027-08-31 → 2028-02-29（うるう年）', kt_add_months('2027-08-31', 6), '2028-02-29');
ok('12か月後 2026-12-21', kt_add_months('2026-12-21', 12), '2027-12-21');
ok('36か月後 2024-02-29 → 2027-02-28', kt_add_months('2024-02-29', 36), '2027-02-28');
ok('30年後 2026-12-21', kt_add_months('2026-12-21', 360), '2056-12-21');
ok('マイナス 2026-01-31 の1か月前', kt_add_months('2026-01-31', -1), '2025-12-31');
ok('年齢', kt_age('2000-12-22', '2026-12-21'), 25);

echo "■ 制度の値（条文で確かめた間隔と保存年数）\n";
$G = kt_gyomu();
foreach (array('yuki', 'tokka', 'tokka_past', 'namari', 'alkyl', 'denri', 'sekimen', 'sekimen_past', 'koatsu', 'shika') as $k) ok("{$k} は6月以内ごと", $G[$k]['months'], 6);
ok('じん肺の初めは36か月（管理一）', $G['jinpai']['months'], 36);
ok('リスクアセスメント対象物健診は定期の間隔なし', $G['ra']['months'], 0);
ok('保存年数 有機5・特化5（特別30）・鉛5・四アルキル5・電離30・石綿40・高圧5・じん肺7・歯科5', array($G['yuki']['keep'], $G['tokka']['keep'], $G['tokka']['keep_special'], $G['namari']['keep'], $G['alkyl']['keep'], $G['denri']['keep'], $G['sekimen']['keep'], $G['koatsu']['keep'], $G['jinpai']['keep'], $G['shika']['keep']), array(5, 5, 30, 5, 5, 30, 40, 5, 7, 5));
ok('緩和の型 有機・特化・鉛は env3・四アルキル鉛は exam3', array($G['yuki']['relax'], $G['tokka']['relax'], $G['namari']['relax'], $G['alkyl']['relax'], $G['denri']['relax']), array('env3', 'env3', 'env3', 'exam3', ''));
$K = kt_measure_kinds();
ok('測定の間隔 有機6・特化6・鉛12・石綿6・粉じん6・電離1', array_map(fn($x) => $x['months'], array_values($K)), array(6, 6, 12, 6, 6, 1));
ok('測定の保存 有機3・特化3・鉛3・石綿40・粉じん7・電離5', array_map(fn($x) => $x['keep'], array_values($K)), array(3, 3, 3, 40, 7, 5));

echo "■ 入力欄の読み取り\n";
[$v, $e] = kt_read(kt_spec('worker'), array('name' => '試験 太郎', 'birth' => '昭和60年4月1日', 'sex' => 'でたらめ'));
ok('生年月日を揃える', $v['birth'], '1985-04-01');
ok('選ぶ欄にない値は空', $v['sex'], '');
ok('エラーなし', $e, '');
[, $e] = kt_read(kt_spec('assign'), array('gyomu' => '', 'start_on' => '2026-01-01'));
ok('業務は必須', $e, '業務を選んでください。');
[, $e] = kt_read(kt_spec('exam'), array('assign_id' => '1', 'done_on' => '去年'));
ok('読めない日付はエラー', $e, '実施日は 2026-04-01 のように入れてください。');

echo "■ 健診の期限\n";
$w = kt_insert('workers', array('name' => '試験 一郎', 'kana' => '', 'emp_no' => 'T1', 'sex' => '', 'birth' => '1980-01-01', 'dept' => '試験課', 'hired_on' => '2010-04-01', 'left_on' => '', 'note' => ''));
$p = kt_insert('places', array('name' => '試験ブース', 'building' => '', 'kind' => 'yuki', 'substances' => 'トルエン', 'dept' => '', 'special' => 0, 'note' => ''));
$asg = fn(array $v) => kt_insert('assigns', $v + array('worker_id' => $w, 'substance' => '', 'place_id' => null, 'start_on' => '2010-04-01', 'end_on' => '', 'special' => 0, 'method_same' => 0, 'relax' => 0, 'note' => ''));
$exm = fn(int $a, string $on, string $f = 'nashi', array $v = array()) => kt_insert('exams', $v + array('worker_id' => $w, 'assign_id' => $a, 'kind' => 'teiki', 'done_on' => $on, 'finding' => $f, 'reported_on' => '', 'opinion_on' => '', 'jinpai_kanri' => ''));
$meas = fn(string $on, string $k, int $pid = 0) => kt_insert('meas', array('place_id' => $pid ?: $p, 'measured_on' => $on, 'kanri' => $k));
$A = fn(int $id) => kt_get('assigns', $id);
$a1 = $asg(array('gyomu' => 'yuki', 'place_id' => $p));
$r = kt_exam_next($A($a1));
ok('健診の記録が無いと none・期限は従事した日', array($r['lv'], $r['next']), array('none', '2010-04-01'));
$exm($a1, '2026-03-10');
ok('有機：前回の6か月後', kt_exam_next($A($a1))['next'], '2026-09-10');
$exm($a1, '2026-03-01', 'nashi', array('kind' => 'tsuika'));
ok('追加の項目の健診は起点にしない', kt_exam_next($A($a1))['next'], '2026-09-10');
kt_exec('DELETE FROM exams WHERE assign_id = ?', array($a1));
$exm($a1, $M(-16)); $exm($a1, $M(-10)); $exm($a1, $M(-4));
$meas($M(-17), '1'); $meas($M(-11), '1'); $meas($M(-5), '1');
kt_update('assigns', $a1, array('relax' => 1));
$r = kt_exam_next($A($a1));
ok('作業方法の印が無いと条件を満たさない（ng）', $r['relax']['state'], 'ng');
ok('条件を満たさないので6月のまま', $r['months'], 6);
kt_update('assigns', $a1, array('method_same' => 1));
$r = kt_exam_next($A($a1));
ok('3回第1・3回所見なし・印あり → ok', $r['relax']['state'], 'ok');
ok('1年以内ごとで運用 → 12か月', array($r['months'], $r['next']), array(12, kt_add_months($M(-4), 12)));
kt_update('assigns', $a1, array('relax' => 0));
ok('条件を満たしても印（運用する）が無ければ6月', kt_exam_next($A($a1))['months'], 6);
kt_update('assigns', $a1, array('relax' => 1));
$meas($M(-1), '2');
ok('直近の評価が第2管理区分になると ng', kt_exam_next($A($a1))['relax']['state'], 'ng');
kt_exec("UPDATE meas SET kanri = '1' WHERE measured_on = ?", array($M(-1)));
$exm($a1, $M(-1), 'ari');
ok('直近の健診で所見ありになると ng', kt_exam_next($A($a1))['relax']['state'], 'ng');
$a2 = $asg(array('gyomu' => 'yuki'));
foreach (array(-16, -10, -4) as $m) $exm($a2, $M($m));
kt_update('assigns', $a2, array('relax' => 1, 'method_same' => 1));
ok('作業場所が結び付いていないと env3 は ng', kt_exam_next($A($a2))['relax']['state'], 'ng');
$a3 = $asg(array('gyomu' => 'alkyl', 'method_same' => 1, 'relax' => 1));
foreach (array(-16, -10, -4) as $m) $exm($a3, $M($m));
ok('四アルキル鉛は作業環境の条件なしで ok（exam3）', kt_exam_next($A($a3))['relax']['state'], 'ok');
$a4 = $asg(array('gyomu' => 'tokka', 'special' => 1, 'place_id' => $p, 'method_same' => 1, 'relax' => 1));
foreach (array(-16, -10, -4) as $m) $exm($a4, $M($m));
ok('特化・特別管理物質は緩和の対象外（na）で6月', array(kt_exam_next($A($a4))['relax']['state'], kt_exam_next($A($a4))['months']), array('na', 6));
$a4c = $asg(array('gyomu' => 'tokka', 'special' => 1, 'keep5' => 1, 'place_id' => $p, 'method_same' => 1, 'relax' => 1));
foreach (array(-16, -10, -4) as $m) $exm($a4c, $M($m));
ok('クロム酸等（保存5年の印）も緩和の対象外で6月', array(kt_exam_next($A($a4c))['relax']['state'], kt_exam_next($A($a4c))['months']), array('na', 6));
$a5 = $asg(array('gyomu' => 'namari', 'special' => 1));
$exm($a5, '2026-01-20');
ok('鉛・印（令別表第四第17号など）は1年以内ごと', kt_exam_next($A($a5))['next'], '2027-01-20');
$a6 = $asg(array('gyomu' => 'jinpai'));
$exm($a6, '2026-01-20', 'nashi', array('jinpai_kanri' => '1'));
ok('じん肺 管理一は3年以内ごと', kt_exam_next($A($a6))['next'], '2029-01-20');
$exm($a6, '2026-02-20', 'ari', array('jinpai_kanri' => '3', 'kind' => 'teikigai'));
ok('じん肺 管理三は1年以内ごと（定期外の健診も起点）', kt_exam_next($A($a6))['next'], '2027-02-20');
$exm($a6, '2026-03-20', 'ari', array('jinpai_kanri' => '4', 'kind' => 'teikigai'));
ok('じん肺 管理四は定期の間隔を出さない', kt_exam_next($A($a6))['next'], '');
$a7 = $asg(array('gyomu' => 'ra'));
$exm($a7, '2026-01-20');
ok('リスクアセスメント対象物健診は期限を出さない', kt_exam_next($A($a7))['next'], '');
$a8 = $asg(array('gyomu' => 'shika', 'end_on' => '2025-01-01'));
ok('従事が終わった業務は期限の一覧に出ない', in_array($a8, array_map(fn($x) => (int)$x['a']['id'], kt_due_exams(true)), true), false);

echo "■ 保存年数\n";
$e = array('done_on' => '2026-01-20');
ok('有機 5年', kt_exam_keep($e, $A($a1))['until'], '2031-01-20');
ok('特化・特別管理物質 30年', kt_exam_keep($e, $A($a4))['until'], '2056-01-20');
ok('特化・クロム酸等で鉱石からの製造でない 5年', kt_exam_keep($e, $A($a4c))['until'], '2031-01-20');
ok('じん肺 7年', kt_exam_keep($e, $A($a6))['until'], '2033-01-20');
$a9 = $asg(array('gyomu' => 'sekimen', 'end_on' => '2026-03-31'));
ok('石綿 従事しなくなった日から40年', kt_exam_keep($e, $A($a9))['until'], '2066-03-31');
$a10 = $asg(array('gyomu' => 'sekimen'));
ok('石綿 従事中は日付を出さない', kt_exam_keep($e, $A($a10))['until'], '');
$a11 = $asg(array('gyomu' => 'denri'));
ok('電離 30年', kt_exam_keep($e, $A($a11))['years'], 30);
ok('測定 有機 3年', kt_meas_keep(array('measured_on' => '2026-01-20'), kt_get('places', $p))['until'], '2029-01-20');
$pt = kt_insert('places', array('name' => '30年の物', 'kind' => 'tokka', 'special' => 1, 'building' => '', 'substances' => '', 'dept' => '', 'note' => ''));
ok('測定 特化・30年保存の物', kt_meas_keep(array('measured_on' => '2026-01-20'), kt_get('places', $pt))['until'], '2056-01-20');

echo "■ 次回の予定日\n";
$ap = $asg(array('gyomu' => 'yuki')); $exm($ap, '2026-06-20'); $ep = (int)kt_one('SELECT id FROM exams WHERE assign_id = ?', array($ap))['id'];
$np = function (string $d) use ($ap, $ep, $A) { kt_update('exams', $ep, array('next_on' => $d)); return kt_exam_next($A($ap)); };
ok('予定日が空なら6か月後', $np('')['next'], '2026-12-20');
ok('目安より早い予定日はその日が期限', $np('2026-11-10')['next'], '2026-11-10');
ok('目安の当日の予定日', $np('2026-12-20')['next'], '2026-12-20');
ok('目安を過ぎる予定日は使わない', $np('2027-01-15')['next'], '2026-12-20');
ok('使わなかったことを書く', strpos($np('2027-01-15')['note'], '2027-01-15') !== false, true);
ok('実施日より前の予定日は使わない', $np('2026-05-01')['next'], '2026-12-20');
$ar = $asg(array('gyomu' => 'ra')); $exm($ar, '2026-01-20'); kt_exec('UPDATE exams SET next_on = ? WHERE assign_id = ?', array('2026-10-01', $ar));
ok('間隔の決まりが無い業務も、入れた予定日は出す', kt_exam_next($A($ar))['next'], '2026-10-01');

echo "■ 作業環境測定の期限\n";
$pn = kt_insert('places', array('name' => '鉛の場所', 'kind' => 'namari', 'special' => 0, 'building' => '', 'substances' => '', 'dept' => '', 'note' => ''));
ok('記録が無いと none', kt_meas_next(kt_get('places', $pn))['lv'], 'none');
$meas('2026-02-10', '1', $pn);
ok('鉛は1年以内ごと', kt_meas_next(kt_get('places', $pn))['next'], '2027-02-10');
kt_exec('UPDATE meas SET next_on = ? WHERE place_id = ?', array('2026-12-01', $pn));
ok('測定も早い予定日が期限', kt_meas_next(kt_get('places', $pn))['next'], '2026-12-01');
kt_exec('UPDATE meas SET next_on = ? WHERE place_id = ?', array('2027-03-01', $pn));
ok('測定も目安を過ぎる予定日は使わない', kt_meas_next(kt_get('places', $pn))['next'], '2027-02-10');
kt_exec("UPDATE meas SET next_on = '' WHERE place_id = ?", array($pn));
$pd = kt_insert('places', array('name' => '管理区域', 'kind' => 'denri', 'special' => 0, 'building' => '', 'substances' => '', 'dept' => '', 'note' => ''));
$meas('2026-02-10', '', $pd);
ok('放射線は1月以内ごと', kt_meas_next(kt_get('places', $pd))['next'], '2026-03-10');
kt_update('places', $pd, array('special' => 1));
ok('放射線・固定の装置などの印で6月以内ごと', kt_meas_next(kt_get('places', $pd))['next'], '2026-08-10');

echo "■ 第3管理区分\n";
$pk = kt_insert('places', array('name' => '第3の場所', 'kind' => 'tokka', 'special' => 0, 'building' => '', 'substances' => '', 'dept' => '', 'note' => ''));
$mk = $meas('2026-06-01', '3', $pk);
$x = array_values(array_filter(kt_k3_places(), fn($x) => (int)$x['p']['id'] === $pk))[0];
ok('措置の記録が無いと、点検・周知・専門家・効果の測定がまだ', $x['todo'], array('点検と改善の措置をした日', '評価の記録と措置を労働者に周知した日', '作業環境管理専門家の意見を聴いた日', '改善の効果を確かめる測定と評価の日'));
kt_insert('k3', array('meas_id' => $mk, 'kaizen_on' => '2026-06-05', 'shuchi_on' => '2026-06-06', 'expert_on' => '2026-06-20', 'expert_view' => '困難', 'sampling_on' => '2026-07-01', 'fit_on' => '2026-07-02'));
$x = array_values(array_filter(kt_k3_places(), fn($x) => (int)$x['p']['id'] === $pk))[0];
ok('専門家が困難と判断 → 保護具着用管理責任者と周知がまだ', $x['todo'], array('改善の効果を確かめる測定と評価の日', '保護具着用管理責任者', '専門家の意見・措置・評価を周知した日'));
ok('次の保護具を選ぶための測定は6月後', $x['sampling_next'], '2027-01-01');
ok('次の装着の確認は1年後', $x['fit_next'], '2027-07-02');
$ps = kt_insert('places', array('name' => '石綿の場所', 'kind' => 'sekimen', 'special' => 0, 'building' => '', 'substances' => '', 'dept' => '', 'note' => ''));
$meas('2026-06-01', '3', $ps);
$x = array_values(array_filter(kt_k3_places(), fn($x) => (int)$x['p']['id'] === $ps))[0];
ok('石綿は点検・改善と周知まで（専門家の条文なし）', $x['todo'], array('点検と改善の措置をした日', '評価の記録と措置を労働者に周知した日'));
$meas('2026-12-01', '2', $pk);
ok('新しい評価が第2管理区分になると第3の一覧から外れる', count(array_filter(kt_k3_places(), fn($x) => (int)$x['p']['id'] === $pk)), 0);

echo "■ 医師の意見と報告\n";
$ao = $asg(array('gyomu' => 'koatsu'));
$eo = $exm($ao, '2026-11-15', 'ari');
$op = array_values(array_filter(kt_due_opinions(), fn($x) => (int)$x['e']['id'] === $eo));
ok('所見ありで意見がまだ → 期限は3月後', $op[0]['due'] ?? '', '2027-02-15');
kt_update('exams', $eo, array('opinion_on' => '2026-12-01'));
ok('意見を聴いた日を入れると消える', count(array_filter(kt_due_opinions(), fn($x) => (int)$x['e']['id'] === $eo)), 0);
$rp = kt_due_reports();
ok('報告がまだのまとまり（高気圧 2026-11）', count(array_filter($rp, fn($r) => $r['gyomu'] === 'koatsu' && $r['month'] === '2026-11')), 1);
ok('リスクアセスメント対象物健診は報告の一覧に出ない', count(array_filter($rp, fn($r) => $r['gyomu'] === 'ra')), 0);
$jr = kt_jinpai_report();
$y = (int)date('Y'); $yy = date('m-d') <= '02-' . date('t', mktime(0, 0, 0, 2, 1, $y)) ? $y - 1 : $y;
ok('じん肺の報告の年と期限（翌年2月末日）', array($jr['year'] ?? null, $jr['due'] ?? null), array($yy, sprintf('%04d-02-%02d', $yy + 1, (int)date('t', mktime(0, 0, 0, 2, 1, $yy + 1)))));

echo "■ CSV\n";
[$ws, $notes] = kt_parse_worker_csv("\xEF\xBB\xBF社員番号,氏名,フリガナ,性別,生年月日,所属,雇入年月日\nT1,試験 一郎,シケン イチロウ,男,昭和55年1月1日,試験課,2010/4/1\nT2,試験 二郎,,女,だめ,試験課,\n,,,,,,\n");
ok('2行読む', count($ws), 2);
ok('日付を揃える', $ws[0]['birth'], '1980-01-01');
ok('読めない日付は注意', $notes[0] ?? '', '3行目：「だめ」を日付として読めませんでした（空にしました）');
ok('取り込み（社員番号が同じ人は上書き）', kt_import_workers($ws), array(1, 1));
[$ws] = kt_parse_worker_csv(mb_convert_encoding("氏名,所属\n試験 三郎,試験課\n", 'SJIS-win', 'UTF-8'));
ok('Shift_JIS も読める', $ws[0]['name'] ?? '', '試験 三郎');
$kk = "\xEF\xBB\xBF製品名,メーカー,用途,事業場,保管場所,使用部署,年間使用量,単位,SDS作成日,SDS改訂日,SDSを受け取った日,SDSのPDF,成分,CAS,含有率,照合,照合の結果\n"
    . "見本シンナー,見本化学,希釈,本社,倉庫,塗装課,100,L,2024-01-01,,,あり,トルエン,108-88-3,50〜60%,1,一覧に載っている\n"
    . "見本シンナー,見本化学,希釈,本社,倉庫,塗装課,100,L,2024-01-01,,,あり,キシレン,1330-20-7,30〜40%,1,一覧に載っている\n"
    . "見本塗料,見本化学,塗装,本社,倉庫,組立課,50,kg,2024-01-01,,,あり,トルエン,108-88-3,10%,1,一覧に載っている\n";
ok('化学物質管理台帳の CSV から物質を取り込む', kt_import_substances($kk)[0], 2);
$t = kt_one("SELECT * FROM substances WHERE name = 'トルエン'");
ok('製品名と部署をまとめる', array($t['products'], $t['dept'], $t['cas']), array('見本シンナー、見本塗料', '塗装課、組立課', '108-88-3'));
ok('「物質名」の CSV も読める', kt_import_substances("物質名,CAS\n弗化水素,7664-39-3\n")[0], 1);
ok('見出しが無いと失敗', kt_import_substances("名前\nx\n")[0], -1);

echo "■ MCP（既定は氏名・所見を返さない）\n";
$d = kt_mcp_cmd('due', array());
ok('due の健診に氏名が無い', array_key_exists('name', $d['exams'][0]), false);
ok('due の健診に作業員ID', is_int($d['exams'][0]['worker_id']), true);
$wk = kt_mcp_cmd('workers', array());
$all = json_encode($wk, JSON_UNESCAPED_UNICODE);
ok('workers に氏名が出ない', str_contains($all, '試験 一郎'), false);
ok('workers に所見が出ない', str_contains($all, 'last_finding'), false);
ok('summary に所見の件数（業務ごと）', isset(kt_mcp_cmd('summary', array())['findings_last_year_by_gyomu']['高気圧業務（高圧室内業務・潜水業務）']['所見あり']), true);
ok('知らない cmd は 400', kt_mcp_cmd('delete', array())['_code'] ?? 0, 400);

passthru(PHP_BINARY . ' ' . escapeshellarg(__FILE__) . ' demo', $rc);
if ($rc !== 0) $bad[] = 'デモの見本';
fin();
