<?php
/**
 * Kurage 特殊健診・作業環境測定台帳（ktokken）
 *
 * 化学物質などを扱う事業場の衛生管理者・化学物質管理者が、作業員ごとの「特殊健康診断が要る業務への従事」、健康診断の記録（医師の意見・事後措置）、
 * 作業環境測定（管理区分・第3管理区分の措置）、個人ばく露測定を台帳にし、次の期限・報告・保存期間の目安を一覧にする。印刷と CSV、AI（MCP）の窓口。
 * 期限と条件は条文で確かめた間隔から出した目安で、最終判断は産業医・衛生管理者が行う。測定値の判定（濃度基準値を超えたかなど）はしない。
 *
 *   ?p=            ホーム            ?p=workers   作業員        ?p=worker&id=   作業員（従事・健診・ばく露）
 *   ?p=places      作業場所と測定     ?p=place&id= 作業場所（測定・第3管理区分の措置）
 *   ?p=exposures   個人ばく露測定     ?p=due       期限の一覧    ?p=reports      結果の報告     ?p=substances  物質（化学物質管理台帳の CSV）
 *   ?p=print&f=    印刷（個人票・測定の記録）  ?p=rules  決まりと出どころ
 *
 * 置くもの: ktokken.php / ktokken_seido.php / ktokken_print.php / ktokken-mascot.png / ktokken_config.php
 * データ : ktokken_data/（SQLite。初回に .htaccess で外から読めないようにする）
 * 必要  : PHP 8.1 以上・PDO SQLite・mbstring
 *
 * MIT License / (c) 株式会社エクスブリッジ
 */
declare(strict_types=1);
date_default_timezone_set('Asia/Tokyo');
require __DIR__ . '/ktokken_seido.php';
require __DIR__ . '/ktokken_print.php';
define('KT_HOME', PHP_SAPI === 'cli' && !getenv('KT_WEB_TEST') ? __DIR__ : dirname((string)($_SERVER['SCRIPT_FILENAME'] ?? __FILE__)));
if (is_file(KT_HOME . '/ktokken_config.php')) require KT_HOME . '/ktokken_config.php';
function kt_def(string $k, $v): void { if (!defined($k)) define($k, $v); }
kt_def('KT_ORG_NAME', '株式会社サンプル');   // 画面と印刷に出す事業場の名前
kt_def('KT_PASS', '');                        // 入る合言葉（空のままでは入れない。デモを除く）
kt_def('KT_DATA_DIR', KT_HOME . '/ktokken_data');
kt_def('KT_DEMO', false);                     // デモ（訪問者ごとに別のデータを作り、2日で消す）
kt_def('KT_API_TOKEN', '');                   // AI（MCP）の窓口の合言葉（空なら窓口は閉じている）
kt_def('KT_MCP_NAMES', false);                // AI の窓口で氏名・社員番号を返すか（既定は返さない）
kt_def('KT_MCP_FINDINGS', false);             // AI の窓口で一人ひとりの所見・医師の意見を返すか（既定は返さない。件数だけ）
kt_def('KT_BRAND_COLOR', '#0f766e');
const KT_NAME = 'Kurage 特殊健診・作業環境測定台帳';

/* ================= 共通 ================= */
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function kt_self(): string { return strtok((string)($_SERVER['REQUEST_URI'] ?? '/ktokken.php'), '?'); }
function kt_u(string $p = '', array $q = array()): string { $q = ($p !== '' ? array('p' => $p) : array()) + $q; return kt_self() . ($q ? '?' . http_build_query($q) : ''); }
function kt_https(): bool { return isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'; }
function kt_now(): string { return date('Y-m-d H:i:s'); }
function kt_today(): string { return date('Y-m-d'); }
/** 日付の入力を Y-m-d にする（2026-04-01・2026/4/1・2026年4月1日・令和8年4月1日・平成・昭和・20260401）。読めなければ ''。 */
function kt_date(string $s): string
{
    $s = trim(mb_convert_kana($s, 'as', 'UTF-8'));
    if ($s === '') return '';
    $era = array('令和' => 2018, 'R' => 2018, '平成' => 1988, 'H' => 1988, '昭和' => 1925, 'S' => 1925);
    if (preg_match('/^(令和|平成|昭和|R|H|S)\s*(\d{1,2}|元)\s*[年.\/-]\s*(\d{1,2})\s*[月.\/-]\s*(\d{1,2})/u', $s, $m)) { $y = ($m[2] === '元' ? 1 : (int)$m[2]) + $era[$m[1]]; $mo = (int)$m[3]; $d = (int)$m[4]; }
    elseif (preg_match('/^(\d{4})\s*[年.\/-]\s*(\d{1,2})\s*[月.\/-]\s*(\d{1,2})/u', $s, $m)) { $y = (int)$m[1]; $mo = (int)$m[2]; $d = (int)$m[3]; }
    elseif (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $s, $m)) { $y = (int)$m[1]; $mo = (int)$m[2]; $d = (int)$m[3]; }
    else return '';
    return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : '';
}
function kt_wareki(string $ymd): string
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $ymd, $m)) return $ymd;
    $y = (int)$m[1]; $md = (int)$m[2] . '月' . (int)$m[3] . '日';
    if ($ymd >= '2019-05-01') return '令和' . ($y - 2018 === 1 ? '元' : $y - 2018) . '年' . $md;
    if ($ymd >= '1989-01-08') return '平成' . ($y - 1988 === 1 ? '元' : $y - 1988) . '年' . $md;
    return '昭和' . ($y - 1925) . '年' . $md;
}
function kt_days(string $from, string $to): int { return (int)round((strtotime($to . ' 12:00') - strtotime($from . ' 12:00')) / 86400); }
/** 月を足す（「6月以内ごと」の次の期限の目安）。足した先の月に同じ日が無ければ、その月の最後の日にする。 */
function kt_add_months(string $ymd, int $months): string
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $ymd, $m)) return '';
    $t = (int)$m[2] - 1 + $months; $y = (int)$m[1] + intdiv($t, 12); $t %= 12; if ($t < 0) { $t += 12; $y--; }
    $mo = $t + 1; $d = min((int)$m[3], (int)date('t', mktime(0, 0, 0, $mo, 1, $y)));
    return sprintf('%04d-%02d-%02d', $y, $mo, $d);
}
function kt_age(string $birth, string $on = ''): ?int
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $birth)) return null;
    $on = $on ?: kt_today(); $a = (int)substr($on, 0, 4) - (int)substr($birth, 0, 4);
    if (substr($on, 5) < substr($birth, 5)) $a--;
    return $a;
}
function kt_months_label(int $m): string { return $m % 12 === 0 ? ($m / 12) . '年' : $m . 'か月'; }

/* ================= 入力欄の決まり ================= */
/** k=列 l=見出し t=text|date|select|textarea|check|place|assign|sub o=選ぶ欄 ph=例 w=幅（1=全幅・2=半分・3=3分の1） req=必須 help=説明 */
function kt_spec(string $t): array
{
    $gy = array('' => '（選ぶ）'); foreach (kt_gyomu() as $k => $g) $gy[$k] = $g['name'];
    $mk = array('' => '（選ぶ）'); foreach (kt_measure_kinds() as $k => $g) $mk[$k] = $g['name'];
    $S = array(
        'worker' => array(
            array('k' => 'name', 'l' => '氏名', 'req' => 1, 'w' => 3), array('k' => 'kana', 'l' => 'フリガナ', 'w' => 3), array('k' => 'emp_no', 'l' => '社員番号', 'w' => 3),
            array('k' => 'sex', 'l' => '性別', 't' => 'select', 'o' => kt_sexes(), 'w' => 3), array('k' => 'birth', 'l' => '生年月日', 't' => 'date', 'ph' => '例：1985-04-01・昭和60年4月1日', 'w' => 3), array('k' => 'dept', 'l' => '所属', 'ph' => '例：塗装課', 'w' => 3),
            array('k' => 'hired_on', 'l' => '雇入年月日', 't' => 'date', 'w' => 3), array('k' => 'left_on', 'l' => '退職した日', 't' => 'date', 'w' => 3), array('k' => 'note', 'l' => 'メモ', 'w' => 3),
        ),
        'assign' => array(
            array('k' => 'gyomu', 'l' => '業務', 't' => 'select', 'o' => $gy, 'req' => 1, 'w' => 2), array('k' => 'substance', 'l' => '物質（取り扱う物）', 't' => 'sub', 'ph' => '例：トルエン・キシレン', 'w' => 2),
            array('k' => 'place_id', 'l' => '作業場所（単位作業場所）', 't' => 'place', 'w' => 3, 'help' => '1年以内ごとにできる条件の目安で、この場所の作業環境測定の結果を見ます'), array('k' => 'start_on', 'l' => '従事した日（始め）', 't' => 'date', 'req' => 1, 'w' => 3), array('k' => 'end_on', 'l' => '従事しなくなった日', 't' => 'date', 'w' => 3),
            array('k' => 'special', 'l' => '（業務ごとの印）', 't' => 'check', 'w' => 1),
            array('k' => 'keep5', 'l' => KT_KEEP5_LABEL, 't' => 'check', 'w' => 1, 'help' => '特化則 第40条第2項。付けると個人票の保存は5年で数えます。頻度の緩和の対象外であることは変わりません'),
            array('k' => 'method_same', 'l' => '直近の健診のあと、作業方法を変えていない（軽微なものを除く）', 't' => 'check', 'w' => 1),
            array('k' => 'relax', 'l' => '1年以内ごとに1回で運用する（条件を確かめたうえで）', 't' => 'check', 'w' => 1, 'help' => '印を付けても、条件を満たす目安が出ないときは6月以内ごとで数えます'),
            array('k' => 'note', 'l' => 'メモ', 'w' => 1),
        ),
        'exam' => array(
            array('k' => 'assign_id', 'l' => '業務', 't' => 'assign', 'req' => 1, 'w' => 2), array('k' => 'kind', 'l' => '健診の種類', 't' => 'select', 'o' => kt_exam_kinds(), 'w' => 2),
            array('k' => 'done_on', 'l' => '実施日', 't' => 'date', 'req' => 1, 'w' => 3), array('k' => 'clinic', 'l' => '医療機関', 'w' => 3), array('k' => 'doctor', 'l' => '健診をした医師', 'w' => 3),
            array('k' => 'items', 'l' => '検査の項目（メモ）', 'ph' => '例：尿中代謝物・肝機能・貧血', 'w' => 1),
            array('k' => 'finding', 'l' => '結果（所見の有無）', 't' => 'select', 'o' => kt_findings(), 'w' => 3), array('k' => 'jinpai_kanri', 'l' => 'じん肺管理区分（じん肺健診のとき）', 't' => 'select', 'o' => kt_jinpai_kanri(), 'w' => 3), array('k' => 'next_on', 'l' => '次回の予定日', 't' => 'date', 'w' => 3, 'help' => '間隔の目安より早い日を入れると、その日を次の期限にします。空なら台帳が目安を出します'),
            array('k' => 'finding_detail', 'l' => '所見の内容', 't' => 'textarea', 'w' => 1),
            array('k' => 'opinion', 'l' => '医師の意見', 't' => 'select', 'o' => kt_opinions(), 'w' => 3), array('k' => 'opinion_on', 'l' => '意見を聴いた日', 't' => 'date', 'w' => 3), array('k' => 'opinion_doctor', 'l' => '意見を述べた医師', 'w' => 3),
            array('k' => 'opinion_detail', 'l' => '医師の意見の内容', 't' => 'textarea', 'w' => 2), array('k' => 'measures', 'l' => '事後措置（就業場所の変更・作業の転換・時間の短縮など）', 't' => 'textarea', 'w' => 2),
            array('k' => 'notified_on', 'l' => '本人に結果を知らせた日', 't' => 'date', 'w' => 3), array('k' => 'reported_on', 'l' => '労働基準監督署へ報告した日', 't' => 'date', 'w' => 3), array('k' => 'note', 'l' => 'メモ', 'w' => 3),
        ),
        'place' => array(
            array('k' => 'name', 'l' => '単位作業場所の名前', 'req' => 1, 'ph' => '例：第1塗装ブース', 'w' => 2), array('k' => 'building', 'l' => '建屋・場所', 'w' => 2),
            array('k' => 'kind', 'l' => '測定の種類', 't' => 'select', 'o' => $mk, 'req' => 1, 'w' => 3), array('k' => 'substances', 'l' => '測定する物質', 't' => 'sub', 'ph' => '例：トルエン、キシレン', 'w' => 3), array('k' => 'dept', 'l' => '使う部署', 'w' => 3),
            array('k' => 'special', 'l' => '（種類ごとの印）', 't' => 'check', 'w' => 1),
            array('k' => 'note', 'l' => 'メモ', 'w' => 1),
        ),
        'meas' => array(
            array('k' => 'measured_on', 'l' => '測定日', 't' => 'date', 'req' => 1, 'w' => 3), array('k' => 'measured_time', 'l' => '測定の時刻', 'ph' => '例：10:00〜14:30', 'w' => 3), array('k' => 'substance', 'l' => '物質', 't' => 'sub', 'w' => 3),
            array('k' => 'org', 'l' => '測定した機関（作業環境測定機関）', 'w' => 2), array('k' => 'measurer', 'l' => '測定を実施した者の氏名', 'w' => 2),
            array('k' => 'method', 'l' => '測定の方法', 't' => 'select', 'o' => kt_methods(), 'w' => 3), array('k' => 'point', 'l' => '測定箇所', 'w' => 3), array('k' => 'conditions', 'l' => '測定条件', 'w' => 3),
            array('k' => 'result_1', 'l' => 'A測定（C測定）の結果', 'ph' => '例：第1評価値 12 ppm・第2評価値 8 ppm', 'w' => 2), array('k' => 'result_2', 'l' => 'B測定（D測定）の結果', 'ph' => '例：15 ppm', 'w' => 2),
            array('k' => 'kanri', 'l' => '管理区分（評価の結果）', 't' => 'select', 'o' => kt_kanri(), 'w' => 3), array('k' => 'evaluated_on', 'l' => '評価した日', 't' => 'date', 'w' => 3), array('k' => 'evaluator', 'l' => '評価を実施した者の氏名', 'w' => 3),
            array('k' => 'measures', 'l' => '結果に基づいて講じた措置の概要', 't' => 'textarea', 'w' => 2), array('k' => 'next_on', 'l' => '次回の予定日', 't' => 'date', 'w' => 3, 'help' => '間隔の目安より早い日を入れると、その日を次の期限にします。空なら台帳が目安を出します'), array('k' => 'note', 'l' => 'メモ', 'w' => 3),
        ),
        'k3' => array(
            array('k' => 'kaizen_on', 'l' => kt_k3_steps()['kaizen_on']['label'], 't' => 'date', 'w' => 3), array('k' => 'kaizen', 'l' => '点検の結果と改善の内容', 't' => 'textarea', 'w' => 2), array('k' => 'shuchi_on', 'l' => kt_k3_steps()['shuchi_on']['label'], 't' => 'date', 'w' => 3),
            array('k' => 'expert_on', 'l' => kt_k3_steps()['expert_on']['label'], 't' => 'date', 'w' => 3), array('k' => 'expert_name', 'l' => '作業環境管理専門家（氏名・所属）', 'w' => 3), array('k' => 'expert_view', 'l' => '専門家の判断', 't' => 'select', 'o' => array('' => '', '可能' => '第1・第2管理区分にできる', '困難' => '第1・第2管理区分にするのは困難'), 'w' => 3),
            array('k' => 'expert_summary', 'l' => '専門家の意見の概要と、それを受けた措置', 't' => 'textarea', 'w' => 1),
            array('k' => 'remeasure_on', 'l' => kt_k3_steps()['remeasure_on']['label'], 't' => 'date', 'w' => 3), array('k' => 'remeasure_kanri', 'l' => 'その評価の管理区分', 't' => 'select', 'o' => kt_kanri(), 'w' => 3), array('k' => 'manager', 'l' => kt_k3_steps()['manager']['label'], 'w' => 3),
            array('k' => 'sampling_on', 'l' => kt_k3_steps()['sampling_on']['label'], 't' => 'date', 'w' => 3), array('k' => 'ppe', 'l' => '使わせた呼吸用保護具の概要', 'w' => 3), array('k' => 'fit_on', 'l' => kt_k3_steps()['fit_on']['label'], 't' => 'date', 'w' => 3),
            array('k' => 'shuchi2_on', 'l' => kt_k3_steps()['shuchi2_on']['label'], 't' => 'date', 'w' => 3), array('k' => 'closed_on', 'l' => '第1・第2管理区分になった日（措置を終えた日）', 't' => 'date', 'w' => 3), array('k' => 'note', 'l' => 'メモ', 'w' => 3),
        ),
        'exposure' => array(
            array('k' => 'worker_id', 'l' => '測定した人', 't' => 'worker', 'req' => 1, 'w' => 3), array('k' => 'place_id', 'l' => '作業場所', 't' => 'place', 'w' => 3), array('k' => 'measured_on', 'l' => '測定日', 't' => 'date', 'req' => 1, 'w' => 3),
            array('k' => 'substance', 'l' => '物質', 't' => 'sub', 'req' => 1, 'w' => 3), array('k' => 'sampling', 'l' => '測った時間の区分', 't' => 'select', 'o' => kt_sampling(), 'w' => 3), array('k' => 'org', 'l' => '測定した機関・実施者', 'w' => 3),
            array('k' => 'value', 'l' => '測定の結果（書いてあるとおり）', 'ph' => '例：8時間TWA 6.2 ppm', 'w' => 2), array('k' => 'standard', 'l' => '濃度基準値（記録として。告示の値を写す）', 'ph' => '例：20 ppm（8時間）', 'w' => 2),
            array('k' => 'work', 'l' => '作業の内容', 'w' => 2), array('k' => 'measures', 'l' => 'ばく露を下げる措置', 't' => 'textarea', 'w' => 2), array('k' => 'note', 'l' => 'メモ', 'w' => 1),
        ),
    );
    return $S[$t];
}

/* ================= データの置き場 ================= */
function kt_sandbox(): string
{
    static $id = null;
    if ($id !== null) return $id;
    $id = '';
    if (!KT_DEMO) return $id;
    $c = (string)($_COOKIE['kt_d'] ?? '');
    if (preg_match('/^[a-f0-9]{16}$/', $c) && is_dir(KT_DATA_DIR . '/demo/' . $c)) $id = $c;
    elseif (preg_match('/bot|crawl|spider|slurp|preview|fetch|curl|python|http|monitor/i', (string)($_SERVER['HTTP_USER_AGENT'] ?? 'bot'))) return $id = '0000000000000000';
    else $id = bin2hex(random_bytes(8));
    if ($id !== $c && PHP_SAPI !== 'cli') setcookie('kt_d', $id, array('expires' => time() + 86400 * 2, 'path' => rtrim(str_replace('\\', '/', dirname(kt_self())), '/') . '/', 'secure' => kt_https(), 'httponly' => true, 'samesite' => 'Lax'));
    return $id;
}
function kt_dir(): string
{
    $d = KT_DATA_DIR . (KT_DEMO ? '/demo/' . kt_sandbox() : '');
    if (!is_dir($d)) {
        mkdir($d, 0700, true);
        if (KT_DEMO) kt_demo_sweep();
    }
    if (!is_file(KT_DATA_DIR . '/.htaccess')) @file_put_contents(KT_DATA_DIR . '/.htaccess', "Require all denied\n");
    return $d;
}
function kt_rmtree(string $d): void
{
    foreach (glob($d . '/{,.}[!.,!..]*', GLOB_BRACE) ?: array() as $f) is_dir($f) ? kt_rmtree($f) : @unlink($f);
    @rmdir($d);
}
function kt_demo_sweep(): void { foreach (glob(KT_DATA_DIR . '/demo/*', GLOB_ONLYDIR) ?: array() as $d) if (filemtime($d) < time() - 86400 * 2) kt_rmtree($d); }
/** 欄の決まりから列を作る（足りない列は足す）。 */
function kt_ensure_table(PDO $db, string $table, array $spec, string $extra): void
{
    $db->exec('CREATE TABLE IF NOT EXISTS ' . $table . ' (id INTEGER PRIMARY KEY AUTOINCREMENT, created_at TEXT, updated_at TEXT' . ($extra !== '' ? ', ' . $extra : '') . ')');
    $have = array_column($db->query('PRAGMA table_info(' . $table . ')')->fetchAll(), 'name');
    foreach ($spec as $f) {
        if (in_array($f['k'], $have, true)) continue;
        $t = $f['t'] ?? 'text';
        $db->exec('ALTER TABLE ' . $table . ' ADD COLUMN ' . $f['k'] . ' ' . (in_array($t, array('check', 'place', 'assign', 'worker'), true) ? 'INTEGER' : "TEXT NOT NULL DEFAULT ''"));
    }
}
function kt_db(): PDO
{
    static $db = null;
    if ($db) return $db;
    $path = kt_dir() . '/ktokken.sqlite'; $new = !is_file($path);
    $db = new PDO('sqlite:' . $path, null, null, array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC));
    $db->exec('PRAGMA journal_mode=' . (KT_DEMO ? 'DELETE' : 'WAL') . '; PRAGMA busy_timeout=5000; PRAGMA foreign_keys=ON;');
    $db->exec('CREATE TABLE IF NOT EXISTS settings (k TEXT PRIMARY KEY, v TEXT)');
    kt_ensure_table($db, 'workers', kt_spec('worker'), '');
    kt_ensure_table($db, 'places', kt_spec('place'), '');
    kt_ensure_table($db, 'assigns', kt_spec('assign'), 'worker_id INTEGER NOT NULL REFERENCES workers(id) ON DELETE CASCADE');
    kt_ensure_table($db, 'exams', kt_spec('exam'), 'worker_id INTEGER NOT NULL REFERENCES workers(id) ON DELETE CASCADE');
    kt_ensure_table($db, 'meas', kt_spec('meas'), 'place_id INTEGER NOT NULL REFERENCES places(id) ON DELETE CASCADE');
    kt_ensure_table($db, 'k3', kt_spec('k3'), 'meas_id INTEGER NOT NULL UNIQUE REFERENCES meas(id) ON DELETE CASCADE');
    kt_ensure_table($db, 'exposures', kt_spec('exposure'), '');
    $db->exec("CREATE TABLE IF NOT EXISTS substances (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL UNIQUE, cas TEXT NOT NULL DEFAULT '', products TEXT NOT NULL DEFAULT '', dept TEXT NOT NULL DEFAULT '', listed TEXT NOT NULL DEFAULT '', source TEXT NOT NULL DEFAULT '', created_at TEXT)");
    $db->exec('CREATE INDEX IF NOT EXISTS a_w ON assigns(worker_id); CREATE INDEX IF NOT EXISTS e_w ON exams(worker_id); CREATE INDEX IF NOT EXISTS e_a ON exams(assign_id); CREATE INDEX IF NOT EXISTS m_p ON meas(place_id)');
    if ($new && KT_DEMO) kt_demo_seed($db);
    if (KT_DEMO) @touch(kt_dir());
    return $db;
}
function kt_one(string $sql, array $a = array()): ?array { $s = kt_db()->prepare($sql); $s->execute($a); return $s->fetch() ?: null; }
function kt_all(string $sql, array $a = array()): array { $s = kt_db()->prepare($sql); $s->execute($a); return $s->fetchAll(); }
function kt_exec(string $sql, array $a = array()): void { kt_db()->prepare($sql)->execute($a); }
function kt_set(string $k, ?string $v = null): string
{
    if ($v !== null) { kt_exec('INSERT INTO settings (k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v', array($k, $v)); return $v; }
    return (string)(kt_one('SELECT v FROM settings WHERE k = ?', array($k))['v'] ?? '');
}
function kt_soon_days(): int { $v = (int)kt_set('soon_days'); return $v > 0 ? $v : 30; }
function kt_insert(string $table, array $v): int
{
    $v += array('created_at' => kt_now(), 'updated_at' => kt_now());
    kt_exec('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($v)) . ') VALUES (' . implode(', ', array_fill(0, count($v), '?')) . ')', array_values($v));
    return (int)kt_db()->lastInsertId();
}
function kt_update(string $table, int $id, array $v): void
{
    $v['updated_at'] = kt_now();
    kt_exec('UPDATE ' . $table . ' SET ' . implode(', ', array_map(fn($k) => $k . ' = ?', array_keys($v))) . ' WHERE id = ?', array_merge(array_values($v), array($id)));
}
function kt_get(string $table, int $id): ?array { return $id ? kt_one('SELECT * FROM ' . $table . ' WHERE id = ?', array($id)) : null; }
function kt_g(string $k): array { return kt_gyomu()[$k] ?? array('name' => $k, 'months' => 0, 'relax' => '', 'keep' => 5, 'keep_basis' => '', 'form' => '', 'report' => '', 'opinion' => '', 'basis' => '', 'law' => 'anei', 'measure' => ''); }
function kt_mk(string $k): array { return kt_measure_kinds()[$k] ?? array('name' => $k, 'months' => 0, 'keep' => 3, 'basis' => '', 'kanri' => false, 'k3' => ''); }
function kt_active_workers(): array { return kt_all("SELECT * FROM workers WHERE left_on = '' OR left_on > ? ORDER BY dept, kana, name", array(kt_today())); }
function kt_assigns(int $worker_id): array { return kt_all('SELECT a.*, p.name pname FROM assigns a LEFT JOIN places p ON p.id = a.place_id WHERE a.worker_id = ? ORDER BY (a.end_on <> \'\' AND a.end_on <= ?), a.start_on DESC', array($worker_id, kt_today())); }
function kt_assign_active(array $a): bool { return $a['end_on'] === '' || $a['end_on'] > kt_today(); }
function kt_exams_of(int $assign_id): array { return kt_all('SELECT * FROM exams WHERE assign_id = ? ORDER BY done_on DESC, id DESC', array($assign_id)); }
function kt_meas_of(int $place_id): array { return kt_all('SELECT * FROM meas WHERE place_id = ? ORDER BY measured_on DESC, id DESC', array($place_id)); }
function kt_substance_names(): array { return array_column(kt_all('SELECT name FROM substances ORDER BY name'), 'name'); }

/* ================= 期限と条件の目安 ================= */
/**
 * 1年以内ごとに1回にできる条件の目安（有機則 第29条第6項・特化則 第39条第4項・鉛則 第53条第4項・四アルキル鉛則 第22条第4項）。
 * 戻り値: ['state' => na|ok|ng, 'checks' => [[言葉, true/false/null], ...]]
 *   env3: ①作業場所の評価が直近3回とも第1管理区分 ②直近3回の健診で新たな異常所見なし（ここでは「所見なし」が3回続いたか） ③作業方法の変更なし
 *   exam3: ②と③だけ
 * 「新たに異常所見があると認められなかった」の判断は医師がするもので、この台帳は記録された「所見なし」を数えるだけ。
 */
function kt_relax_state(array $a): array
{
    $g = kt_g((string)$a['gyomu']);
    if ($g['relax'] === '') return array('state' => 'na', 'checks' => array(), 'why' => 'この業務には1年以内ごとにする決まりがありません');
    if ((int)$a['special'] && in_array($g['special']['effect'] ?? '', array('keep30', 'year1'), true)) return array('state' => 'na', 'checks' => array(), 'why' => '印の付いた業務（' . ($g['special']['label'] ?? '') . '）は、頻度の緩和の対象外です');
    $checks = array();
    if ($g['relax'] === 'env3') {
        $p = kt_get('places', (int)($a['place_id'] ?? 0));
        if (!$p) $checks[] = array('作業場所の評価が直近3回とも第1管理区分', null, '作業場所が結び付いていません');
        else {
            $ks = array_column(kt_all("SELECT kanri FROM meas WHERE place_id = ? AND kanri <> '' ORDER BY measured_on DESC, id DESC LIMIT 3", array((int)$p['id'])), 'kanri');
            $checks[] = array('作業場所の評価が直近3回とも第1管理区分', count($ks) === 3 && count(array_filter($ks, fn($k) => $k === '1')) === 3, $p['name'] . '：' . ($ks ? implode('・', array_map(fn($k) => '第' . $k, $ks)) : '評価の記録なし'));
        }
    }
    $fs = array_column(kt_all("SELECT finding FROM exams WHERE assign_id = ? AND kind IN ('teiki','yatoi','haichi') ORDER BY done_on DESC, id DESC LIMIT 3", array((int)$a['id'])), 'finding');
    $checks[] = array('直近3回の健診で所見なしが続いている', count($fs) === 3 && count(array_filter($fs, fn($f) => $f === 'nashi')) === 3, count($fs) . '回分の記録：' . implode('・', array_map(fn($f) => kt_findings()[$f] ?? $f, $fs)));
    $checks[] = array('直近の健診のあと作業方法を変えていない', (bool)(int)$a['method_same'], (int)$a['method_same'] ? '印あり' : '印なし');
    $ok = count(array_filter($checks, fn($c) => $c[1] === true)) === count($checks);
    return array('state' => $ok ? 'ok' : 'ng', 'checks' => $checks, 'why' => '');
}
/**
 * 従事1件の次の健診の期限の目安。
 * 戻り値: ['next' => Y-m-d|'', 'months' => int, 'base' => 健診の行|null, 'lv' => over|near|none|ok|'', 'note' => 言葉, 'relax' => kt_relax_state]
 */
function kt_exam_next(array $a): array
{
    $g = kt_g((string)$a['gyomu']); $months = (int)$g['months']; $note = '';
    $base = kt_one("SELECT * FROM exams WHERE assign_id = ? AND kind IN ('" . implode("','", kt_exam_base_kinds()) . "') ORDER BY done_on DESC, id DESC LIMIT 1", array((int)$a['id']));
    $relax = kt_relax_state($a);
    if ($a['gyomu'] === 'jinpai') {
        $k = (string)(kt_one("SELECT jinpai_kanri FROM exams WHERE assign_id = ? AND jinpai_kanri <> '' ORDER BY done_on DESC, id DESC LIMIT 1", array((int)$a['id']))['jinpai_kanri'] ?? '');
        if ($k === '4') return array('next' => '', 'months' => 0, 'base' => $base, 'lv' => '', 'note' => '管理四は療養を要するとされる区分のため、定期の間隔は出しません', 'relax' => $relax);
        $months = in_array($k, array('2', '3'), true) ? 12 : 36;
        $note = $k !== '' ? kt_jinpai_kanri()[$k] . 'なので' . kt_months_label($months) . '以内ごと' : '管理区分の記録が無いので3年以内ごとで数えています';
    } elseif ((int)$a['special'] && ($g['special']['effect'] ?? '') === 'year1') { $months = 12; $note = '印の付いた業務なので1年以内ごと'; }
    elseif ((int)$a['relax']) {
        if ($relax['state'] === 'ok') { $months = 12; $note = '1年以内ごとで運用（条件を満たす目安）'; }
        else $note = '1年以内ごとの印がありますが、条件を満たす目安が出ないので' . kt_months_label($months) . '以内ごとで数えています';
    }
    if ($months <= 0 && $base && (string)$base['next_on'] > (string)$base['done_on']) return array('next' => (string)$base['next_on'], 'months' => 0, 'base' => $base, 'lv' => kt_level((string)$base['next_on'], kt_soon_days()) ?: 'ok', 'note' => '入れた次回の予定日です。' . ($g['months_note'] ?? '定期の間隔の決まりはありません'), 'relax' => $relax);
    if ($months <= 0) return array('next' => '', 'months' => 0, 'base' => $base, 'lv' => '', 'note' => $g['months_note'] ?? '定期の間隔の決まりはありません', 'relax' => $relax);
    if (!$base) return array('next' => (string)$a['start_on'], 'months' => $months, 'base' => null, 'lv' => 'none', 'note' => '健診の記録がありません（雇入れ・配置替えの際の健診が要る業務です）', 'relax' => $relax);
    [$next, $plan] = kt_plan_next((string)$base['done_on'], (string)$base['next_on'], kt_add_months((string)$base['done_on'], $months));
    return array('next' => $next, 'months' => $months, 'base' => $base, 'lv' => kt_level($next, kt_soon_days()) ?: 'ok', 'note' => ($note ?: kt_months_label($months) . '以内ごと') . $plan, 'relax' => $relax);
}
/** 入れた「次回の予定日」が法定の間隔の目安までなら、それを次の期限にする。目安を過ぎる予定日は使わず、そのことを書く。戻り値は [期限, 添える言葉]。 */
function kt_plan_next(string $done, string $plan, string $limit): array
{
    if ($plan === '' || $plan <= $done) return array($limit, '');
    if ($plan <= $limit) return array($plan, '（入れた次回の予定日です。間隔の目安は ' . $limit . ' まで）');
    return array($limit, '（入れた次回の予定日 ' . $plan . ' は目安を過ぎるので、目安の日で数えています）');
}
function kt_level(string $date, int $soon): string { if ($date === '') return ''; $n = kt_days(kt_today(), $date); return $n < 0 ? 'over' : ($n <= $soon ? 'near' : ''); }
/** 健診の期限が過ぎた・近い・記録が無い（いま従事している人だけ。退職した人は除く）。 */
function kt_due_exams(bool $all = false): array
{
    $out = array();
    foreach (kt_all("SELECT a.*, w.name wname, w.dept, w.emp_no, p.name pname FROM assigns a JOIN workers w ON w.id = a.worker_id LEFT JOIN places p ON p.id = a.place_id WHERE (a.end_on = '' OR a.end_on > ?) AND (w.left_on = '' OR w.left_on > ?) ORDER BY w.dept, w.kana, w.name", array(kt_today(), kt_today())) as $a) {
        $n = kt_exam_next($a);
        if ($all || in_array($n['lv'], array('over', 'near', 'none'), true)) $out[] = array('a' => $a, 'n' => $n);
    }
    usort($out, fn($x, $y) => strcmp((string)$x['n']['next'], (string)$y['n']['next']));
    return $out;
}
/** 医師の意見聴取がまだの健診（所見あり・要再検査で、意見を聴いた日が空）。期限は健診の日から3月。 */
function kt_due_opinions(): array
{
    $out = array();
    foreach (kt_all("SELECT e.*, a.gyomu, w.name wname, w.dept FROM exams e JOIN assigns a ON a.id = e.assign_id JOIN workers w ON w.id = e.worker_id WHERE e.finding IN ('ari','yo') AND e.opinion_on = '' ORDER BY e.done_on") as $e) {
        if (kt_g((string)$e['gyomu'])['opinion'] === '') continue;
        $due = kt_add_months((string)$e['done_on'], KT_OPINION_MONTHS);
        $out[] = array('e' => $e, 'due' => $due, 'lv' => kt_level($due, kt_soon_days()) ?: 'ok');
    }
    return $out;
}
/** 報告がまだの定期健診を、業務と実施日でまとめる（遅滞なく）。リスクアセスメント対象物健診とじん肺（年1回の報告）は除く。 */
function kt_due_reports(): array
{
    $g = array();
    foreach (kt_all("SELECT e.done_on, e.id, a.gyomu FROM exams e JOIN assigns a ON a.id = e.assign_id WHERE e.kind = 'teiki' AND e.reported_on = '' AND a.gyomu NOT IN ('ra','jinpai') ORDER BY e.done_on") as $e) {
        $k = $e['gyomu'] . '|' . substr((string)$e['done_on'], 0, 7);
        $g[$k] = ($g[$k] ?? array('gyomu' => $e['gyomu'], 'month' => substr((string)$e['done_on'], 0, 7), 'first' => $e['done_on'], 'ids' => array()));
        $g[$k]['ids'][] = (int)$e['id']; $g[$k]['last'] = $e['done_on'];
    }
    return array_values($g);
}
/** じん肺の年1回の報告（12月31日現在を翌年2月末日まで）。粉じん作業に従事した人がいた年だけ出す。 */
function kt_jinpai_report(): ?array
{
    $today = kt_today(); $y = (int)substr($today, 0, 4);
    $year = substr($today, 5) <= '02-' . date('t', mktime(0, 0, 0, 2, 1, $y)) ? $y - 1 : $y;   // 1〜2月は前の年の分、3月からはその年の分
    $n = (int)kt_one("SELECT COUNT(*) n FROM assigns WHERE gyomu = 'jinpai' AND start_on <= ? AND (end_on = '' OR end_on >= ?)", array($year . '-12-31', $year . '-01-01'))['n'];
    if (!$n) return null;
    $due = sprintf('%04d-02-%02d', $year + 1, (int)date('t', mktime(0, 0, 0, 2, 1, $year + 1)));
    return array('year' => $year, 'due' => $due, 'people' => $n, 'done' => kt_set('jinpai_rep_' . $year));
}
/** 作業環境測定の次の期限（作業場所ごと。いちばん新しい測定から）。 */
function kt_meas_next(array $p): array
{
    $k = kt_mk((string)$p['kind']); $months = (int)$k['months'];
    if ($p['kind'] === 'denri' && (int)$p['special']) $months = 6;
    $last = kt_one('SELECT * FROM meas WHERE place_id = ? ORDER BY measured_on DESC, id DESC LIMIT 1', array((int)$p['id']));
    $lastk = kt_one("SELECT * FROM meas WHERE place_id = ? AND kanri <> '' ORDER BY measured_on DESC, id DESC LIMIT 1", array((int)$p['id']));
    if (!$last) return array('next' => '', 'months' => $months, 'last' => null, 'kanri' => '', 'lv' => 'none', 'note' => '');
    [$next, $plan] = kt_plan_next((string)$last['measured_on'], (string)$last['next_on'], kt_add_months((string)$last['measured_on'], $months));
    return array('next' => $next, 'months' => $months, 'last' => $last, 'note' => $plan, 'kanri' => (string)($lastk['kanri'] ?? ''), 'lv' => kt_level($next, kt_soon_days()) ?: 'ok', 'k3' => $lastk && $lastk['kanri'] === '3' ? $lastk : null);
}
function kt_due_meas(bool $all = false): array
{
    $out = array();
    foreach (kt_all('SELECT * FROM places ORDER BY name') as $p) { $n = kt_meas_next($p); if ($all || in_array($n['lv'], array('over', 'near', 'none'), true)) $out[] = array('p' => $p, 'n' => $n); }
    return $out;
}
/**
 * 第3管理区分の場所（いちばん新しい評価が第3管理区分）と、措置の記録の状態。
 * 次の「保護具を選ぶための濃度の測定」（6月以内ごと）と「装着の確認」（1年以内ごと）の目安も出す（有機則 第28条の3の2第5項 など）。
 */
function kt_k3_places(): array
{
    $out = array();
    foreach (kt_all('SELECT * FROM places ORDER BY name') as $p) {
        $n = kt_meas_next($p); if (empty($n['k3'])) continue;
        $m = $n['k3']; $r = kt_one('SELECT * FROM k3 WHERE meas_id = ?', array((int)$m['id'])) ?: array();
        $todo = array();
        foreach (kt_k3_steps() as $key => $s) {
            if ($p['kind'] === 'sekimen' && !in_array($key, array('kaizen_on', 'shuchi_on'), true)) continue;   // 石綿則 第38条は点検・改善と周知まで
            if (in_array($key, array('sampling_on', 'fit_on', 'manager', 'shuchi2_on'), true) && ($r['expert_view'] ?? '') !== '困難' && (($r['remeasure_kanri'] ?? '') !== '3')) continue;
            if (($r[$key] ?? '') === '') $todo[] = $s['label'];
        }
        $samp = ($r['sampling_on'] ?? '') !== '' ? kt_add_months((string)$r['sampling_on'], KT_K3_SAMPLING_MONTHS) : '';
        $fit = ($r['fit_on'] ?? '') !== '' ? kt_add_months((string)$r['fit_on'], KT_K3_FIT_MONTHS) : '';
        $out[] = array('p' => $p, 'm' => $m, 'r' => $r, 'todo' => $todo, 'sampling_next' => $samp, 'fit_next' => $fit);
    }
    return $out;
}
/** 健診の記録を保存する期限の目安（個人票）。石綿は従事しないこととなった日から数える。 */
function kt_exam_keep(array $e, array $a): array
{
    $g = kt_g((string)$a['gyomu']);
    $years = (int)$a['special'] && isset($g['keep_special']) && ($g['special']['effect'] ?? '') === 'keep30' && !(int)($a['keep5'] ?? 0) ? (int)$g['keep_special'] : (int)$g['keep'];
    if (!empty($g['keep_from_end'])) return array('years' => $years, 'until' => $a['end_on'] !== '' ? kt_add_months((string)$a['end_on'], $years * 12) : '', 'label' => '従事しなくなった日から' . $years . '年');
    return array('years' => $years, 'until' => kt_add_months((string)$e['done_on'], $years * 12), 'label' => $years . '年');
}
function kt_meas_keep(array $m, array $p): array
{
    $k = kt_mk((string)$p['kind']);
    $years = (int)$p['special'] && isset($k['keep_special']) ? (int)$k['keep_special'] : (int)$k['keep'];
    return array('years' => $years, 'until' => kt_add_months((string)$m['measured_on'], $years * 12));
}

/* ================= 画面の共通部品 ================= */
function kt_head(string $title): void
{
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: same-origin');
    $robots = !KT_DEMO;   // 社内に置く前提なので、デモ以外は検索に出さない
    if ($robots) header('X-Robots-Tag: noindex');
    $c = h(KT_BRAND_COLOR);
    echo '<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">'
       . ($robots ? '<meta name="robots" content="noindex">' : '') . '<meta name="color-scheme" content="light only"><meta name="theme-color" content="' . $c . '"><title>' . h($title) . '</title><style>'
       . ':root{--b:' . $c . ';--bd:#0b544e;--ink:#17201f;--mut:#5b6866;--line:#dbe5e3;--paper:#f5f9f8;--soft:#e3f2ef}'
       . '*{box-sizing:border-box}html,body{overflow-x:hidden;max-width:100%}'
       . 'body{margin:0;background:var(--paper);color:var(--ink);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Hiragino Sans","Noto Sans JP",Meiryo,sans-serif;line-height:1.7;-webkit-text-size-adjust:100%}'
       . 'img{max-width:100%}.wrap{max-width:1140px;margin:0 auto;padding:14px}a{color:var(--bd)}'
       . 'header.top{background:#fff;border-bottom:3px solid var(--b)}header.top .wrap{display:flex;align-items:center;gap:10px;padding:9px 14px;flex-wrap:wrap}'
       . 'a.brand{display:flex;align-items:center;gap:8px;color:var(--ink);text-decoration:none;font-weight:900;font-size:16.5px;min-width:0}a.brand img{width:32px;height:36px;object-fit:contain;flex:0 0 auto}a.brand small{display:block;font-size:11px;font-weight:400;color:var(--mut);line-height:1.2}'
       . 'nav.tabs{display:flex;gap:6px;flex-wrap:wrap;margin-left:auto;align-items:center}nav.tabs a{font-size:13px;padding:5px 11px;border:1px solid var(--line);border-radius:99px;text-decoration:none;color:var(--mut);background:#fff;white-space:nowrap}nav.tabs a.on{border-color:var(--b);color:var(--bd);font-weight:800}'
       . '.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:16px;margin:12px 0;min-width:0}'
       . 'h1{font-size:21px;margin:2px 0 8px;line-height:1.4;word-break:break-word}h2{font-size:16.5px;margin:0 0 8px}h3{font-size:15px;margin:12px 0 6px}p{margin:0 0 8px}.mut{color:var(--mut);font-size:13.5px}'
       . '.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;background:var(--b);color:#fff;border:0;border-radius:12px;padding:11px 18px;font-size:15px;font-weight:800;cursor:pointer;text-decoration:none;font-family:inherit;-webkit-appearance:none}'
       . '.btn.ghost{background:#fff;color:var(--bd);border:2px solid var(--b)}.btn.gray{background:#fff;color:var(--mut);border:2px solid #c9d4d2}.btn.sm{font-size:13px;padding:6px 12px;border-radius:9px}.btn[disabled]{opacity:.5}'
       . '.lv{display:inline-block;border-radius:7px;padding:1px 9px;font-size:12.5px;font-weight:900;white-space:nowrap}.lv.over,.lv.none,.lv.k3{background:#fdeaea;color:#a11d1d;border:1px solid #eab6b6}.lv.near,.lv.k2{background:#fff4d6;color:#7a5200;border:1px solid #ecd08a}.lv.ok,.lv.k1{background:#e5f4ef;color:#0b544e;border:1px solid #a8d6c9}.lv.gray{background:#eef0f2;color:#4b5563;border:1px solid #d1d5db}'
       . 'input[type=text],input[type=password],input[type=search],input[type=file],select,textarea{width:100%;font-size:16px;font-family:inherit;border:2px solid var(--line);border-radius:11px;padding:9px 12px;background:#fff;color:var(--ink)}textarea{min-height:80px;line-height:1.7}'
       . 'label.f{display:block;font-size:13px;font-weight:800;margin:10px 0 4px}label.c{display:inline-flex;gap:6px;align-items:flex-start;margin:12px 12px 2px 0;font-size:14.5px;font-weight:700}label.c input{margin-top:6px}.req{color:#b42318}'
       . '.fg{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:0 12px}.fg>*{min-width:0}.w1{grid-column:span 6}.w2{grid-column:span 3}.w3{grid-column:span 2}'
       . '.grid2{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:12px}.grid2>*{min-width:0}.grid4{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.grid4>*{min-width:0}'
       . '.scroll-x{overflow-x:auto;-webkit-overflow-scrolling:touch;max-width:100%}table{border-collapse:collapse;width:100%;font-size:13.5px}th,td{border-bottom:1px solid var(--line);padding:7px 9px;text-align:left;vertical-align:top;word-break:break-word}th{background:#ecf4f2;white-space:nowrap;font-size:12.5px}td.n,th.n{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}td.d{white-space:nowrap}'
       . 'dl.meta{display:grid;grid-template-columns:max-content minmax(0,1fr);gap:3px 14px;margin:0;font-size:13.5px}dl.meta dt{color:var(--mut)}dl.meta dd{margin:0;word-break:break-word}'
       . '.stat{background:#fff;border:1px solid var(--line);border-radius:14px;padding:12px 14px;min-width:0;display:block}.stat b{display:block;font-size:24px;line-height:1.2}.stat span{font-size:12.5px;color:var(--mut)}a.stat{text-decoration:none;color:var(--ink)}.stat b.ng{color:#a11d1d}'
       . '.note{background:#fff8e6;border:1px solid #e9c46a;color:#5e4500;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}.info{background:#ecf6f3;border:1px solid #b6dbd0;color:#0e3f3a;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}'
       . '.demo{background:#fff8e6;border:1px solid #e3b440;color:#6b4d00;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}.err{background:#fdeaea;border:1px solid #eab6b6;color:#8a2f2f;border-radius:10px;padding:8px 12px;font-size:14px;margin:10px 0}.ok-msg{background:#e5f4ef;border:1px solid #9ed3c2;color:#0b544e;border-radius:10px;padding:8px 12px;font-size:14px;margin:10px 0}'
       . '.bar{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.bar select{width:auto;max-width:100%}.bar input[type=search]{max-width:320px}li{overflow-wrap:anywhere}ul.chk{margin:4px 0;padding-left:0;list-style:none}ul.chk li{margin:2px 0}'
       . 'details.box{background:#f5faf9;border:1px solid var(--line);border-radius:12px;padding:10px 14px;margin:8px 0}'
       . '[hidden]{display:none!important}footer{text-align:center;font-size:12px;color:var(--mut);padding:14px 0 calc(26px + env(safe-area-inset-bottom))}footer a{color:var(--mut)}'
       . '@media(max-width:760px){.grid2{grid-template-columns:minmax(0,1fr)}.grid4{grid-template-columns:repeat(2,minmax(0,1fr))}.w2,.w3{grid-column:span 6}nav.tabs{margin-left:0;width:100%}.scroll-x>table{min-width:680px}}'
       . '@media print{header.top,.noprint,footer,.demo{display:none!important}body{background:#fff;font-size:10.5pt}.card{border:0;padding:0;margin:0 0 10px}.wrap{max-width:none;padding:0}th{background:#eee!important;-webkit-print-color-adjust:exact;print-color-adjust:exact}.scroll-x{overflow:visible}}'
       . '</style></head><body>';
}
function kt_top(string $on = ''): void
{
    $tabs = array('' => 'ホーム', 'workers' => '作業員と健診', 'places' => '作業場所と測定', 'exposures' => '個人ばく露測定', 'due' => '期限の一覧', 'reports' => '結果の報告', 'substances' => '物質');
    echo '<header class="top"><div class="wrap"><a class="brand" href="' . h(kt_u()) . '"><img src="ktokken-mascot.png" width="32" height="36" alt="Kurage"><span>' . KT_NAME . '<small>' . h(KT_ORG_NAME) . '</small></span></a>';
    if ($on !== 'login') { echo '<nav class="tabs">'; foreach ($tabs as $p => $t) echo '<a class="' . ($p === $on ? 'on' : '') . '" href="' . h(kt_u($p)) . '">' . h($t) . '</a>'; echo '</nav>'; }
    echo '</div></header><div class="wrap">';
    if (KT_DEMO) echo '<div class="demo">これはデモです。入っているのは架空の塗装・メッキ工場の見本のデータで、あなた専用です（ほかの人には見えません）。2日たつと消えます。健診や測定の記録を足したり、個人票を印刷したりして試せます。</div>';
}
function kt_foot(): void
{
    echo '<p class="mut noprint" style="margin-top:16px">期限・条件・保存期間の表示は、入れた日付と条文で確かめた間隔から出した<b>目安</b>です。最終判断は産業医・衛生管理者が行います。測定値の判定（濃度基準値を超えたかなど）はしません。条文の出どころは <a href="' . h(kt_u('rules')) . '">決まりと出どころ</a> に載せています。</p>';
    echo '</div><footer>' . KT_NAME;
    if (!KT_DEMO && kt_in()) echo '　<a href="' . h(kt_u('settings')) . '">設定</a>　<a href="' . h(kt_u('logout')) . '">ログアウト</a>';
    if (KT_DEMO) echo '　<a href="' . h(kt_u('settings')) . '">設定</a><p style="margin:6px 0">これはデモです。<a href="./#ref=ktokken-demo-foot">製品の説明を見る</a></p><script src="https://kurage.exbridge.jp/partner-bar.js" defer></script>';
    echo '</footer></body></html>';
}
function kt_csrf(): string { if (empty($_SESSION['kt_csrf'])) $_SESSION['kt_csrf'] = bin2hex(random_bytes(16)); return '<input type="hidden" name="csrf" value="' . h($_SESSION['kt_csrf']) . '">'; }
function kt_csrf_ok(): bool { return isset($_SESSION['kt_csrf'], $_POST['csrf']) && hash_equals((string)$_SESSION['kt_csrf'], (string)$_POST['csrf']); }
// ログインの印は、置いたフォルダと合言葉から作る（同じホストに複数置いても混ざらない・合言葉を変えると入り直し）
function kt_fp(): string { return hash('sha256', __DIR__ . "\0" . (string)KT_PASS); }
function kt_in(): bool { return KT_DEMO || (isset($_SESSION['kt_in']) && hash_equals(kt_fp(), (string)$_SESSION['kt_in'])); }
function kt_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; }
function kt_go(string $url): void { header('Location: ' . $url); }
function kt_404(string $why = '見つかりません'): void { http_response_code(404); kt_head($why . '｜' . KT_NAME); kt_top(''); echo '<div class="card"><h1>' . h($why) . '</h1><a class="btn" href="' . h(kt_u()) . '">はじめの画面へ</a></div>'; kt_foot(); }
function kt_msgs(string $msg, string $err): string { return ($msg !== '' ? '<div class="ok-msg">' . h($msg) . '</div>' : '') . ($err !== '' ? '<div class="err">' . h($err) . '</div>' : ''); }
function kt_lv(string $lv, string $date, string $none = '記録が無い'): string
{
    if ($lv === 'none') return '<span class="lv none">' . h($none) . '</span>' . ($date !== '' ? '<br><span class="mut">従事した日 ' . h($date) . '</span>' : '');
    if ($date === '') return '<span class="mut">—</span>';
    $n = kt_days(kt_today(), $date);
    return '<b>' . h($date) . '</b><br>' . ($n < 0 ? '<span class="lv over">' . (-$n) . '日過ぎた</span>' : ($lv === 'near' ? '<span class="lv near">あと' . $n . '日</span>' : '<span class="lv ok">あと' . $n . '日</span>'));
}
function kt_kanri_tag(string $k): string { return $k === '' ? '<span class="lv gray">未評価</span>' : '<span class="lv k' . h($k) . '">' . h(kt_kanri()[$k] ?? $k) . '</span>'; }
function kt_finding_tag(string $f): string { return '<span class="lv ' . ($f === 'nashi' ? 'ok' : ($f === '' ? 'gray' : 'near')) . '">' . h(kt_findings()[$f] ?? $f) . '</span>'; }

/* ----- 欄を描く・読む ----- */
function kt_fields(array $spec, array $v, array $ctx = array()): string
{
    $o = '<div class="fg">'; $subs = null;
    foreach ($spec as $f) {
        $k = $f['k']; $t = $f['t'] ?? 'text'; $val = (string)($v[$k] ?? ''); $w = 'w' . ($f['w'] ?? 2);
        $label = $f['l'];
        if ($k === 'special') { if (empty($ctx['special'])) continue; $label = $ctx['special']; }
        $lab = h($label) . (!empty($f['req']) ? ' <span class="req">*</span>' : '');
        if ($t === 'check') { $o .= '<div class="' . $w . '"><label class="c"><input type="checkbox" name="' . h($k) . '" value="1"' . ((int)$val ? ' checked' : '') . '> <span>' . $lab . '</span></label>' . (!empty($f['help']) ? '<p class="mut" style="margin:0 0 0 24px">' . h($f['help']) . '</p>' : '') . '</div>'; continue; }
        $o .= '<div class="' . $w . '"><label class="f" for="f_' . h($k) . '">' . $lab . '</label>';
        if (in_array($t, array('select', 'place', 'assign', 'worker'), true)) {
            $opts = $f['o'] ?? array();
            if ($t === 'place') { $opts = array('' => '（なし）'); foreach (kt_all('SELECT id, name, kind FROM places ORDER BY name') as $x) $opts[(string)$x['id']] = $x['name'] . '（' . kt_mk((string)$x['kind'])['name'] . '）'; }
            if ($t === 'worker') { $opts = array('' => '（選ぶ）'); foreach (kt_all('SELECT id, name, dept FROM workers ORDER BY dept, kana, name') as $x) $opts[(string)$x['id']] = $x['name'] . ($x['dept'] ? '（' . $x['dept'] . '）' : ''); }
            if ($t === 'assign') { $opts = array('' => '（選ぶ）'); foreach (!empty($ctx['worker']) ? kt_assigns((int)$ctx['worker']) : array() as $x) $opts[(string)$x['id']] = kt_g((string)$x['gyomu'])['name'] . ($x['substance'] ? '：' . $x['substance'] : '') . '（' . $x['start_on'] . '〜' . $x['end_on'] . '）'; }
            $o .= '<select id="f_' . h($k) . '" name="' . h($k) . '">'; foreach ($opts as $ok => $ot) $o .= '<option value="' . h($ok) . '"' . ((string)$ok === $val ? ' selected' : '') . '>' . h($ot) . '</option>'; $o .= '</select>';
        } elseif ($t === 'textarea') $o .= '<textarea id="f_' . h($k) . '" name="' . h($k) . '"' . (!empty($f['ph']) ? ' placeholder="' . h($f['ph']) . '"' : '') . '>' . h($val) . '</textarea>';
        else {
            if ($t === 'sub' && $subs === null) { $subs = kt_substance_names(); if ($subs) { $o .= '<datalist id="subs">'; foreach ($subs as $s) $o .= '<option value="' . h($s) . '">'; $o .= '</datalist>'; } }
            $o .= '<input type="text" id="f_' . h($k) . '" name="' . h($k) . '" value="' . h($val) . '"' . (!empty($f['ph']) ? ' placeholder="' . h($f['ph']) . '"' : ($t === 'date' ? ' placeholder="2026-04-01"' : '')) . ($t === 'sub' && $subs ? ' list="subs"' : '') . ($t === 'date' ? ' inputmode="text" autocomplete="off"' : '') . '>';
        }
        if (!empty($f['help'])) $o .= '<p class="mut" style="margin:2px 0 0">' . h($f['help']) . '</p>';
        $o .= '</div>';
    }
    return $o . '</div>';
}
/** 送られた値を欄の決まりで読む。日付は Y-m-d に揃える。戻り値は [値, エラー]。 */
function kt_read(array $spec, array $src): array
{
    $v = array(); $err = '';
    foreach ($spec as $f) {
        $k = $f['k']; $t = $f['t'] ?? 'text'; $raw = trim((string)($src[$k] ?? ''));
        if ($t === 'check') { $v[$k] = !empty($src[$k]) ? 1 : 0; continue; }
        if (in_array($t, array('place', 'assign', 'worker'), true)) { $v[$k] = (int)$raw ?: null; if (!empty($f['req']) && !$v[$k] && !$err) $err = $f['l'] . 'を選んでください。'; continue; }
        if ($t === 'date' && $raw !== '') { $d = kt_date($raw); if ($d === '' && !$err) $err = $f['l'] . 'は 2026-04-01 のように入れてください。'; $raw = $d ?: $raw; }
        if ($t === 'select' && !array_key_exists($raw, $f['o'])) $raw = '';
        if (!empty($f['req']) && $raw === '' && !$err) $err = $f['l'] . ($t === 'select' ? 'を選んでください。' : 'を入れてください。');
        $v[$k] = mb_substr($raw, 0, $t === 'textarea' ? 4000 : 300);
    }
    return array($v, $err);
}

/* ================= 入口 ================= */
if (PHP_SAPI !== 'cli' || getenv('KT_WEB_TEST')) {
    session_name('ktokken_' . substr(hash('sha256', __DIR__), 0, 12)); session_set_cookie_params(array('lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => kt_https())); session_start();
    $p = (string)($_GET['p'] ?? '');
    if (($_GET['api'] ?? '') === 'mcp') { kt_api_mcp(); exit; }
    if ($p === 'login' || !kt_in()) { kt_page_login(); exit; }
    $id = (int)($_GET['id'] ?? 0);
    switch ($p) {
        case 'settings': kt_page_settings(); break;
        case 'rules': kt_page_rules(); break;
        case 'workers': kt_page_workers(); break;
        case 'worker': kt_page_worker($id); break;
        case 'worker_edit': kt_page_worker_edit($id); break;
        case 'assign_edit': kt_page_assign_edit($id); break;
        case 'exam_edit': kt_page_exam_edit($id); break;
        case 'places': kt_page_places(); break;
        case 'place': kt_page_place($id); break;
        case 'place_edit': kt_page_place_edit($id); break;
        case 'meas_edit': kt_page_meas_edit($id); break;
        case 'k3_edit': kt_page_k3_edit($id); break;
        case 'exposures': kt_page_exposures(); break;
        case 'exposure_edit': kt_page_exposure_edit($id); break;
        case 'due': kt_page_due(); break;
        case 'reports': kt_page_reports(); break;
        case 'substances': kt_page_substances(); break;
        case 'print': kt_page_print(); break;
        case 'csv': kt_page_csv(); break;
        case 'import': kt_page_import(); break;
        case 'logout': $_SESSION = array(); kt_go(kt_u()); break;
        default: kt_page_home();
    }
}

/* ================= 画面 ================= */
function kt_page_login(): void
{
    $err = '';
    if (kt_post()) {
        if (KT_PASS !== '' && hash_equals((string)KT_PASS, (string)($_POST['pass'] ?? ''))) { session_regenerate_id(true); $_SESSION['kt_in'] = kt_fp(); kt_go(kt_u()); return; }
        $err = KT_PASS === '' ? '合言葉（KT_PASS）が設定されていません。ktokken_config.php に書いてください。' : '合言葉が違います。';
        usleep(600000);
    }
    kt_head('ログイン｜' . KT_NAME); kt_top('login');
    echo '<div class="card" style="max-width:420px;margin:30px auto"><h1>ログイン</h1>' . ($err ? '<div class="err">' . h($err) . '</div>' : '')
       . '<form method="post"><label class="f">合言葉</label><input type="password" name="pass" autocomplete="current-password" autofocus><p style="margin-top:12px"><button class="btn">入る</button></p></form>'
       . '<p class="mut">健康診断の結果は機微な個人情報です。合言葉は衛生管理者など、見てよい人だけに伝えてください。</p></div>';
    kt_foot();
}

function kt_page_home(): void
{
    $ex = kt_due_exams(); $op = kt_due_opinions(); $rp = kt_due_reports(); $ms = kt_due_meas(); $k3 = kt_k3_places(); $jr = kt_jinpai_report();
    $nw = count(kt_active_workers()); $na = (int)kt_one("SELECT COUNT(DISTINCT worker_id) n FROM assigns WHERE end_on = '' OR end_on > ?", array(kt_today()))['n'];
    kt_head('ホーム｜' . KT_NAME); kt_top('');
    echo '<div class="card"><h1>特殊健康診断と作業環境測定の台帳</h1><p class="mut">作業員ごとに、特殊健康診断が要る業務（有機溶剤・特定化学物質・鉛・石綿・放射線・じん肺・歯科など）への従事を記録し、健診の結果・医師の意見・事後措置を残します。作業場所ごとの作業環境測定と管理区分、第3管理区分の場所の措置、個人ばく露測定も記録し、次の期限と報告を一覧にします。</p>';
    if (!kt_one('SELECT id FROM workers LIMIT 1')) echo '<div class="note">はじめに「作業場所と測定」で単位作業場所を登録し、「作業員と健診」で作業員と従事する業務を入れてください。作業員は CSV でまとめて取り込めます。</div>';
    $over = count(array_filter($ex, fn($x) => $x['n']['lv'] === 'over')); $none = count(array_filter($ex, fn($x) => $x['n']['lv'] === 'none'));
    $st = fn(string $href, int $n, string $label, bool $bad = true) => '<a class="stat" href="' . h($href) . '"><b' . ($n && $bad ? ' class="ng"' : '') . '>' . $n . '</b><span>' . $label . '</span></a>';
    echo '<div class="grid4" style="margin-top:8px">' . $st(kt_u('workers'), $na, '特殊健診が要る業務に従事している人（在籍 ' . $nw . '人）', false)
       . $st(kt_u('due') . '#exam', $over + $none, '健診の期限が過ぎた・記録が無い') . $st(kt_u('due') . '#exam', count($ex) - $over - $none, '健診の期限が ' . kt_soon_days() . '日以内')
       . $st(kt_u('due') . '#opinion', count($op), '医師の意見をまだ聴いていない（所見あり）')
       . $st(kt_u('reports'), count($rp) + ($jr && $jr['done'] === '' ? 1 : 0), '労働基準監督署への報告がまだ（まとまりの数）')
       . $st(kt_u('due') . '#meas', count($ms), '作業環境測定の期限が過ぎた・近い・記録が無い場所')
       . $st(kt_u('due') . '#k3', count($k3), 'いちばん新しい評価が第3管理区分の場所')
       . $st(kt_u('exposures'), (int)kt_one('SELECT COUNT(*) n FROM exposures')['n'], '個人ばく露測定の記録', false)
       . '</div></div>';
    if ($k3) {
        echo '<div class="card"><h2>第3管理区分の場所</h2><div class="scroll-x"><table><tr><th>作業場所</th><th>評価した測定</th><th>まだ記録していないこと</th></tr>';
        foreach ($k3 as $x) echo '<tr><td><a href="' . h(kt_u('place', array('id' => $x['p']['id']))) . '"><b>' . h($x['p']['name']) . '</b></a><br><span class="mut">' . h(kt_mk((string)$x['p']['kind'])['name']) . '</span></td><td class="d">' . h($x['m']['measured_on']) . '<br>' . kt_kanri_tag('3') . '</td><td>' . ($x['todo'] ? h(implode('・', $x['todo'])) : '記録はそろっています') . '</td></tr>';
        echo '</table></div></div>';
    }
    if ($ex) {
        echo '<div class="card"><div class="bar"><h2 style="margin:0">健診の期限（過ぎた・近い・記録が無い）</h2><span style="flex:1"></span><a class="btn gray sm" href="' . h(kt_u('due')) . '">期限の一覧</a></div><div class="scroll-x" style="margin-top:8px"><table><tr><th>次の期限の目安</th><th>氏名</th><th>業務</th><th>前回</th></tr>';
        foreach (array_slice($ex, 0, 12) as $x) echo '<tr><td class="d">' . kt_lv($x['n']['lv'], (string)$x['n']['next']) . '</td><td><a href="' . h(kt_u('worker', array('id' => $x['a']['worker_id']))) . '">' . h($x['a']['wname']) . '</a><br><span class="mut">' . h($x['a']['dept']) . '</span></td><td>' . h(kt_g((string)$x['a']['gyomu'])['name']) . '<br><span class="mut">' . h($x['n']['note']) . '</span></td><td class="d">' . h($x['n']['base']['done_on'] ?? '—') . '</td></tr>';
        echo '</table></div></div>';
    }
    kt_foot();
}

function kt_page_settings(): void
{
    $msg = '';
    if (kt_post() && kt_csrf_ok()) { $n = (int)($_POST['soon_days'] ?? 0); if ($n > 0 && $n < 400) kt_set('soon_days', (string)$n); $msg = '保存しました。'; }
    kt_head('設定｜' . KT_NAME); kt_top('');
    echo '<div class="card" style="max-width:720px"><h1>設定</h1>' . kt_msgs($msg, '') . '<form method="post">' . kt_csrf()
       . '<label class="f">「近い」とみる日数（健診・測定・医師の意見）</label><input type="text" name="soon_days" value="' . kt_soon_days() . '" inputmode="numeric"><p class="mut">初めは30日です。健診の予約に時間がかかるときは長めにしてください。</p>'
       . '<p style="margin-top:12px"><button class="btn">保存</button></p></form>'
       . '<h2 style="margin-top:18px">事業場の名前・合言葉・AI の窓口</h2><p class="mut">ktokken_config.php に書きます（KT_ORG_NAME・KT_PASS・KT_API_TOKEN・KT_MCP_NAMES・KT_MCP_FINDINGS）。AI の窓口は、既定では氏名と一人ひとりの所見を返しません。</p></div>';
    kt_foot();
}

function kt_page_rules(): void
{
    kt_head('決まりと出どころ｜' . KT_NAME); kt_top('');
    echo '<div class="card"><h1>決まりと出どころ</h1><p class="mut">e-Gov 法令API で条文を確かめ、短くしたものです。目安で、最終判断は産業医・衛生管理者が行います。条文は e-Gov 法令検索で確かめてください。</p>';
    echo '<h2>特殊健康診断</h2><div class="scroll-x"><table><tr><th>業務</th><th>定期の間隔</th><th>1年以内ごとにできる条件</th><th>個人票と保存</th><th>医師の意見</th><th>結果の報告</th></tr>';
    foreach (kt_gyomu() as $g) {
        $rl = $g['relax'] === 'env3' ? '作業環境測定の評価が直近3回とも第1管理区分、直近3回の健診で新たな異常所見なし、作業方法の変更なし（' . $g['relax_basis'] . '）' : ($g['relax'] === 'exam3' ? '作業方法の変更なし、直近3回の健診で新たな異常所見なし（' . $g['relax_basis'] . '）' : '—');
        echo '<tr><td><b>' . h($g['name']) . '</b><br><span class="mut">' . h($g['basis']) . '</span></td><td>' . ($g['months'] ? h(kt_months_label((int)$g['months'])) . '以内ごと' : '—') . (!empty($g['months_note']) ? '<br><span class="mut">' . h($g['months_note']) . '</span>' : '') . '</td><td>' . h($rl) . '</td><td>' . h($g['form']) . '<br><span class="mut">' . h($g['keep_basis']) . '</span></td><td>' . h($g['opinion'] ?: '—') . '</td><td>' . h($g['report'] ?: '—') . '</td></tr>';
    }
    echo '</table></div><p class="mut">健診の時期は、どの業務も「雇入れの際、当該業務への配置替えの際、その後の定期」です（じん肺は就業時・定期・定期外）。</p>';
    echo '<h2 style="margin-top:14px">作業環境測定</h2><div class="scroll-x"><table><tr><th>種類</th><th>間隔</th><th>記録の保存</th><th>根拠</th><th>第3管理区分の措置</th></tr>';
    foreach (kt_measure_kinds() as $k) echo '<tr><td><b>' . h($k['name']) . '</b></td><td>' . h(kt_months_label((int)$k['months'])) . '以内ごと</td><td>' . (int)$k['keep'] . '年' . (isset($k['keep_special']) ? '（' . h($k['special_label']) . 'は' . (int)$k['keep_special'] . '年）' : '') . '</td><td>' . h($k['basis']) . '</td><td>' . h($k['k3'] ?: '—') . '</td></tr>';
    echo '</table></div><p class="mut">指定作業場の作業環境測定は、事業者が使用する作業環境測定士に行わせ、できないときは作業環境測定機関に委託します（作業環境測定法 第3条）。評価は「作業環境評価基準」（厚生労働大臣の告示）に従って第1〜第3管理区分に分けます。A測定・B測定・C測定・D測定の方法は「作業環境測定基準」（告示）で決まっています。告示の本文は e-Gov 法令API に無いため、この台帳では突き合わせていません（未確認）。</p>';
    echo '<h2 style="margin-top:14px">第3管理区分の場所の措置（令和6年4月施行の改正で加わった条文を含む）</h2><div class="scroll-x"><table><tr><th>記録すること</th><th>決まり（有機則の条番号で表示。特化則 第36条の3の2・鉛則 第52条の3の2・粉じん則 第26条の3の2 も同じ並び）</th></tr>';
    foreach (kt_k3_steps() as $s) echo '<tr><td><b>' . h($s['label']) . '</b></td><td>' . h($s['rule']) . '</td></tr>';
    echo '</table></div><p class="mut">石綿は、石綿則 第38条（点検と改善・効果の確認・呼吸用保護具・周知）のうち、改善の措置と結果の周知の2つを記録します。石綿則には作業環境管理専門家の意見・保護具の濃度測定・フィットテストの条文はありません。</p>';
    echo '<h2 style="margin-top:14px">個人ばく露測定と濃度基準値</h2><p class="mut">リスクアセスメント対象物のうち厚生労働大臣が定める物を扱う屋内作業場では、ばく露の程度を厚生労働大臣が定める濃度の基準以下にします（安衛則 第577条の2第2項）。ばく露の状況などの記録は1年を超えない期間ごとに作り、3年（がん原性物質は30年）保存します（同第11項）。作業環境測定法 第2条第3号は、個人ばく露測定を「作業環境測定のうち、作業環境における労働者の有害な因子へのばく露の程度を把握するために行うもの」と定めています。この台帳は測定の結果と濃度基準値を書いてあるとおりに記録するだけで、超えたかどうかの判定はしません。</p>';
    echo '<h2 style="margin-top:14px">確かめた法令と版</h2><ul class="mut">';
    foreach (kt_laws() as $k => $l) echo '<li><a href="' . h(kt_law_url($k)) . '" target="_blank" rel="noopener">' . h($l['name']) . '</a>（' . h($l['ver']) . '）</li>';
    echo '</ul><p class="mut">報告の電子申請と、改正前の様式による書面の経過措置は ' . h(KT_R6_DENSHI) . ' で確かめています。</p></div>';
    kt_foot();
}

/* ----- 作業員 ----- */
function kt_page_workers(): void
{
    $q = trim((string)($_GET['q'] ?? '')); $gy = (string)($_GET['g'] ?? ''); $all = !empty($_GET['all']);
    $sql = 'SELECT DISTINCT w.* FROM workers w LEFT JOIN assigns a ON a.worker_id = w.id WHERE 1'; $p = array();
    if (!$all) { $sql .= " AND (w.left_on = '' OR w.left_on > ?)"; $p[] = kt_today(); }
    if ($q !== '') { $sql .= ' AND (w.name LIKE ? OR w.kana LIKE ? OR w.emp_no LIKE ? OR w.dept LIKE ? OR a.substance LIKE ?)'; $l = '%' . $q . '%'; array_push($p, $l, $l, $l, $l, $l); }
    if ($gy !== '') { $sql .= " AND a.gyomu = ? AND (a.end_on = '' OR a.end_on > ?)"; array_push($p, $gy, kt_today()); }
    $ws = kt_all($sql . ' ORDER BY w.dept, w.kana, w.name', $p);
    kt_head('作業員と健診｜' . KT_NAME); kt_top('workers');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">作業員と健診</h1><span style="flex:1"></span><a class="btn sm" href="' . h(kt_u('worker_edit')) . '">＋ 作業員を足す</a><a class="btn gray sm" href="' . h(kt_u('import')) . '">CSV で取り込む</a><a class="btn gray sm" href="' . h(kt_u('csv', array('t' => 'workers'))) . '">CSV</a></div>'
       . '<form class="bar noprint" style="margin-top:10px" method="get"><input type="hidden" name="p" value="workers"><input type="search" name="q" value="' . h($q) . '" placeholder="氏名・社員番号・所属・物質"><select name="g"><option value="">業務（すべて）</option>';
    foreach (kt_gyomu() as $k => $g) echo '<option value="' . h($k) . '"' . ($gy === $k ? ' selected' : '') . '>' . h($g['name']) . '</option>';
    echo '</select><label class="c" style="margin:0"><input type="checkbox" name="all" value="1"' . ($all ? ' checked' : '') . '> 退職した人も</label><button class="btn gray sm">絞る</button></form>';
    echo '<div class="scroll-x" style="margin-top:8px"><table><tr><th>氏名</th><th>所属</th><th>従事している業務</th><th>次の健診の目安</th></tr>';
    foreach ($ws as $w) {
        $as = array_filter(kt_assigns((int)$w['id']), 'kt_assign_active'); $nx = array();
        foreach ($as as $a) { $n = kt_exam_next($a); if ($n['next'] !== '' || $n['lv'] === 'none') $nx[] = kt_lv($n['lv'], (string)$n['next']); }
        echo '<tr><td><a href="' . h(kt_u('worker', array('id' => $w['id']))) . '"><b>' . h($w['name']) . '</b></a>' . ($w['emp_no'] ? '<br><span class="mut">' . h($w['emp_no']) . '</span>' : '') . ($w['left_on'] !== '' && $w['left_on'] <= kt_today() ? ' <span class="lv gray">退職</span>' : '') . '</td><td>' . h($w['dept']) . '</td><td>' . h(implode('・', array_map(fn($a) => kt_g((string)$a['gyomu'])['name'] . ($a['substance'] ? '（' . $a['substance'] . '）' : ''), $as)) ?: '—') . '</td><td class="d">' . ($nx ? implode('<br>', $nx) : '—') . '</td></tr>';
    }
    echo '</table></div>' . (!$ws ? '<p class="mut">該当する作業員がいません。</p>' : '') . '</div>';
    kt_foot();
}
function kt_page_worker_edit(int $id): void
{
    $w = kt_get('workers', $id); if ($id && !$w) { kt_404(); return; }
    $err = ''; $v = $w ?: array();
    if (kt_post()) {
        [$v, $err] = kt_read(kt_spec('worker'), $_POST);
        if (!kt_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $w) { kt_exec('DELETE FROM exposures WHERE worker_id = ?', array($id)); kt_exec('DELETE FROM workers WHERE id = ?', array($id)); kt_go(kt_u('workers')); return; }
        if (!$err) { if ($w) kt_update('workers', $id, $v); else $id = kt_insert('workers', $v); kt_go(kt_u('worker', array('id' => $id))); return; }
    }
    kt_head(($w ? '作業員を直す' : '作業員を足す') . '｜' . KT_NAME); kt_top('workers');
    echo '<div class="card"><h1>' . ($w ? '作業員を直す' : '作業員を足す') . '</h1>' . kt_msgs('', $err) . '<form method="post">' . kt_csrf() . kt_fields(kt_spec('worker'), $v)
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h($w ? kt_u('worker', array('id' => $id)) : kt_u('workers')) . '">戻る</a>'
       . ($w ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'この作業員と、従事・健診・個人ばく露測定の記録を消します。記録には保存の義務があります（個人票は5年〜40年）。退職した人は消さずに「退職した日」を入れてください。消しますか？\')">消す</button>' : '') . '</p></form></div>';
    kt_foot();
}
function kt_page_worker(int $id): void
{
    $w = kt_get('workers', $id); if (!$w) { kt_404(); return; }
    $as = kt_assigns($id);
    kt_head($w['name'] . '｜' . KT_NAME); kt_top('workers');
    echo '<p class="mut" style="margin:4px 0"><a href="' . h(kt_u('workers')) . '">← 作業員と健診</a></p><div class="card"><div class="bar"><h1 style="margin:0">' . h($w['name']) . '</h1><span style="flex:1"></span><a class="btn gray sm" href="' . h(kt_u('worker_edit', array('id' => $id))) . '">直す</a></div>'
       . '<dl class="meta" style="margin-top:8px"><dt>フリガナ</dt><dd>' . h($w['kana']) . '</dd><dt>社員番号</dt><dd>' . h($w['emp_no']) . '</dd><dt>所属</dt><dd>' . h($w['dept']) . '</dd><dt>生年月日</dt><dd>' . h($w['birth']) . (kt_age((string)$w['birth']) !== null ? '（' . kt_age((string)$w['birth']) . '歳）' : '') . ' ' . h($w['sex']) . '</dd><dt>雇入年月日</dt><dd>' . h($w['hired_on']) . '</dd>' . ($w['left_on'] ? '<dt>退職した日</dt><dd>' . h($w['left_on']) . '</dd>' : '') . '</dl></div>';
    echo '<div class="card"><div class="bar"><h2 style="margin:0">従事する業務と次の健診</h2><span style="flex:1"></span><a class="btn sm" href="' . h(kt_u('assign_edit', array('worker' => $id))) . '">＋ 業務を足す</a></div>';
    if (!$as) echo '<p class="mut" style="margin-top:8px">業務がまだありません。特殊健康診断が要る業務に従事する人は「＋ 業務を足す」で入れてください。</p>';
    foreach ($as as $a) {
        $g = kt_g((string)$a['gyomu']); $n = kt_exam_next($a); $act = kt_assign_active($a);
        echo '<details class="box"' . ($act ? ' open' : '') . '><summary><b>' . h($g['name']) . '</b>' . ($a['substance'] ? '：' . h($a['substance']) : '') . '　<span class="mut">' . h($a['start_on']) . '〜' . h($a['end_on']) . ($act ? '' : '（終わった）') . '</span></summary>'
           . '<div class="grid2" style="margin-top:8px"><dl class="meta"><dt>作業場所</dt><dd>' . h($a['pname'] ?: '—') . '</dd><dt>根拠</dt><dd>' . h($g['basis']) . '</dd>' . ((int)$a['special'] && isset($g['special']) ? '<dt>印</dt><dd>' . h($g['special']['label']) . ((int)$a['keep5'] ? '<br>' . h(KT_KEEP5_LABEL) : '') . '</dd>' : '') . '<dt>次の健診の目安</dt><dd>' . ($act ? kt_lv($n['lv'], (string)$n['next']) . '<br><span class="mut">' . h($n['note']) . '</span>' : '従事が終わっています') . '</dd></dl>';
        if ($n['relax']['state'] !== 'na') {
            echo '<div><b style="font-size:13.5px">1年以内ごとにできる条件の目安（' . h($g['relax_basis']) . '）</b><ul class="chk">';
            foreach ($n['relax']['checks'] as $c) echo '<li>' . ($c[1] === true ? '<span class="lv ok">満たす</span>' : ($c[1] === false ? '<span class="lv near">満たさない</span>' : '<span class="lv gray">分からない</span>')) . ' ' . h($c[0]) . '<br><span class="mut">' . h($c[2]) . '</span></li>';
            echo '</ul><p class="mut">' . ($n['relax']['state'] === 'ok' ? '条件を満たす目安です。' : '条件を満たす目安は出ていません。') . '「新たな異常所見があるか」は医師が判断します。最終判断は産業医・衛生管理者が行います。</p></div>';
        } elseif ($n['relax']['why'] !== '' && $g['relax'] !== '') echo '<p class="mut">' . h($n['relax']['why']) . '</p>';
        echo '</div><p class="noprint" style="margin:8px 0"><a class="btn sm" href="' . h(kt_u('exam_edit', array('worker' => $id, 'assign' => $a['id']))) . '">＋ 健診の結果を入れる</a> <a class="btn gray sm" target="_blank" href="' . h(kt_u('print', array('f' => 'kojin', 'id' => $a['id']))) . '">個人票を印刷</a> <a class="btn gray sm" href="' . h(kt_u('assign_edit', array('id' => $a['id']))) . '">業務を直す</a></p>';
        $es = kt_exams_of((int)$a['id']);
        if ($es) {
            echo '<div class="scroll-x"><table><tr><th>実施日</th><th>種類</th><th>医療機関</th><th>結果</th><th>医師の意見</th><th>事後措置</th><th>報告</th><th>保存の期限の目安</th></tr>';
            foreach ($es as $e) { $kp = kt_exam_keep($e, $a); echo '<tr><td class="d"><a href="' . h(kt_u('exam_edit', array('id' => $e['id']))) . '">' . h($e['done_on']) . '</a></td><td>' . h(kt_exam_kinds()[$e['kind']] ?? $e['kind']) . '</td><td>' . h($e['clinic']) . '</td><td>' . kt_finding_tag((string)$e['finding']) . ($e['jinpai_kanri'] ? '<br>' . h(kt_jinpai_kanri()[$e['jinpai_kanri']] ?? '') : '') . ($e['finding_detail'] ? '<br><span class="mut">' . h(mb_strimwidth((string)$e['finding_detail'], 0, 60, '…')) . '</span>' : '') . '</td><td>' . h($e['opinion']) . ($e['opinion_on'] ? '<br><span class="mut">' . h($e['opinion_on']) . '</span>' : '') . '</td><td>' . h(mb_strimwidth((string)$e['measures'], 0, 60, '…')) . '</td><td class="d">' . h($e['kind'] === 'teiki' ? ($e['reported_on'] ?: 'まだ') : '—') . '</td><td class="d">' . h($kp['until'] ?: $kp['label']) . '</td></tr>'; }
            echo '</table></div>';
        }
        echo '</details>';
    }
    echo '</div>';
    $xs = kt_all('SELECT x.*, p.name pname FROM exposures x LEFT JOIN places p ON p.id = x.place_id WHERE x.worker_id = ? ORDER BY x.measured_on DESC', array($id));
    echo '<div class="card"><div class="bar"><h2 style="margin:0">個人ばく露測定</h2><span style="flex:1"></span><a class="btn gray sm" href="' . h(kt_u('exposure_edit', array('worker' => $id))) . '">＋ 記録する</a></div>';
    if ($xs) { echo '<div class="scroll-x" style="margin-top:8px"><table><tr><th>測定日</th><th>物質</th><th>結果（書いてあるとおり）</th><th>濃度基準値（記録）</th><th>作業場所</th></tr>'; foreach ($xs as $x) echo '<tr><td class="d"><a href="' . h(kt_u('exposure_edit', array('id' => $x['id']))) . '">' . h($x['measured_on']) . '</a></td><td>' . h($x['substance']) . '</td><td>' . h($x['value']) . '</td><td>' . h($x['standard']) . '</td><td>' . h($x['pname']) . '</td></tr>'; echo '</table></div>'; }
    else echo '<p class="mut" style="margin-top:8px">記録はありません。</p>';
    echo '</div>';
    kt_foot();
}
/** クロム酸等の保存5年の印（特化則 第40条第2項の括弧書き）を使う業務か。 */
function kt_keep5_gyomu(string $gyomu): bool { return in_array($gyomu, array('tokka', 'tokka_past'), true); }
function kt_special_label(string $gyomu): string { return kt_g($gyomu)['special']['label'] ?? ''; }
function kt_page_assign_edit(int $id): void
{
    $a = kt_get('assigns', $id); if ($id && !$a) { kt_404(); return; }
    $wid = $a ? (int)$a['worker_id'] : (int)($_GET['worker'] ?? 0); $w = kt_get('workers', $wid); if (!$w) { kt_404(); return; }
    $err = ''; $v = $a ?: array('start_on' => $w['hired_on']);
    if (kt_post()) {
        [$v, $err] = kt_read(kt_spec('assign'), $_POST);
        if (!kt_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $a) { kt_exec('DELETE FROM exams WHERE assign_id = ?', array($id)); kt_exec('DELETE FROM assigns WHERE id = ?', array($id)); kt_go(kt_u('worker', array('id' => $wid))); return; }
        if (!$err && kt_special_label((string)$v['gyomu']) === '') $v['special'] = 0;
        if (!$err && !kt_keep5_gyomu((string)$v['gyomu'])) $v['keep5'] = 0;
        if (!$err && (int)$v['keep5'] && !(int)$v['special']) $err = 'クロム酸等は特別管理物質です。「' . kt_special_label((string)$v['gyomu']) . '」の印も付けてください。';
        if (!$err && $v['end_on'] !== '' && $v['end_on'] < $v['start_on']) $err = '従事しなくなった日が、従事した日より前になっています。';
        if (!$err) { if ($a) kt_update('assigns', $id, $v); else kt_insert('assigns', $v + array('worker_id' => $wid)); kt_go(kt_u('worker', array('id' => $wid))); return; }
    }
    $sp = array(); foreach (kt_gyomu() as $k => $g) if (isset($g['special'])) $sp[$k] = $g['special']['label'];
    kt_head(($a ? '業務を直す' : '業務を足す') . '｜' . KT_NAME); kt_top('workers');
    echo '<div class="card"><h1>' . ($a ? '業務を直す' : '業務を足す') . '</h1><p class="mut">' . h($w['name']) . '</p>' . kt_msgs('', $err) . '<form method="post">' . kt_csrf() . kt_fields(kt_spec('assign'), $v, array('special' => kt_special_label((string)($v['gyomu'] ?? '')) ?: '（業務ごとの印）'))
       . '<p class="mut">業務ごとの印：' . h(implode('／', array_map(fn($k, $l) => kt_g($k)['name'] . '＝' . $l, array_keys($sp), $sp))) . '。当てはまらない業務では印を付けても使いません。</p>'
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h(kt_u('worker', array('id' => $wid))) . '">戻る</a>'
       . ($a ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'この業務と、結び付いた健診の記録を消します。従事が終わっただけなら「従事しなくなった日」を入れてください。消しますか？\')">消す</button>' : '') . '</p></form>'
       . '<script>(function(){var s=document.getElementById("f_gyomu"),c=document.querySelector("input[name=special]"),m=' . json_encode($sp, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . ';if(!s||!c)return;var q=document.querySelector("input[name=keep5]");function f(){if(q)q.parentNode.parentNode.hidden=["tokka","tokka_past"].indexOf(s.value)<0;var l=c.parentNode.querySelector("span");c.parentNode.parentNode.hidden=!m[s.value];if(m[s.value])l.textContent=m[s.value]}s.onchange=f;f()})();</script></div>';
    kt_foot();
}
function kt_page_exam_edit(int $id): void
{
    $e = kt_get('exams', $id); if ($id && !$e) { kt_404(); return; }
    $wid = $e ? (int)$e['worker_id'] : (int)($_GET['worker'] ?? 0); $w = kt_get('workers', $wid); if (!$w) { kt_404(); return; }
    $err = ''; $v = $e ?: array('assign_id' => (int)($_GET['assign'] ?? 0), 'kind' => 'teiki', 'done_on' => kt_today());
    if (kt_post()) {
        [$v, $err] = kt_read(kt_spec('exam'), $_POST);
        if (!kt_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $e) { kt_exec('DELETE FROM exams WHERE id = ?', array($id)); kt_go(kt_u('worker', array('id' => $wid))); return; }
        $as = kt_get('assigns', (int)$v['assign_id']);
        if (!$err && (!$as || (int)$as['worker_id'] !== $wid)) $err = '業務を選んでください。';
        if (!$err) { if ($e) kt_update('exams', $id, $v); else kt_insert('exams', $v + array('worker_id' => $wid)); kt_go(kt_u('worker', array('id' => $wid))); return; }
    }
    $a = kt_get('assigns', (int)($v['assign_id'] ?? 0)); $g = $a ? kt_g((string)$a['gyomu']) : null;
    kt_head(($e ? '健診の記録を直す' : '健診の結果を入れる') . '｜' . KT_NAME); kt_top('workers');
    echo '<div class="card"><h1>' . ($e ? '健診の記録を直す' : '健診の結果を入れる') . '</h1><p class="mut">' . h($w['name']) . ($g ? '・' . h($g['name']) : '') . '</p>' . kt_msgs('', $err);
    if ($g && $g['opinion'] !== '') echo '<div class="info">所見があったときの医師の意見聴取：' . h($g['opinion']) . '。個人票：' . h($g['form']) . '（' . h($g['keep_basis']) . '）。</div>';
    echo '<form method="post">' . kt_csrf() . kt_fields(kt_spec('exam'), $v, array('worker' => $wid))
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h(kt_u('worker', array('id' => $wid))) . '">戻る</a>'
       . ($e ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'この健診の記録を消します。個人票には保存の義務があります。消しますか？\')">消す</button>' : '') . '</p></form></div>';
    kt_foot();
}

/* ----- 作業場所と測定 ----- */
function kt_page_places(): void
{
    $ps = kt_all('SELECT * FROM places ORDER BY name');
    kt_head('作業場所と測定｜' . KT_NAME); kt_top('places');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">作業場所と作業環境測定</h1><span style="flex:1"></span><a class="btn sm" href="' . h(kt_u('place_edit')) . '">＋ 作業場所を足す</a><a class="btn gray sm" target="_blank" href="' . h(kt_u('print', array('f' => 'sokutei'))) . '">測定の記録を印刷</a><a class="btn gray sm" href="' . h(kt_u('csv', array('t' => 'meas'))) . '">CSV</a></div>';
    echo '<div class="scroll-x" style="margin-top:8px"><table><tr><th>単位作業場所</th><th>種類・物質</th><th>いちばん新しい評価</th><th>前回の測定</th><th>次の測定の目安</th><th class="n">従事している人</th></tr>';
    foreach ($ps as $p) {
        $n = kt_meas_next($p); $cnt = (int)kt_one("SELECT COUNT(DISTINCT worker_id) n FROM assigns WHERE place_id = ? AND (end_on = '' OR end_on > ?)", array((int)$p['id'], kt_today()))['n'];
        echo '<tr><td><a href="' . h(kt_u('place', array('id' => $p['id']))) . '"><b>' . h($p['name']) . '</b></a><br><span class="mut">' . h($p['building']) . '</span></td><td>' . h(kt_mk((string)$p['kind'])['name']) . '<br><span class="mut">' . h($p['substances']) . '</span></td><td>' . (kt_mk((string)$p['kind'])['kanri'] ? kt_kanri_tag((string)$n['kanri']) : '—') . '</td><td class="d">' . h($n['last']['measured_on'] ?? '—') . '</td><td class="d">' . kt_lv((string)$n['lv'], (string)$n['next']) . '</td><td class="n">' . $cnt . '</td></tr>';
    }
    echo '</table></div>' . (!$ps ? '<p class="mut">作業場所がまだありません。作業環境測定の単位作業場所ごとに足してください。</p>' : '') . '</div>';
    kt_foot();
}
function kt_place_special(string $kind): string
{
    if ($kind === 'denri') return '放射線装置を固定して使い、使い方と遮蔽物の位置が一定／3.7ギガベクレル以下の放射性物質を装備した機器を使う（線量当量率は6月以内ごと）';
    return kt_mk($kind)['special_label'] ?? '';
}
function kt_page_place_edit(int $id): void
{
    $p = kt_get('places', $id); if ($id && !$p) { kt_404(); return; }
    $err = ''; $v = $p ?: array();
    if (kt_post()) {
        [$v, $err] = kt_read(kt_spec('place'), $_POST);
        if (!kt_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $p) { kt_exec('UPDATE assigns SET place_id = NULL WHERE place_id = ?', array($id)); kt_exec('UPDATE exposures SET place_id = NULL WHERE place_id = ?', array($id)); kt_exec('DELETE FROM places WHERE id = ?', array($id)); kt_go(kt_u('places')); return; }
        if (!$err && kt_place_special((string)$v['kind']) === '') $v['special'] = 0;
        if (!$err) { if ($p) kt_update('places', $id, $v); else $id = kt_insert('places', $v); kt_go(kt_u('place', array('id' => $id))); return; }
    }
    $sp = array(); foreach (array_keys(kt_measure_kinds()) as $k) if (kt_place_special($k) !== '') $sp[$k] = kt_place_special($k);
    kt_head(($p ? '作業場所を直す' : '作業場所を足す') . '｜' . KT_NAME); kt_top('places');
    echo '<div class="card"><h1>' . ($p ? '作業場所を直す' : '作業場所を足す') . '</h1>' . kt_msgs('', $err) . '<form method="post">' . kt_csrf() . kt_fields(kt_spec('place'), $v, array('special' => kt_place_special((string)($v['kind'] ?? '')) ?: '（種類ごとの印）'))
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h($p ? kt_u('place', array('id' => $id)) : kt_u('places')) . '">戻る</a>'
       . ($p ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'この作業場所と測定の記録を消します。測定の記録には保存の義務があります（3年〜40年）。消しますか？\')">消す</button>' : '') . '</p></form>'
       . '<script>(function(){var s=document.getElementById("f_kind"),c=document.querySelector("input[name=special]"),m=' . json_encode($sp, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . ';if(!s||!c)return;function f(){var l=c.parentNode.querySelector("span");c.parentNode.parentNode.hidden=!m[s.value];if(m[s.value])l.textContent=m[s.value]}s.onchange=f;f()})();</script></div>';
    kt_foot();
}
function kt_page_place(int $id): void
{
    $p = kt_get('places', $id); if (!$p) { kt_404(); return; }
    $k = kt_mk((string)$p['kind']); $n = kt_meas_next($p); $ms = kt_meas_of($id);
    kt_head($p['name'] . '｜' . KT_NAME); kt_top('places');
    echo '<p class="mut" style="margin:4px 0"><a href="' . h(kt_u('places')) . '">← 作業場所と測定</a></p><div class="card"><div class="bar"><h1 style="margin:0">' . h($p['name']) . '</h1><span style="flex:1"></span><a class="btn gray sm" href="' . h(kt_u('place_edit', array('id' => $id))) . '">直す</a></div>'
       . '<dl class="meta" style="margin-top:8px"><dt>測定の種類</dt><dd>' . h($k['name']) . '（' . h(kt_months_label((int)$n['months'])) . '以内ごと・記録は' . kt_meas_keep(array('measured_on' => kt_today()), $p)['years'] . '年保存：' . h($k['basis']) . '）</dd><dt>物質</dt><dd>' . h($p['substances']) . '</dd><dt>建屋・場所</dt><dd>' . h($p['building']) . '</dd><dt>いちばん新しい評価</dt><dd>' . ($k['kanri'] ? kt_kanri_tag((string)$n['kanri']) : '—') . '</dd><dt>次の測定の目安</dt><dd>' . kt_lv((string)$n['lv'], (string)$n['next']) . '' . ($n['note'] !== '' ? '<br><span class="mut">' . h($n['note']) . '</span>' : '') . '</dd></dl></div>';
    if (!empty($n['k3'])) {
        $r = kt_one('SELECT * FROM k3 WHERE meas_id = ?', array((int)$n['k3']['id'])) ?: array();
        echo '<div class="card" style="border-color:#eab6b6"><div class="bar"><h2 style="margin:0">第3管理区分の措置（' . h($n['k3']['measured_on']) . ' の評価）</h2><span style="flex:1"></span><a class="btn sm" href="' . h(kt_u('k3_edit', array('meas' => $n['k3']['id']))) . '">措置を記録する</a></div><div class="scroll-x" style="margin-top:8px"><table><tr><th>記録すること</th><th>記録</th><th>決まり（短くしたもの）</th></tr>';
        foreach (kt_k3_steps() as $key => $s) { if ($p['kind'] === 'sekimen' && !in_array($key, array('kaizen_on', 'shuchi_on'), true)) continue; echo '<tr><td><b>' . h($s['label']) . '</b></td><td class="d">' . h(($r[$key] ?? '') ?: '—') . '</td><td class="mut">' . h($s['rule']) . '</td></tr>'; }
        echo '</table></div><p class="mut">根拠：' . h($k['k3']) . '。条番号は有機則で表示しています。</p>';
        foreach (kt_k3_places() as $x) if ((int)$x['p']['id'] === $id && ($x['sampling_next'] || $x['fit_next'])) echo '<div class="info">次の「保護具を選ぶための濃度の測定」の目安：' . h($x['sampling_next'] ?: '—') . '　次の「装着の確認」の目安：' . h($x['fit_next'] ?: '—') . '</div>';
        echo '</div>';
    }
    echo '<div class="card"><div class="bar"><h2 style="margin:0">測定と評価の記録</h2><span style="flex:1"></span><a class="btn sm" href="' . h(kt_u('meas_edit', array('place' => $id))) . '">＋ 測定を記録する</a><a class="btn gray sm" target="_blank" href="' . h(kt_u('print', array('f' => 'sokutei', 'id' => $id))) . '">印刷</a></div>';
    if ($ms) {
        echo '<div class="scroll-x" style="margin-top:8px"><table><tr><th>測定日</th><th>物質</th><th>方法</th><th>結果</th><th>管理区分</th><th>測定した機関・実施者</th><th>措置の概要</th><th>保存の期限の目安</th></tr>';
        foreach ($ms as $m) echo '<tr><td class="d"><a href="' . h(kt_u('meas_edit', array('id' => $m['id']))) . '">' . h($m['measured_on']) . '</a></td><td>' . h($m['substance']) . '</td><td>' . h(kt_methods()[$m['method']] ?? '') . '</td><td>' . h(trim($m['result_1'] . ' / ' . $m['result_2'], ' /')) . '</td><td>' . ($k['kanri'] ? kt_kanri_tag((string)$m['kanri']) : '—') . '</td><td>' . h($m['org']) . '<br><span class="mut">' . h($m['measurer']) . '</span></td><td>' . h(mb_strimwidth((string)$m['measures'], 0, 60, '…')) . '</td><td class="d">' . h(kt_meas_keep($m, $p)['until']) . '</td></tr>';
        echo '</table></div>';
    } else echo '<p class="mut" style="margin-top:8px">測定の記録がありません。</p>';
    echo '</div>';
    $ws = kt_all("SELECT a.*, w.name wname FROM assigns a JOIN workers w ON w.id = a.worker_id WHERE a.place_id = ? AND (a.end_on = '' OR a.end_on > ?) ORDER BY w.kana", array($id, kt_today()));
    echo '<div class="card"><h2>この場所で従事している人</h2>' . ($ws ? '<p>' . implode('、', array_map(fn($a) => '<a href="' . h(kt_u('worker', array('id' => $a['worker_id']))) . '">' . h($a['wname']) . '</a>（' . h(kt_g((string)$a['gyomu'])['name']) . '）', $ws)) . '</p>' : '<p class="mut">業務の「作業場所」でこの場所を選んだ人がいません。</p>') . '</div>';
    kt_foot();
}
function kt_page_meas_edit(int $id): void
{
    $m = kt_get('meas', $id); if ($id && !$m) { kt_404(); return; }
    $pid = $m ? (int)$m['place_id'] : (int)($_GET['place'] ?? 0); $p = kt_get('places', $pid); if (!$p) { kt_404(); return; }
    $last = kt_one('SELECT * FROM meas WHERE place_id = ? ORDER BY measured_on DESC LIMIT 1', array($pid));
    $err = ''; $v = $m ?: array('measured_on' => kt_today(), 'substance' => $p['substances'], 'org' => $last['org'] ?? '', 'method' => $last['method'] ?? 'AB', 'point' => $last['point'] ?? '');
    if (kt_post()) {
        [$v, $err] = kt_read(kt_spec('meas'), $_POST);
        if (!kt_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $m) { kt_exec('DELETE FROM meas WHERE id = ?', array($id)); kt_go(kt_u('place', array('id' => $pid))); return; }
        if (!$err) { if ($m) kt_update('meas', $id, $v); else $id = kt_insert('meas', $v + array('place_id' => $pid)); kt_go(kt_u('place', array('id' => $pid))); return; }
    }
    kt_head(($m ? '測定の記録を直す' : '測定を記録する') . '｜' . KT_NAME); kt_top('places');
    echo '<div class="card"><h1>' . ($m ? '測定の記録を直す' : '測定を記録する') . '</h1><p class="mut">' . h($p['name']) . '（' . h(kt_mk((string)$p['kind'])['name']) . '）</p>' . kt_msgs('', $err)
       . '<div class="info">記録する事項は、測定日時・測定方法・測定箇所・測定条件・測定結果・測定を実施した者の氏名・措置の概要と、評価日時・評価箇所・評価結果・評価を実施した者の氏名です（有機則 第28条第3項・第28条の2第2項 など）。管理区分は測定機関の評価をそのまま入れてください。この台帳は値から管理区分を決めません。</div>'
       . '<form method="post">' . kt_csrf() . kt_fields(kt_spec('meas'), $v)
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h(kt_u('place', array('id' => $pid))) . '">戻る</a>'
       . ($m ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'この測定の記録を消します。消しますか？\')">消す</button>' : '') . '</p></form></div>';
    kt_foot();
}
function kt_page_k3_edit(int $mid): void
{
    $mid = $mid ?: (int)($_GET['meas'] ?? 0); $m = kt_get('meas', $mid); if (!$m) { kt_404(); return; }
    $p = kt_get('places', (int)$m['place_id']); $r = kt_one('SELECT * FROM k3 WHERE meas_id = ?', array($mid));
    $err = ''; $v = $r ?: array();
    if (kt_post()) {
        [$v, $err] = kt_read(kt_spec('k3'), $_POST);
        if (!kt_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        if (!$err) { if ($r) kt_update('k3', (int)$r['id'], $v); else kt_insert('k3', $v + array('meas_id' => $mid)); kt_go(kt_u('place', array('id' => $p['id']))); return; }
    }
    kt_head('第3管理区分の措置｜' . KT_NAME); kt_top('places');
    echo '<div class="card"><h1>第3管理区分の措置を記録する</h1><p class="mut">' . h($p['name']) . '・' . h($m['measured_on']) . ' の評価（' . h(kt_kanri()[$m['kanri']] ?? '') . '）</p>' . kt_msgs('', $err)
       . '<div class="info">根拠：' . h(kt_mk((string)$p['kind'])['k3']) . '。専門家が「困難」と判断したとき、または改善後の評価もなお第3管理区分のときは、保護具を選ぶための濃度の測定（6月以内ごと）・装着の確認（1年以内ごと）・保護具着用管理責任者の選任・周知が要ります。' . ($p['kind'] === 'sekimen' ? '石綿則には作業環境管理専門家の条文はありません（第38条まで）。' : '') . '</div>'
       . '<form method="post">' . kt_csrf() . kt_fields(kt_spec('k3'), $v)
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h(kt_u('place', array('id' => $p['id']))) . '">戻る</a></p></form></div>';
    kt_foot();
}

/* ----- 個人ばく露測定 ----- */
function kt_page_exposures(): void
{
    $xs = kt_all('SELECT x.*, w.name wname, w.dept, p.name pname FROM exposures x JOIN workers w ON w.id = x.worker_id LEFT JOIN places p ON p.id = x.place_id ORDER BY x.measured_on DESC');
    kt_head('個人ばく露測定｜' . KT_NAME); kt_top('exposures');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">個人ばく露測定</h1><span style="flex:1"></span><a class="btn sm" href="' . h(kt_u('exposure_edit')) . '">＋ 記録する</a><a class="btn gray sm" href="' . h(kt_u('csv', array('t' => 'exposures'))) . '">CSV</a></div>'
       . '<p class="mut" style="margin-top:6px">濃度基準値が定められた物を扱う屋内作業場で、労働者のばく露の程度を確かめた記録です（安衛則 第577条の2第2項・第11項）。測定の結果と濃度基準値は書いてあるとおりに残すだけで、超えたかどうかの判定はしません。判断は化学物質管理者・産業医が行います。</p>';
    if ($xs) {
        echo '<div class="scroll-x"><table><tr><th>測定日</th><th>氏名</th><th>物質</th><th>時間の区分</th><th>結果</th><th>濃度基準値（記録）</th><th>作業場所</th><th>措置</th></tr>';
        foreach ($xs as $x) echo '<tr><td class="d"><a href="' . h(kt_u('exposure_edit', array('id' => $x['id']))) . '">' . h($x['measured_on']) . '</a></td><td><a href="' . h(kt_u('worker', array('id' => $x['worker_id']))) . '">' . h($x['wname']) . '</a></td><td>' . h($x['substance']) . '</td><td>' . h(kt_sampling()[$x['sampling']] ?? '') . '</td><td>' . h($x['value']) . '</td><td>' . h($x['standard']) . '</td><td>' . h($x['pname']) . '</td><td>' . h(mb_strimwidth((string)$x['measures'], 0, 50, '…')) . '</td></tr>';
        echo '</table></div>';
    } else echo '<p class="mut">記録はありません。</p>';
    echo '</div>';
    kt_foot();
}
function kt_page_exposure_edit(int $id): void
{
    $x = kt_get('exposures', $id); if ($id && !$x) { kt_404(); return; }
    $err = ''; $v = $x ?: array('worker_id' => (int)($_GET['worker'] ?? 0), 'measured_on' => kt_today(), 'sampling' => '8h');
    if (kt_post()) {
        [$v, $err] = kt_read(kt_spec('exposure'), $_POST);
        if (!kt_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $x) { kt_exec('DELETE FROM exposures WHERE id = ?', array($id)); kt_go(kt_u('exposures')); return; }
        if (!$err && !kt_get('workers', (int)$v['worker_id'])) $err = '測定した人を選んでください。';
        if (!$err) { if ($x) kt_update('exposures', $id, $v); else kt_insert('exposures', $v); kt_go(kt_u('exposures')); return; }
    }
    kt_head('個人ばく露測定｜' . KT_NAME); kt_top('exposures');
    echo '<div class="card"><h1>' . ($x ? '個人ばく露測定の記録を直す' : '個人ばく露測定を記録する') . '</h1>' . kt_msgs('', $err) . '<form method="post">' . kt_csrf() . kt_fields(kt_spec('exposure'), $v)
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h(kt_u('exposures')) . '">戻る</a>'
       . ($x ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'この記録を消します。消しますか？\')">消す</button>' : '') . '</p></form></div>';
    kt_foot();
}

/* ----- 期限の一覧 ----- */
function kt_page_due(): void
{
    $ex = kt_due_exams(); $op = kt_due_opinions(); $rp = kt_due_reports(); $ms = kt_due_meas(); $k3 = kt_k3_places(); $jr = kt_jinpai_report();
    kt_head('期限の一覧｜' . KT_NAME); kt_top('due');
    $csv = fn(string $t) => '<a class="btn gray sm noprint" href="' . h(kt_u('csv', array('t' => $t))) . '">CSV</a>';
    $hd = fn(string $id, string $t, int $n, string $c) => '<div class="card" id="' . $id . '"><div class="bar"><h2 style="margin:0">' . h($t) . '（' . $n . '）</h2><span style="flex:1"></span>' . $c . '</div>';
    echo '<div class="card"><div class="bar"><h1 style="margin:0">期限の一覧</h1><span style="flex:1"></span><button class="btn gray sm noprint" onclick="print()">印刷</button><a class="btn gray sm noprint" href="' . h(kt_u('csv', array('t' => 'due'))) . '">まとめて CSV</a></div><p class="mut" style="margin-top:6px">' . h(KT_ORG_NAME) . '・' . h(kt_today()) . ' 現在。「近い」は ' . kt_soon_days() . '日以内（設定）。退職した人・従事が終わった業務は数えません。条文で確かめた間隔から出した目安で、最終判断は産業医・衛生管理者が行います。</p></div>';
    echo $hd('exam', '特殊健康診断の期限が過ぎた・近い・記録が無い', count($ex), $csv('due_exam'));
    if ($ex) { echo '<div class="scroll-x"><table><tr><th>次の期限の目安</th><th>氏名</th><th>業務・物質</th><th>前回</th><th>数え方</th></tr>'; foreach ($ex as $x) echo '<tr><td class="d">' . kt_lv($x['n']['lv'], (string)$x['n']['next']) . '</td><td><a href="' . h(kt_u('worker', array('id' => $x['a']['worker_id']))) . '">' . h($x['a']['wname']) . '</a><br><span class="mut">' . h($x['a']['dept']) . '</span></td><td>' . h(kt_g((string)$x['a']['gyomu'])['name']) . '<br><span class="mut">' . h($x['a']['substance']) . '</span></td><td class="d">' . h($x['n']['base']['done_on'] ?? '—') . '</td><td class="mut">' . h($x['n']['note']) . '</td></tr>'; echo '</table></div>'; } else echo '<p class="mut">ありません。</p>';
    echo '</div>' . $hd('opinion', '医師の意見をまだ聴いていない健診（所見あり・要再検査）', count($op), $csv('due_opinion'));
    if ($op) { echo '<div class="scroll-x"><table><tr><th>意見聴取の期限の目安</th><th>氏名</th><th>業務</th><th>健診の日</th><th>結果</th></tr>'; foreach ($op as $x) echo '<tr><td class="d">' . kt_lv($x['lv'], $x['due']) . '</td><td><a href="' . h(kt_u('exam_edit', array('id' => $x['e']['id']))) . '">' . h($x['e']['wname']) . '</a></td><td>' . h(kt_g((string)$x['e']['gyomu'])['name']) . '<br><span class="mut">' . h(kt_g((string)$x['e']['gyomu'])['opinion']) . '</span></td><td class="d">' . h($x['e']['done_on']) . '</td><td>' . kt_finding_tag((string)$x['e']['finding']) . '</td></tr>'; echo '</table></div>'; } else echo '<p class="mut">ありません。</p>';
    echo '</div>' . $hd('report', '労働基準監督署への結果の報告がまだ', count($rp) + ($jr && $jr['done'] === '' ? 1 : 0), '<a class="btn gray sm noprint" href="' . h(kt_u('reports')) . '">結果の報告へ</a>');
    if ($rp || ($jr && $jr['done'] === '')) { echo '<div class="scroll-x"><table><tr><th>期限</th><th>業務</th><th>健診の日</th><th class="n">人数</th></tr>'; if ($jr && $jr['done'] === '') echo '<tr><td class="d">' . kt_lv(kt_level($jr['due'], kt_soon_days()) ?: 'ok', $jr['due']) . '</td><td>じん肺に関する健康管理の実施状況（' . $jr['year'] . '年12月31日現在）</td><td>—</td><td class="n">' . $jr['people'] . '</td></tr>'; foreach ($rp as $r) echo '<tr><td>遅滞なく</td><td>' . h(kt_g((string)$r['gyomu'])['name']) . '</td><td class="d">' . h($r['first'] === $r['last'] ? $r['first'] : $r['first'] . '〜' . $r['last']) . '</td><td class="n">' . count($r['ids']) . '</td></tr>'; echo '</table></div>'; } else echo '<p class="mut">ありません。</p>';
    echo '</div>' . $hd('meas', '作業環境測定の期限が過ぎた・近い・記録が無い場所', count($ms), $csv('due_meas'));
    if ($ms) { echo '<div class="scroll-x"><table><tr><th>次の測定の目安</th><th>作業場所</th><th>種類</th><th>前回</th><th>いちばん新しい評価</th></tr>'; foreach ($ms as $x) echo '<tr><td class="d">' . kt_lv((string)$x['n']['lv'], (string)$x['n']['next']) . '</td><td><a href="' . h(kt_u('place', array('id' => $x['p']['id']))) . '">' . h($x['p']['name']) . '</a></td><td>' . h(kt_mk((string)$x['p']['kind'])['name']) . '（' . h(kt_months_label((int)$x['n']['months'])) . '以内ごと）</td><td class="d">' . h($x['n']['last']['measured_on'] ?? '—') . '</td><td>' . (kt_mk((string)$x['p']['kind'])['kanri'] ? kt_kanri_tag((string)$x['n']['kanri']) : '—') . '</td></tr>'; echo '</table></div>'; } else echo '<p class="mut">ありません。</p>';
    echo '</div>' . $hd('k3', '第3管理区分の場所と措置の記録', count($k3), $csv('due_k3'));
    if ($k3) { echo '<div class="scroll-x"><table><tr><th>作業場所</th><th>評価した測定</th><th>まだ記録していないこと</th><th>保護具を選ぶための測定の目安</th><th>装着の確認の目安</th></tr>'; foreach ($k3 as $x) echo '<tr><td><a href="' . h(kt_u('place', array('id' => $x['p']['id']))) . '">' . h($x['p']['name']) . '</a></td><td class="d">' . h($x['m']['measured_on']) . '</td><td>' . h($x['todo'] ? implode('・', $x['todo']) : '記録はそろっています') . '</td><td class="d">' . ($x['sampling_next'] ? kt_lv(kt_level($x['sampling_next'], kt_soon_days()) ?: 'ok', $x['sampling_next']) : '—') . '</td><td class="d">' . ($x['fit_next'] ? kt_lv(kt_level($x['fit_next'], kt_soon_days()) ?: 'ok', $x['fit_next']) : '—') . '</td></tr>'; echo '</table></div>'; } else echo '<p class="mut">ありません。</p>';
    echo '</div>';
    kt_foot();
}

/* ----- 結果の報告 ----- */
function kt_page_reports(): void
{
    $msg = '';
    if (kt_post() && kt_csrf_ok()) {
        $d = kt_date((string)($_POST['reported_on'] ?? ''));
        if ($d === '') $msg = '';
        elseif (!empty($_POST['jinpai_year'])) { kt_set('jinpai_rep_' . (int)$_POST['jinpai_year'], $d); $msg = 'じん肺の報告をした日を記録しました。'; }
        else { $ids = array_map('intval', explode(',', (string)($_POST['ids'] ?? ''))); foreach ($ids as $i) if ($i) kt_exec("UPDATE exams SET reported_on = ?, updated_at = ? WHERE id = ? AND kind = 'teiki'", array($d, kt_now(), $i)); $msg = count($ids) . '件の健診に、報告した日を記録しました。'; }
    }
    $rp = kt_due_reports(); $jr = kt_jinpai_report();
    kt_head('結果の報告｜' . KT_NAME); kt_top('reports');
    echo '<div class="card"><h1>労働基準監督署への結果の報告</h1>' . kt_msgs($msg, '') . '<p class="mut">定期の特殊健康診断をしたら、遅滞なく結果を報告します（日数の決まりはありません）。報告の方法と様式の名前は業務ごとに違います。下の表は報告した日が入っていない定期健診を、業務と月でまとめたものです。報告したら日付を入れてください。</p>';
    if ($jr) {
        echo '<h2>じん肺に関する健康管理の実施状況（' . $jr['year'] . '年12月31日現在）</h2><p>' . h(kt_g('jinpai')['report']) . '</p><p>期限：<b>' . h($jr['due']) . '</b>（' . h(kt_wareki($jr['due'])) . '）' . ($jr['done'] !== '' ? '　<span class="lv ok">報告した日 ' . h($jr['done']) . '</span>' : '') . '</p>'
           . '<form class="bar noprint" method="post">' . kt_csrf() . '<input type="hidden" name="jinpai_year" value="' . $jr['year'] . '"><input type="text" name="reported_on" placeholder="報告した日（2027-02-10）" style="max-width:220px"><button class="btn gray sm">報告した日を入れる</button></form>';
    }
    echo '<h2 style="margin-top:14px">定期の特殊健康診断（報告がまだのもの）</h2>';
    if (!$rp) echo '<p class="mut">ありません。</p>';
    foreach ($rp as $r) {
        $g = kt_g((string)$r['gyomu']);
        echo '<details class="box" open><summary><b>' . h($g['name']) . '</b>　' . h($r['month']) . '（' . count($r['ids']) . '人・' . h($r['first'] === $r['last'] ? $r['first'] : $r['first'] . '〜' . $r['last']) . '）</summary><p class="mut" style="margin-top:6px">' . h($g['report']) . '</p>'
           . '<form class="bar noprint" method="post">' . kt_csrf() . '<input type="hidden" name="ids" value="' . h(implode(',', $r['ids'])) . '"><input type="text" name="reported_on" placeholder="報告した日（2026-12-10）" style="max-width:220px"><button class="btn gray sm">報告した日を入れる</button></form></details>';
    }
    echo '<p class="mut" style="margin-top:12px">報告書そのものの作成と電子申請は、この台帳ではしません。報告書に書く人数・所見のあった人数は、健診の記録の CSV から数えられます。</p></div>';
    kt_foot();
}

/* ----- 物質（化学物質管理台帳の CSV） ----- */
function kt_page_substances(): void
{
    $msg = ''; $err = '';
    if (kt_post()) {
        if (!kt_csrf_ok()) $err = '画面を開き直してから、もう一度やってください。';
        elseif (!empty($_POST['delete'])) { kt_exec('DELETE FROM substances WHERE id = ?', array((int)$_POST['delete'])); $msg = '消しました。'; }
        elseif (trim((string)($_POST['name'] ?? '')) !== '') { kt_exec("INSERT OR IGNORE INTO substances (name, cas, source, created_at) VALUES (?, ?, '手で入れた', ?)", array(mb_substr(trim((string)$_POST['name']), 0, 200), mb_substr(trim((string)($_POST['cas'] ?? '')), 0, 30), kt_now())); $msg = '足しました。'; }
        else {
            $text = (string)($_POST['csv_text'] ?? ''); $f = $_FILES['csv'] ?? null;
            if ($f && $f['error'] === UPLOAD_ERR_OK) $text = (string)file_get_contents($f['tmp_name']);
            [$n, $notes] = kt_import_substances($text);
            if ($n < 0) $err = implode(' ', $notes); else $msg = '物質を ' . $n . ' 件取り込みました（同じ名前は上書き）。';
        }
    }
    $ss = kt_all('SELECT * FROM substances ORDER BY name');
    kt_head('物質｜' . KT_NAME); kt_top('substances');
    echo '<div class="card"><h1>物質</h1>' . kt_msgs($msg, $err) . '<p class="mut">ここに入れた物質の名前は、業務・作業場所・測定・個人ばく露測定の「物質」の欄で候補に出ます（任意）。<b>Kurage 化学物質管理台帳</b>（kkagaku）の「製品と成分」の CSV をそのまま取り込めます（成分・CAS・製品名・使用部署・照合の結果の列を読みます）。「物質名」「CAS」の見出しだけの CSV も読めます。</p>'
       . '<form method="post" enctype="multipart/form-data">' . kt_csrf() . '<div class="grid2"><div><label class="f">CSV ファイル</label><input type="file" name="csv" accept=".csv,text/csv"></div><div><label class="f">または貼る</label><textarea name="csv_text" placeholder="物質名,CAS"></textarea></div></div><p style="margin-top:8px"><button class="btn">取り込む</button></p></form>'
       . '<form class="bar" method="post" style="margin-top:10px">' . kt_csrf() . '<input type="text" name="name" placeholder="物質名を1つ足す" style="max-width:260px"><input type="text" name="cas" placeholder="CAS（任意）" style="max-width:160px"><button class="btn gray sm">足す</button></form></div>';
    echo '<div class="card"><h2>入っている物質（' . count($ss) . '）</h2>';
    if ($ss) { echo '<div class="scroll-x"><table><tr><th>物質名</th><th>CAS</th><th>製品</th><th>使用部署</th><th>照合の結果（化学物質管理台帳）</th><th>出どころ</th><th></th></tr>'; foreach ($ss as $s) echo '<tr><td><b>' . h($s['name']) . '</b></td><td class="d">' . h($s['cas']) . '</td><td>' . h($s['products']) . '</td><td>' . h($s['dept']) . '</td><td class="mut">' . h(mb_strimwidth((string)$s['listed'], 0, 80, '…')) . '</td><td>' . h($s['source']) . '</td><td><form method="post" onsubmit="return confirm(\'消しますか？\')">' . kt_csrf() . '<button class="btn gray sm" name="delete" value="' . (int)$s['id'] . '">消す</button></form></td></tr>'; echo '</table></div>'; }
    else echo '<p class="mut">まだありません。</p>';
    echo '</div>';
    kt_foot();
}
/** CSV の行（引用符の中の改行も1つの欄として読む）。Shift_JIS も読む。 */
function kt_csv_rows(string $text): array
{
    if (!mb_check_encoding($text, 'UTF-8')) $text = mb_convert_encoding($text, 'UTF-8', 'SJIS-win');
    $text = (string)preg_replace('/^\xEF\xBB\xBF/', '', $text);
    $f = fopen('php://memory', 'r+'); fwrite($f, $text); rewind($f); $rows = array();
    while (($r = fgetcsv($f, null, ',', '"', '\\')) !== false) { if ($r === array(null) || implode('', array_map('trim', array_map('strval', $r))) === '') continue; $rows[] = array_map(fn($x) => trim((string)$x), $r); }
    fclose($f); return $rows;
}
/** 化学物質管理台帳（kkagaku）の「製品と成分」の CSV、または「物質名」の CSV から物質を取り込む。戻り値は [件数（-1 は失敗）, 注意]。 */
function kt_import_substances(string $text): array
{
    $rows = kt_csv_rows($text); if (!$rows) return array(-1, array('CSV に行がありません。'));
    $head = array_shift($rows); $ix = array_flip($head);
    $nc = $ix['成分'] ?? $ix['物質名'] ?? $ix['物質'] ?? null;
    if ($nc === null) return array(-1, array('1行目に「成分」か「物質名」の見出しがありません。'));
    $acc = array();
    foreach ($rows as $r) {
        $name = trim((string)($r[$nc] ?? '')); if ($name === '') continue;
        $x = $acc[$name] ?? array('cas' => '', 'products' => array(), 'dept' => array(), 'listed' => '');
        if (isset($ix['CAS']) && ($r[$ix['CAS']] ?? '') !== '') $x['cas'] = (string)$r[$ix['CAS']];
        if (isset($ix['製品名']) && ($r[$ix['製品名']] ?? '') !== '') $x['products'][$r[$ix['製品名']]] = 1;
        if (isset($ix['使用部署']) && ($r[$ix['使用部署']] ?? '') !== '') $x['dept'][$r[$ix['使用部署']]] = 1;
        if (isset($ix['照合の結果']) && ($r[$ix['照合の結果']] ?? '') !== '') $x['listed'] = (string)$r[$ix['照合の結果']];
        $acc[$name] = $x;
    }
    $src = isset($ix['成分']) ? '化学物質管理台帳の CSV' : 'CSV';
    $db = kt_db(); $db->beginTransaction();
    foreach ($acc as $name => $x) kt_exec('INSERT INTO substances (name, cas, products, dept, listed, source, created_at) VALUES (?,?,?,?,?,?,?) ON CONFLICT(name) DO UPDATE SET cas = excluded.cas, products = excluded.products, dept = excluded.dept, listed = excluded.listed, source = excluded.source',
        array(mb_substr($name, 0, 200), mb_substr($x['cas'], 0, 30), mb_substr(implode('、', array_keys($x['products'])), 0, 500), mb_substr(implode('、', array_keys($x['dept'])), 0, 200), mb_substr($x['listed'], 0, 500), $src, kt_now()));
    $db->commit();
    return array(count($acc), array());
}

/* ----- CSV ----- */
function kt_worker_csv_cols(): array { return array('社員番号' => 'emp_no', '氏名' => 'name', 'フリガナ' => 'kana', '性別' => 'sex', '生年月日' => 'birth', '所属' => 'dept', '雇入年月日' => 'hired_on', '退職した日' => 'left_on', 'メモ' => 'note'); }
function kt_csv_out(string $name)
{
    header('Content-Type: text/csv; charset=utf-8'); header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($name . '_' . date('Ymd') . '.csv'));
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); return $o;
}
function kt_put($o, array $row): void { fputcsv($o, $row, ',', '"', '\\'); }
function kt_page_csv(): void
{
    $t = (string)($_GET['t'] ?? '');
    $map = array('workers' => '作業員', 'exams' => '健診の記録', 'meas' => '作業環境測定の記録', 'exposures' => '個人ばく露測定', 'due' => '期限の一覧', 'due_exam' => '健診の期限', 'due_opinion' => '医師の意見聴取', 'due_meas' => '作業環境測定の期限', 'due_k3' => '第3管理区分の措置');
    if (!isset($map[$t])) { kt_404(); return; }
    $o = kt_csv_out($map[$t]);
    if ($t === 'workers') {
        $cols = kt_worker_csv_cols(); kt_put($o, array_merge(array_keys($cols), array('従事している業務')));
        foreach (kt_all('SELECT * FROM workers ORDER BY dept, kana, name') as $w) kt_put($o, array_merge(array_map(fn($k) => (string)$w[$k], $cols), array(implode('・', array_map(fn($a) => kt_g((string)$a['gyomu'])['name'] . ($a['substance'] ? '（' . $a['substance'] . '）' : ''), array_filter(kt_assigns((int)$w['id']), 'kt_assign_active'))))));
    } elseif ($t === 'exams') {
        kt_put($o, array('社員番号', '氏名', '所属', '業務', '物質', '健診の種類', '実施日', '医療機関', '医師', '検査の項目', '結果', '所見の内容', 'じん肺管理区分', '医師の意見', '意見の内容', '意見を聴いた日', '意見を述べた医師', '事後措置', '本人に知らせた日', '報告した日', '保存の期限の目安'));
        foreach (kt_all('SELECT e.*, a.gyomu, a.substance, a.special, a.keep5, a.end_on, w.name wname, w.emp_no, w.dept FROM exams e JOIN assigns a ON a.id = e.assign_id JOIN workers w ON w.id = e.worker_id ORDER BY e.done_on DESC') as $e) {
            $kp = kt_exam_keep($e, $e);
            kt_put($o, array($e['emp_no'], $e['wname'], $e['dept'], kt_g((string)$e['gyomu'])['name'], $e['substance'], kt_exam_kinds()[$e['kind']] ?? $e['kind'], $e['done_on'], $e['clinic'], $e['doctor'], $e['items'], kt_findings()[$e['finding']] ?? '', $e['finding_detail'], kt_jinpai_kanri()[$e['jinpai_kanri']] ?? '', $e['opinion'], $e['opinion_detail'], $e['opinion_on'], $e['opinion_doctor'], $e['measures'], $e['notified_on'], $e['reported_on'], $kp['until'] ?: $kp['label']));
        }
    } elseif ($t === 'meas') {
        kt_put($o, array('作業場所', '種類', '測定日', '時刻', '物質', '測定した機関', '測定を実施した者', '方法', '測定箇所', '測定条件', 'A測定（C測定）', 'B測定（D測定）', '管理区分', '評価した日', '評価を実施した者', '措置の概要', '保存の期限の目安'));
        foreach (kt_all('SELECT m.*, p.name pname, p.kind, p.special FROM meas m JOIN places p ON p.id = m.place_id ORDER BY p.name, m.measured_on DESC') as $m)
            kt_put($o, array($m['pname'], kt_mk((string)$m['kind'])['name'], $m['measured_on'], $m['measured_time'], $m['substance'], $m['org'], $m['measurer'], kt_methods()[$m['method']] ?? '', $m['point'], $m['conditions'], $m['result_1'], $m['result_2'], kt_kanri()[$m['kanri']] ?? '', $m['evaluated_on'], $m['evaluator'], $m['measures'], kt_meas_keep($m, $m)['until']));
    } elseif ($t === 'exposures') {
        kt_put($o, array('測定日', '社員番号', '氏名', '作業場所', '物質', '時間の区分', '結果', '濃度基準値（記録）', '測定した機関・実施者', '作業の内容', '措置'));
        foreach (kt_all('SELECT x.*, w.name wname, w.emp_no, p.name pname FROM exposures x JOIN workers w ON w.id = x.worker_id LEFT JOIN places p ON p.id = x.place_id ORDER BY x.measured_on DESC') as $x)
            kt_put($o, array($x['measured_on'], $x['emp_no'], $x['wname'], $x['pname'], $x['substance'], kt_sampling()[$x['sampling']] ?? '', $x['value'], $x['standard'], $x['org'], $x['work'], $x['measures']));
    } else {
        kt_put($o, array('区分', '期限の目安', '残りの日数', '氏名・作業場所', '業務・種類', '中身'));
        $all = $t === 'due'; $dl = fn(string $d) => $d !== '' ? (string)kt_days(kt_today(), $d) : '';
        if ($all || $t === 'due_exam') foreach (kt_due_exams() as $x) kt_put($o, array('健診', $x['n']['lv'] === 'none' ? '記録が無い' : $x['n']['next'], $x['n']['lv'] === 'none' ? '' : $dl((string)$x['n']['next']), $x['a']['wname'], kt_g((string)$x['a']['gyomu'])['name'], '前回 ' . ($x['n']['base']['done_on'] ?? 'なし') . '・' . $x['n']['note']));
        if ($all || $t === 'due_opinion') foreach (kt_due_opinions() as $x) kt_put($o, array('医師の意見聴取', $x['due'], $dl($x['due']), $x['e']['wname'], kt_g((string)$x['e']['gyomu'])['name'], '健診の日 ' . $x['e']['done_on']));
        if ($all) { foreach (kt_due_reports() as $r) kt_put($o, array('結果の報告', '遅滞なく', '', count($r['ids']) . '人', kt_g((string)$r['gyomu'])['name'], '健診の日 ' . $r['first'] . '〜' . $r['last'])); $jr = kt_jinpai_report(); if ($jr && $jr['done'] === '') kt_put($o, array('結果の報告', $jr['due'], $dl($jr['due']), $jr['people'] . '人', 'じん肺', $jr['year'] . '年12月31日現在の実施状況')); }
        if ($all || $t === 'due_meas') foreach (kt_due_meas() as $x) kt_put($o, array('作業環境測定', $x['n']['lv'] === 'none' ? '記録が無い' : $x['n']['next'], $x['n']['lv'] === 'none' ? '' : $dl((string)$x['n']['next']), $x['p']['name'], kt_mk((string)$x['p']['kind'])['name'], '前回 ' . ($x['n']['last']['measured_on'] ?? 'なし') . '・評価 ' . (kt_kanri()[$x['n']['kanri']] ?? '')));
        if ($all || $t === 'due_k3') foreach (kt_k3_places() as $x) kt_put($o, array('第3管理区分', $x['sampling_next'], $dl($x['sampling_next']), $x['p']['name'], kt_mk((string)$x['p']['kind'])['name'], ($x['todo'] ? 'まだ：' . implode('・', $x['todo']) : '記録はそろっている') . ($x['fit_next'] ? '・装着の確認の目安 ' . $x['fit_next'] : '')));
    }
    fclose($o);
}
/** 作業員の CSV を読む（1行目は見出し）。戻り値は [作業員の配列, 注意]。 */
function kt_parse_worker_csv(string $text): array
{
    $rows = kt_csv_rows($text); if (!$rows) return array(array(), array('CSV に行がありません。'));
    $cols = kt_worker_csv_cols(); $head = array_shift($rows); $idx = array();
    foreach ($head as $i => $hn) if (isset($cols[$hn])) $idx[$i] = $cols[$hn];
    if (!in_array('name', $idx, true)) return array(array(), array('1行目に「氏名」の見出しがありません。'));
    $out = array(); $notes = array();
    foreach ($rows as $n => $r) {
        $w = array();
        foreach ($idx as $i => $k) {
            $val = (string)($r[$i] ?? '');
            if (in_array($k, array('birth', 'hired_on', 'left_on'), true)) { $d = kt_date($val); if ($val !== '' && $d === '') $notes[] = ($n + 2) . '行目：「' . $val . '」を日付として読めませんでした（空にしました）'; $val = $d; }
            if ($k === 'sex' && !isset(kt_sexes()[$val])) $val = '';
            $w[$k] = mb_substr($val, 0, 300);
        }
        if (($w['name'] ?? '') === '') { $notes[] = ($n + 2) . '行目：氏名が無いので飛ばしました'; continue; }
        $out[] = $w;
    }
    return array($out, $notes);
}
/** 作業員を取り込む（社員番号が同じ人、社員番号が無ければ氏名と生年月日が同じ人は上書き）。戻り値は [足した, 直した]。 */
function kt_import_workers(array $ws): array
{
    $a = 0; $u = 0; $db = kt_db(); $db->beginTransaction();
    foreach ($ws as $w) {
        $old = ($w['emp_no'] ?? '') !== '' ? kt_one('SELECT id FROM workers WHERE emp_no = ?', array($w['emp_no'])) : kt_one('SELECT id FROM workers WHERE name = ? AND birth = ?', array($w['name'], $w['birth'] ?? ''));
        if ($old) { kt_update('workers', (int)$old['id'], $w); $u++; } else { kt_insert('workers', $w + array_fill_keys(array_values(kt_worker_csv_cols()), '')); $a++; }
    }
    $db->commit();
    return array($a, $u);
}
function kt_page_import(): void
{
    $msg = ''; $err = ''; $notes = array();
    if (kt_post()) {
        $text = (string)($_POST['csv_text'] ?? ''); $f = $_FILES['csv'] ?? null;
        if ($f && $f['error'] === UPLOAD_ERR_OK) $text = (string)file_get_contents($f['tmp_name']);
        if (!kt_csrf_ok()) $err = '画面を開き直してから、もう一度やってください。';
        else { [$ws, $notes] = kt_parse_worker_csv($text); if (!$ws) $err = $notes ? implode(' ', $notes) : '取り込める行がありませんでした。'; else { [$a, $u] = kt_import_workers($ws); $msg = '作業員を ' . $a . ' 人足し、' . $u . ' 人を直しました。'; } }
    }
    kt_head('作業員の CSV を取り込む｜' . KT_NAME); kt_top('workers');
    echo '<div class="card"><h1>作業員の CSV を取り込む</h1>' . kt_msgs($msg, $err);
    if ($notes && $msg) echo '<div class="note">' . implode('<br>', array_map('h', $notes)) . '</div>';
    echo '<p>1行目は見出しです。使える見出し：' . h(implode('・', array_keys(kt_worker_csv_cols()))) . '。氏名だけあれば取り込めます。社員番号が同じ人（社員番号が無ければ氏名と生年月日が同じ人）は上書きします。日付は 2026-04-01・2026/4/1・昭和60年4月1日 などで読めます。Excel で保存した Shift_JIS の CSV も読めます。従事する業務と健診の結果は、取り込んだあと作業員の画面で入れます。</p>'
       . '<form method="post" enctype="multipart/form-data">' . kt_csrf() . '<label class="f">CSV ファイル</label><input type="file" name="csv" accept=".csv,text/csv"><label class="f">または貼る</label><textarea name="csv_text" placeholder="社員番号,氏名,フリガナ,性別,生年月日,所属,雇入年月日"></textarea>'
       . '<p style="margin-top:10px;display:flex;gap:8px"><button class="btn">取り込む</button><a class="btn gray" href="' . h(kt_u('workers')) . '">戻る</a></p></form></div>';
    kt_foot();
}

/* ================= AI（MCP）の窓口：読むだけ ================= */
function kt_api_mcp(): void
{
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    $out = function (int $c, array $a): void { http_response_code($c); echo json_encode($a, JSON_UNESCAPED_UNICODE); };
    $tok = (string)KT_API_TOKEN;
    if ($tok === '' || KT_DEMO) { $out(404, array('ok' => false, 'error' => 'AI の窓口は閉じています（KT_API_TOKEN が空）')); return; }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { $out(405, array('ok' => false, 'error' => 'POST で呼んでください')); return; }
    $ff = kt_dir() . '/mcp_fail.json'; $now = time(); $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $fails = is_file($ff) ? (json_decode((string)file_get_contents($ff), true) ?: array()) : array();
    $mine = array_values(array_filter($fails[$ip] ?? array(), fn($t) => $t > $now - 600));
    if (count($mine) >= 10) { $out(429, array('ok' => false, 'error' => '合言葉の間違いが続いたため、しばらく止めています')); return; }
    $sent = (string)($_SERVER['HTTP_X_KTOKKEN_TOKEN'] ?? '');
    if ($sent === '' || !hash_equals($tok, $sent)) { $mine[] = $now; $fails[$ip] = $mine; @file_put_contents($ff, json_encode($fails), LOCK_EX); usleep(300000); $out(401, array('ok' => false, 'error' => '合言葉（トークン）が違います')); return; }
    $in = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($in)) { $out(400, array('ok' => false, 'error' => '本文は JSON で送ってください')); return; }
    $res = kt_mcp_cmd((string)($in['cmd'] ?? ''), is_array($in['args'] ?? null) ? $in['args'] : array());
    if (isset($res['_error'])) { $out($res['_code'], array('ok' => false, 'error' => $res['_error'])); return; }
    $out(200, array('ok' => true, 'result' => $res));
}
/** 作業員を AI に見せるときの呼び方。既定は「作業員ID・所属」だけ（氏名・社員番号は KT_MCP_NAMES が true のときだけ）。 */
function kt_mcp_person(array $w): array
{
    $p = array('worker_id' => (int)($w['worker_id'] ?? $w['id']), 'dept' => ($w['dept'] ?? '') ?: null);
    if (KT_MCP_NAMES) { $p['name'] = $w['wname'] ?? $w['name'] ?? null; $p['emp_no'] = ($w['emp_no'] ?? '') ?: null; }
    return $p;
}
/** MCP の命令（試験から直接呼べるように分けてある）。読むだけ。 */
function kt_mcp_cmd(string $cmd, array $a): array
{
    $note = '期限・条件・保存期間は、入れた日付と条文で確かめた間隔から出した目安。最終判断は産業医・衛生管理者。' . (KT_MCP_NAMES ? '' : '氏名・社員番号は返さない設定（作業員ID と所属だけ）。') . (KT_MCP_FINDINGS ? '' : '一人ひとりの所見・医師の意見は返さない設定（件数だけ）。');
    if ($cmd === 'summary') {
        $ex = kt_due_exams(); $byg = array();
        foreach (kt_all("SELECT a.gyomu, COUNT(DISTINCT a.worker_id) n FROM assigns a JOIN workers w ON w.id = a.worker_id WHERE (a.end_on = '' OR a.end_on > ?) AND (w.left_on = '' OR w.left_on > ?) GROUP BY a.gyomu", array(kt_today(), kt_today())) as $r) $byg[] = array('gyomu' => kt_g((string)$r['gyomu'])['name'], 'workers' => (int)$r['n']);
        $fd = array(); foreach (kt_all("SELECT a.gyomu, e.finding, COUNT(*) n FROM exams e JOIN assigns a ON a.id = e.assign_id WHERE e.done_on >= ? GROUP BY a.gyomu, e.finding", array(date('Y-m-d', strtotime('-1 year')))) as $r) $fd[kt_g((string)$r['gyomu'])['name']][kt_findings()[$r['finding']] ?? $r['finding']] = (int)$r['n'];
        return array('today' => kt_today(), 'org' => KT_ORG_NAME, 'workers_by_gyomu' => $byg, 'exam_overdue_or_missing' => count(array_filter($ex, fn($x) => in_array($x['n']['lv'], array('over', 'none'), true))), 'exam_soon' => count(array_filter($ex, fn($x) => $x['n']['lv'] === 'near')),
            'opinion_pending' => count(kt_due_opinions()), 'reports_pending_groups' => count(kt_due_reports()), 'findings_last_year_by_gyomu' => $fd,
            'places' => count(kt_all('SELECT id FROM places')), 'kanri3_places' => array_map(fn($x) => $x['p']['name'], kt_k3_places()), 'note' => $note);
    }
    if ($cmd === 'due') {
        return array('today' => kt_today(), 'soon_days' => kt_soon_days(),
            'exams' => array_map(fn($x) => kt_mcp_person($x['a']) + array('gyomu' => kt_g((string)$x['a']['gyomu'])['name'], 'last' => $x['n']['base']['done_on'] ?? null, 'next_guide' => $x['n']['next'] ?: null, 'state' => array('over' => '過ぎた', 'near' => '近い', 'none' => '記録が無い')[$x['n']['lv']] ?? '', 'how' => $x['n']['note']), kt_due_exams()),
            'opinions' => array_map(fn($x) => kt_mcp_person($x['e']) + array('gyomu' => kt_g((string)$x['e']['gyomu'])['name'], 'exam_on' => $x['e']['done_on'], 'opinion_due_guide' => $x['due']), kt_due_opinions()),
            'reports' => array_map(fn($r) => array('gyomu' => kt_g((string)$r['gyomu'])['name'], 'exams' => count($r['ids']), 'from' => $r['first'], 'to' => $r['last'], 'how' => kt_g((string)$r['gyomu'])['report']), kt_due_reports()),
            'measurements' => array_map(fn($x) => array('place_id' => (int)$x['p']['id'], 'place' => $x['p']['name'], 'kind' => kt_mk((string)$x['p']['kind'])['name'], 'last' => $x['n']['last']['measured_on'] ?? null, 'next_guide' => $x['n']['next'] ?: null, 'kanri' => kt_kanri()[$x['n']['kanri']] ?? null), kt_due_meas()),
            'kanri3' => array_map(fn($x) => array('place' => $x['p']['name'], 'evaluated_measurement' => $x['m']['measured_on'], 'not_recorded_yet' => $x['todo'], 'sampling_next_guide' => $x['sampling_next'] ?: null, 'fit_test_next_guide' => $x['fit_next'] ?: null), kt_k3_places()), 'note' => $note);
    }
    if ($cmd === 'places') return array('places' => array_map(function ($p) { $n = kt_meas_next($p); return array('id' => (int)$p['id'], 'name' => $p['name'], 'kind' => kt_mk((string)$p['kind'])['name'], 'substances' => $p['substances'], 'latest_kanri' => kt_kanri()[$n['kanri']] ?? null, 'last_measured' => $n['last']['measured_on'] ?? null, 'next_guide' => $n['next'] ?: null,
        'history' => array_map(fn($m) => array('measured_on' => $m['measured_on'], 'substance' => $m['substance'], 'method' => kt_methods()[$m['method']] ?? '', 'result_1' => $m['result_1'], 'result_2' => $m['result_2'], 'kanri' => kt_kanri()[$m['kanri']] ?? '', 'org' => $m['org'], 'measures' => $m['measures']), array_slice(kt_meas_of((int)$p['id']), 0, 6))); }, kt_all('SELECT * FROM places ORDER BY name')));
    if ($cmd === 'workers') {
        $sql = "SELECT * FROM workers WHERE (left_on = '' OR left_on > ?)"; $p = array(kt_today());
        if (trim((string)($a['dept'] ?? '')) !== '') { $sql .= ' AND dept LIKE ?'; $p[] = '%' . trim((string)$a['dept']) . '%'; }
        return array('workers' => array_map(function ($w) { return kt_mcp_person($w) + array('assignments' => array_values(array_map(function ($x) { $n = kt_exam_next($x); $last = $n['base'];
            $r = array('gyomu' => kt_g((string)$x['gyomu'])['name'], 'substance' => $x['substance'] ?: null, 'place' => $x['pname'] ?: null, 'start_on' => $x['start_on'], 'end_on' => $x['end_on'] ?: null, 'last_exam' => $last['done_on'] ?? null, 'next_guide' => $n['next'] ?: null, 'how' => $n['note'], 'relax_guide' => array('na' => '対象外', 'ok' => '条件を満たす目安', 'ng' => '条件を満たす目安は出ていない')[$n['relax']['state']]);
            if (KT_MCP_FINDINGS && $last) $r['last_finding'] = array('finding' => kt_findings()[$last['finding']] ?? '', 'detail' => $last['finding_detail'], 'opinion' => $last['opinion'], 'measures' => $last['measures']);
            return $r; }, kt_assigns((int)$w['id'])))); }, kt_all($sql . ' ORDER BY dept, id LIMIT 500', $p)), 'note' => $note);
    }
    if ($cmd === 'exposures') return array('exposures' => array_map(fn($x) => kt_mcp_person($x) + array('measured_on' => $x['measured_on'], 'place' => $x['pname'], 'substance' => $x['substance'], 'sampling' => kt_sampling()[$x['sampling']] ?? '', 'value_as_written' => $x['value'], 'standard_as_written' => $x['standard'], 'measures' => $x['measures']),
        kt_all('SELECT x.*, x.worker_id, w.name wname, w.emp_no, w.dept, p.name pname FROM exposures x JOIN workers w ON w.id = x.worker_id LEFT JOIN places p ON p.id = x.place_id ORDER BY x.measured_on DESC LIMIT 300')), 'note' => '値の判定はしていない（書いてあるとおり）。' . $note);
    if ($cmd === 'rules') return array('gyomu' => array_values(array_map(fn($g) => array('name' => $g['name'], 'basis' => $g['basis'], 'interval_months' => $g['months'] ?: null, 'interval_note' => $g['months_note'] ?? null, 'relax_basis' => $g['relax_basis'] ?? null, 'record' => $g['form'], 'keep' => $g['keep_basis'], 'report' => $g['report'] ?: null), kt_gyomu())),
        'measurements' => array_values(array_map(fn($k) => array('name' => $k['name'], 'interval_months' => $k['months'], 'keep_years' => $k['keep'], 'basis' => $k['basis']), kt_measure_kinds())), 'laws' => array_values(array_map(fn($l) => $l['name'] . '（' . $l['ver'] . '）', kt_laws())));
    return array('_error' => '知らない cmd です: ' . $cmd, '_code' => 400);
}

/* ================= デモの見本 ================= */
function kt_demo_seed(PDO $db): void
{
    $f = KT_HOME . '/demo_seed/seed.php';
    if (is_file($f)) { require $f; kt_demo_seed_run($db); }
}
