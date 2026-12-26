<?php
/**
 * デモの見本（訪問者ごとの置き場を作るときに1回だけ入れる）。
 * 会社・作業員・医療機関・測定機関の名前はすべて架空。結果の値も見本で、実在の測定ではない。
 * 日付は見本を開いた日から数える（期限が近い・過ぎたものが、いつ開いても出るように）。
 */
function kt_demo_seed_run(PDO $db): void
{
    $M = fn(int $months, int $days = 0) => date('Y-m-d', strtotime(kt_add_months(kt_today(), $months) . ' ' . ($days >= 0 ? '+' : '') . $days . ' days'));
    $org = '見本測定センター（架空）'; $clinic = 'くらげ健診クリニック（架空）';
    $place = fn(array $v) => kt_insert('places', $v + array('building' => '本社工場（見本）', 'dept' => '', 'special' => 0, 'note' => '見本の作業場所'));
    $p1 = $place(array('name' => '第1塗装ブース', 'kind' => 'yuki', 'substances' => 'トルエン、キシレン', 'dept' => '塗装課'));
    $p2 = $place(array('name' => '第2塗装ブース', 'kind' => 'tokka', 'substances' => 'エチルベンゼン', 'dept' => '塗装課'));
    $p3 = $place(array('name' => 'クロムめっき槽', 'kind' => 'tokka', 'substances' => 'クロム酸', 'dept' => 'めっき課'));
    $p4 = $place(array('name' => '前処理（酸洗い）室', 'kind' => 'tokka', 'substances' => '弗化水素', 'dept' => 'めっき課'));
    $p5 = $place(array('name' => 'バフ研磨室', 'kind' => 'funjin', 'substances' => '金属の粉じん', 'dept' => '研磨課'));

    $meas = function (int $pid, string $on, string $sub, string $kanri, string $r1, string $r2, string $measures = '') use ($org): int {
        return kt_insert('meas', array('place_id' => $pid, 'measured_on' => $on, 'measured_time' => '10:00〜14:30', 'substance' => $sub, 'org' => $org, 'measurer' => '見本 測定士（第一種作業環境測定士・架空）', 'method' => 'AB', 'point' => 'A測定5点・B測定1点（見本）', 'conditions' => '通常の作業中（見本）',
            'result_1' => $r1, 'result_2' => $r2, 'kanri' => $kanri, 'evaluated_on' => date('Y-m-d', strtotime($on . ' +14 days')), 'evaluator' => '見本 測定士（架空）', 'measures' => $measures, 'next_on' => '', 'note' => '見本の値'));
    };
    $meas($p1, $M(-16), 'トルエン', '1', '第1評価値 8 ppm・第2評価値 5 ppm（見本）', '9 ppm（見本）');
    $meas($p1, $M(-10), 'トルエン', '1', '第1評価値 7 ppm・第2評価値 4 ppm（見本）', '8 ppm（見本）');
    $meas($p1, $M(-4), 'トルエン', '1', '第1評価値 6 ppm・第2評価値 4 ppm（見本）', '7 ppm（見本）');
    $meas($p2, $M(-8), 'エチルベンゼン', '2', '第1評価値 27 ppm・第2評価値 15 ppm（見本）', '24 ppm（見本）', '局所排気装置のフードの位置を直した（見本）');
    $k3m = $meas($p2, $M(-2), 'エチルベンゼン', '3', '第1評価値 40 ppm・第2評価値 22 ppm（見本）', '45 ppm（見本）', '有効な呼吸用保護具を使わせ、局所排気装置を点検した（見本）');
    kt_insert('k3', array('meas_id' => $k3m, 'kaizen_on' => $M(-2, 12), 'kaizen' => '局所排気装置の制御風速を点検。ダクトの詰まりを清掃し、ブースの扉の開け方を決めた（見本）', 'shuchi_on' => $M(-2, 15), 'expert_on' => '', 'expert_name' => '', 'expert_view' => '', 'expert_summary' => '',
        'remeasure_on' => '', 'remeasure_kanri' => '', 'manager' => '', 'sampling_on' => '', 'ppe' => '防毒マスク（有機ガス用・見本）', 'fit_on' => '', 'shuchi2_on' => '', 'closed_on' => '', 'note' => '作業環境管理専門家への依頼は調整中（見本）'));
    $meas($p3, $M(-13), 'クロム酸', '1', '第1評価値 0.01 mg/m3 未満（見本）', '0.01 mg/m3 未満（見本）');
    $meas($p3, $M(-7), 'クロム酸', '2', '第1評価値 0.03 mg/m3・第2評価値 0.02 mg/m3（見本）', '0.04 mg/m3（見本）', 'めっき槽の抑制剤の補充を手順にした（見本）');
    $meas($p4, $M(-3), '弗化水素', '1', '第1評価値 0.2 ppm・第2評価値 0.1 ppm（見本）', '0.3 ppm（見本）');
    $meas($p5, $M(-5), '粉じん', '1', '第1評価値 0.8 mg/m3・第2評価値 0.5 mg/m3（見本）', '1.1 mg/m3（見本）');

    $wk = fn(array $v) => kt_insert('workers', $v + array('kana' => '', 'emp_no' => '', 'sex' => '', 'left_on' => '', 'note' => '見本の作業員'));
    $as = fn(int $w, array $v) => kt_insert('assigns', $v + array('worker_id' => $w, 'substance' => '', 'place_id' => null, 'end_on' => '', 'special' => 0, 'keep5' => 0, 'method_same' => 0, 'relax' => 0, 'note' => ''));
    $ex = function (int $w, int $a, string $on, string $finding = 'nashi', array $v = array()) use ($clinic): int {
        return kt_insert('exams', $v + array('worker_id' => $w, 'assign_id' => $a, 'kind' => 'teiki', 'done_on' => $on, 'clinic' => $clinic, 'doctor' => '見本 医師（架空）', 'items' => '', 'finding' => $finding, 'finding_detail' => '', 'jinpai_kanri' => '', 'next_on' => '',
            'opinion' => $finding === 'nashi' ? '通常勤務' : '', 'opinion_detail' => '', 'opinion_on' => $finding === 'nashi' ? date('Y-m-d', strtotime($on . ' +20 days')) : '', 'opinion_doctor' => $finding === 'nashi' ? '見本 産業医（架空）' : '', 'measures' => '',
            'notified_on' => date('Y-m-d', strtotime($on . ' +14 days')), 'reported_on' => date('Y-m-d', strtotime($on . ' +25 days')), 'note' => ''));
    };
    $notrep = array('reported_on' => '');
    $yuki = '尿中代謝物（馬尿酸・メチル馬尿酸）・自他覚症状（見本）';

    $w = $wk(array('name' => '海野 一郎', 'kana' => 'ウミノ イチロウ', 'emp_no' => 'D001', 'sex' => '男', 'birth' => '1978-05-12', 'dept' => '塗装課', 'hired_on' => '2004-04-01'));
    $a = $as($w, array('gyomu' => 'yuki', 'substance' => 'トルエン、キシレン', 'place_id' => $p1, 'start_on' => '2004-04-01', 'method_same' => 1, 'relax' => 1, 'note' => '3回続けて第1管理区分・所見なし（見本）'));
    foreach (array(-16, -10, -4) as $m) $ex($w, $a, $M($m), 'nashi', array('items' => $yuki));
    kt_insert('exposures', array('worker_id' => $w, 'place_id' => $p1, 'measured_on' => $M(-4, 3), 'substance' => 'トルエン', 'sampling' => '8h', 'org' => $org, 'value' => '8時間TWA 6.2 ppm（見本）', 'standard' => '20 ppm（8時間・告示の値を写す欄。見本）', 'work' => 'スプレー塗装（見本）', 'measures' => '', 'note' => '見本の値'));

    $w = $wk(array('name' => '岬 花子', 'kana' => 'ミサキ ハナコ', 'emp_no' => 'D002', 'sex' => '女', 'birth' => '1990-09-03', 'dept' => '塗装課', 'hired_on' => '2015-04-01'));
    $a = $as($w, array('gyomu' => 'yuki', 'substance' => 'トルエン、キシレン', 'place_id' => $p1, 'start_on' => '2015-04-01'));
    $ex($w, $a, $M(-13), 'nashi', array('items' => $yuki)); $ex($w, $a, $M(-7), 'nashi', array('items' => $yuki));

    $w = $wk(array('name' => '沖田 健', 'kana' => 'オキタ ケン', 'emp_no' => 'D003', 'sex' => '男', 'birth' => '1985-01-20', 'dept' => '塗装課', 'hired_on' => '2010-10-01'));
    $a = $as($w, array('gyomu' => 'yuki', 'substance' => 'キシレン', 'place_id' => $p1, 'start_on' => '2010-10-01', 'method_same' => 1));
    $ex($w, $a, $M(-11), 'nashi', array('items' => $yuki)); $ex($w, $a, $M(-5), 'nashi', array('items' => $yuki));
    $a = $as($w, array('gyomu' => 'tokka', 'substance' => 'エチルベンゼン', 'place_id' => $p2, 'start_on' => $M(-30)));
    $ex($w, $a, $M(-5), 'nashi');

    $w = $wk(array('name' => '磯部 誠', 'kana' => 'イソベ マコト', 'emp_no' => 'D004', 'sex' => '男', 'birth' => '1972-11-30', 'dept' => '塗装課', 'hired_on' => '1995-04-01'));
    $a = $as($w, array('gyomu' => 'tokka', 'substance' => 'エチルベンゼン', 'place_id' => $p2, 'start_on' => '2012-01-10'));
    $ex($w, $a, $M(-12, -10), 'nashi'); $ex($w, $a, $M(-6, 15), 'nashi');
    kt_insert('exposures', array('worker_id' => $w, 'place_id' => $p2, 'measured_on' => $M(-2, 5), 'substance' => 'エチルベンゼン', 'sampling' => '15m', 'org' => $org, 'value' => '15分間 32 ppm（見本）', 'standard' => '（短時間の基準値を写す欄・見本）', 'work' => '調色・缶の詰め替え（見本）', 'measures' => '詰め替えを局所排気装置の前で行う（見本）', 'note' => '見本の値'));

    $w = $wk(array('name' => '汐見 亮', 'kana' => 'シオミ リョウ', 'emp_no' => 'D005', 'sex' => '男', 'birth' => '1996-03-08', 'dept' => '塗装課', 'hired_on' => '2019-04-01'));
    $a = $as($w, array('gyomu' => 'tokka', 'substance' => 'エチルベンゼン', 'place_id' => $p2, 'start_on' => '2019-04-01'));
    $ex($w, $a, $M(-8), 'nashi'); $ex($w, $a, $M(-2), 'ari', $notrep + array('finding_detail' => '自覚症状（頭痛）の訴えあり（見本）', 'notified_on' => $M(-2, 10)));
    kt_insert('exposures', array('worker_id' => $w, 'place_id' => $p2, 'measured_on' => $M(-2, 5), 'substance' => 'エチルベンゼン', 'sampling' => '8h', 'org' => $org, 'value' => '8時間TWA 18 ppm（見本）', 'standard' => '20 ppm（8時間・告示の値を写す欄。見本）', 'work' => 'スプレー塗装（見本）', 'measures' => '呼吸用保護具の使い方を見直した（見本）', 'note' => '見本の値'));

    $w = $wk(array('name' => '浜口 茂', 'kana' => 'ハマグチ シゲル', 'emp_no' => 'M001', 'sex' => '男', 'birth' => '1969-07-14', 'dept' => 'めっき課', 'hired_on' => '1990-04-01'));
    $a = $as($w, array('gyomu' => 'tokka', 'substance' => 'クロム酸', 'place_id' => $p3, 'start_on' => '1990-04-01', 'special' => 1, 'keep5' => 1));
    $ex($w, $a, $M(-9), 'nashi'); $ex($w, $a, $M(-3), 'nashi');
    $a = $as($w, array('gyomu' => 'shika', 'substance' => '硫酸', 'place_id' => $p4, 'start_on' => '1990-04-01'));
    $ex($w, $a, $M(-3), 'nashi', array('clinic' => 'くらげ歯科（架空）', 'doctor' => '見本 歯科医師（架空）'));

    $w = $wk(array('name' => '湊 さくら', 'kana' => 'ミナト サクラ', 'emp_no' => 'M002', 'sex' => '女', 'birth' => '1988-04-25', 'dept' => 'めっき課', 'hired_on' => '2011-04-01'));
    $a = $as($w, array('gyomu' => 'tokka', 'substance' => 'クロム酸', 'place_id' => $p3, 'start_on' => '2011-04-01', 'special' => 1, 'keep5' => 1));
    $ex($w, $a, $M(-12, -10), 'nashi'); $ex($w, $a, $M(-6, -10), 'nashi');

    $w = $wk(array('name' => '浦川 大輔', 'kana' => 'ウラカワ ダイスケ', 'emp_no' => 'M003', 'sex' => '男', 'birth' => '1993-12-02', 'dept' => 'めっき課', 'hired_on' => '2016-04-01'));
    $a = $as($w, array('gyomu' => 'tokka', 'substance' => '弗化水素', 'place_id' => $p4, 'start_on' => '2016-04-01', 'method_same' => 1));
    $ex($w, $a, $M(-7), 'nashi'); $ex($w, $a, $M(-1), 'nashi', $notrep);

    $w = $wk(array('name' => '潮田 美咲', 'kana' => 'ウシオダ ミサキ', 'emp_no' => 'M004', 'sex' => '女', 'birth' => '1999-06-18', 'dept' => 'めっき課', 'hired_on' => '2021-04-01'));
    $a = $as($w, array('gyomu' => 'shika', 'substance' => '塩酸、硫酸', 'place_id' => $p4, 'start_on' => '2021-04-01'));
    $ex($w, $a, $M(-4), 'nashi', array('clinic' => 'くらげ歯科（架空）', 'doctor' => '見本 歯科医師（架空）'));
    $a = $as($w, array('gyomu' => 'tokka', 'substance' => '弗化水素', 'place_id' => $p4, 'start_on' => '2021-04-01'));
    $ex($w, $a, $M(-1), 'nashi', $notrep);

    $w = $wk(array('name' => '真砂 翔', 'kana' => 'マサゴ ショウ', 'emp_no' => 'M005', 'sex' => '男', 'birth' => '2004-02-11', 'dept' => 'めっき課', 'hired_on' => $M(0, -10), 'note' => '見本の作業員（雇入れの際の健診がまだ）'));
    $as($w, array('gyomu' => 'shika', 'substance' => '塩酸、硫酸', 'place_id' => $p4, 'start_on' => $M(0, -10)));

    $w = $wk(array('name' => '貝塚 修', 'kana' => 'カイヅカ オサム', 'emp_no' => 'K001', 'sex' => '男', 'birth' => '1975-08-08', 'dept' => '研磨課', 'hired_on' => '1998-04-01'));
    $a = $as($w, array('gyomu' => 'jinpai', 'substance' => '金属の粉じん', 'place_id' => $p5, 'start_on' => '1998-04-01'));
    $ex($w, $a, $M(-24), 'nashi', array('jinpai_kanri' => '1', 'items' => '胸部エックス線写真（見本）', 'reported_on' => ''));

    $w = $wk(array('name' => '藻谷 剛', 'kana' => 'モタニ ツヨシ', 'emp_no' => 'K002', 'sex' => '男', 'birth' => '1966-10-21', 'dept' => '研磨課', 'hired_on' => '1988-04-01'));
    $a = $as($w, array('gyomu' => 'jinpai', 'substance' => '金属の粉じん', 'place_id' => $p5, 'start_on' => '1988-04-01'));
    $ex($w, $a, $M(-11, -20), 'ari', array('jinpai_kanri' => '2', 'finding_detail' => '粒状影（見本）', 'opinion' => '就業制限', 'opinion_detail' => '粉じん作業の時間を短くする（見本）', 'opinion_on' => $M(-10, -25), 'opinion_doctor' => '見本 産業医（架空）', 'measures' => '研磨作業を1日4時間までにした（見本）', 'reported_on' => ''));

    $w = $wk(array('name' => '珊瑚 直樹', 'kana' => 'サンゴ ナオキ', 'emp_no' => 'K003', 'sex' => '男', 'birth' => '1982-02-27', 'dept' => '研磨課', 'hired_on' => '2008-04-01'));
    $a = $as($w, array('gyomu' => 'jinpai', 'substance' => '金属の粉じん', 'place_id' => $p5, 'start_on' => '2008-04-01'));
    $ex($w, $a, $M(-34), 'nashi', array('jinpai_kanri' => '1', 'reported_on' => ''));

    $w = $wk(array('name' => '島田 恵', 'kana' => 'シマダ メグミ', 'emp_no' => 'Q001', 'sex' => '女', 'birth' => '1979-01-05', 'dept' => '品質管理課', 'hired_on' => '2001-04-01', 'note' => '見本の作業員（以前めっき課で粉状のニッケル化合物を取り扱った）'));
    $a = $as($w, array('gyomu' => 'tokka_past', 'substance' => 'ニッケル化合物（粉状の物）', 'start_on' => '2001-04-01', 'special' => 1, 'note' => '2018年に品質管理課へ配置転換（見本）'));
    $ex($w, $a, $M(-8), 'nashi'); $ex($w, $a, $M(-2), 'nashi');

    $w = $wk(array('name' => '渚 拓海', 'kana' => 'ナギサ タクミ', 'emp_no' => 'D006', 'sex' => '男', 'birth' => '2001-05-30', 'dept' => '塗装課', 'hired_on' => '2023-04-01'));
    $a = $as($w, array('gyomu' => 'yuki', 'substance' => 'トルエン、キシレン', 'place_id' => $p1, 'start_on' => '2023-04-01'));
    $ex($w, $a, $M(-7), 'nashi', array('items' => $yuki)); $ex($w, $a, $M(-1), 'yo', $notrep + array('items' => $yuki, 'finding_detail' => '尿中代謝物がやや高い。再検査（見本）'));

    $w = $wk(array('name' => '岩瀬 和夫', 'kana' => 'イワセ カズオ', 'emp_no' => 'M900', 'sex' => '男', 'birth' => '1960-03-03', 'dept' => 'めっき課', 'hired_on' => '1982-04-01', 'left_on' => $M(-14), 'note' => '見本の退職者（退職後も健診の記録を保存。クロム酸は鉱石から製造する事業場ではないので5年）'));
    $a = $as($w, array('gyomu' => 'tokka', 'substance' => 'クロム酸', 'place_id' => $p3, 'start_on' => '1982-04-01', 'end_on' => $M(-14), 'special' => 1, 'keep5' => 1));
    $ex($w, $a, $M(-20), 'nashi');

    kt_set('soon_days', '30');
}
