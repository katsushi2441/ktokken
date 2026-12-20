<?php
/**
 * Kurage 特殊健診・作業環境測定台帳 — MCP サーバー（手元の PC に置くブリッジ・1ファイル・依存ライブラリなし）。
 *
 * サーバーに置いた ktokken.php の AI の窓口（?api=mcp）を、HTTPS 越しに Claude Code / Claude Desktop / Codex などの AI につなぐ。
 * AI は読むだけ：概要、期限（健診・医師の意見・報告・作業環境測定・第3管理区分）、作業場所と測定の記録、作業員ごとの従事と次の健診、個人ばく露測定、制度の決まり。
 * 健診の結果は機微な個人情報なので、サーバーの設定の既定では、氏名・社員番号と一人ひとりの所見・医師の意見を返さない（作業員ID と所属・件数だけ）。
 *   返してよいと社内で決めたときだけ、ktokken_config.php で KT_MCP_NAMES・KT_MCP_FINDINGS を true にする。
 * 登録・変更・削除はできない（決めるのは人）。
 *
 * サーバー側の準備: ktokken_config.php に合言葉を入れる（未定義・空なら窓口は閉じている）
 *   define('KT_API_TOKEN', '（php -r "echo bin2hex(random_bytes(32));" で作った文字列）');
 *
 * 手元の PC での登録（Claude Code）:
 *   claude mcp add ktokken \
 *     -e KTOKKEN_URL=https://example.co.jp/eisei/ktokken.php \
 *     -e KTOKKEN_TOKEN=（サーバーに入れた合言葉） \
 *     -- php /path/to/ktokken_mcp.php
 *
 * プロトコル: MCP stdio transport（JSON-RPC 2.0・1行1メッセージ）。
 * MIT License / (c) 株式会社エクスブリッジ
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$URL = getenv('KTOKKEN_URL') ?: '';
$TOKEN = getenv('KTOKKEN_TOKEN') ?: '';

if ($URL === '' || $TOKEN === '') {
    fwrite(STDERR, "KTOKKEN_URL と KTOKKEN_TOKEN を環境変数で渡してください。\n例: claude mcp add ktokken -e KTOKKEN_URL=https://example.co.jp/eisei/ktokken.php -e KTOKKEN_TOKEN=xxxx -- php " . __FILE__ . "\n");
    exit(1);
}
if (stripos($URL, 'https://') !== 0 && stripos($URL, 'http://127.0.0.1') !== 0 && stripos($URL, 'http://localhost') !== 0) {
    fwrite(STDERR, "KTOKKEN_URL は https:// で指定してください（合言葉と健診の情報が平文で流れるため）。\n");
    exit(1);
}

function kt_api(string $cmd, array $args): array
{
    $ch = curl_init($GLOBALS['URL'] . (strpos($GLOBALS['URL'], '?') === false ? '?' : '&') . 'api=mcp');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['cmd' => $cmd, 'args' => $args], JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-KTOKKEN-Token: ' . $GLOBALS['TOKEN']],
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false,
    ]);
    $body = curl_exec($ch); $err = curl_error($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($body === false) { return [false, 'サーバーにつながりません: ' . $err]; }
    $j = json_decode((string)$body, true);
    if (!is_array($j)) { return [false, 'API の応答が JSON ではありません（HTTP ' . $code . '）。KTOKKEN_URL が ktokken.php を指しているか確かめてください。']; }
    if (empty($j['ok'])) { return [false, (string)($j['error'] ?? 'エラー（HTTP ' . $code . '）')]; }
    return [true, json_encode($j['result'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)];
}

$S = fn(array $props, array $req = []) => ['type' => 'object', 'properties' => $props ?: new stdClass(), 'required' => $req];
$str = fn(string $d) => ['type' => 'string', 'description' => $d];
$TOOLS = [
    ['name' => 'kt_summary', 'description' => '概要：業務ごとの従事者数、健診の期限切れ・記録なし・近いの件数、医師の意見がまだの件数、報告がまだのまとまり、直近1年の所見の件数（業務ごと）、第3管理区分の場所。', 'inputSchema' => $S([])],
    ['name' => 'kt_due', 'description' => '期限の一覧：特殊健診の次の期限（過ぎた・近い・記録が無い）、医師の意見聴取の期限、労働基準監督署への報告がまだの健診、作業環境測定の期限、第3管理区分の場所でまだ記録していない措置。既定では作業員は作業員ID と所属だけ。', 'inputSchema' => $S([])],
    ['name' => 'kt_places', 'description' => '作業場所（単位作業場所）：測定の種類・物質・いちばん新しい管理区分・前回と次の測定の目安・直近の測定の記録（結果は書いてあるとおり）。', 'inputSchema' => $S([])],
    ['name' => 'kt_workers', 'description' => '作業員ごとの従事する業務・物質・作業場所・前回の健診の日・次の期限の目安・1年以内ごとにできる条件の目安。既定では氏名と所見を返さない。dept で所属を絞れる。', 'inputSchema' => $S(['dept' => $str('所属の一部。省くと全部')])],
    ['name' => 'kt_exposures', 'description' => '個人ばく露測定の記録（物質・時間の区分・結果と濃度基準値は書いてあるとおり。判定はしていない）。', 'inputSchema' => $S([])],
    ['name' => 'kt_rules', 'description' => '制度の決まり：業務ごとの健診の間隔・根拠・個人票と保存・報告の方法、作業環境測定の間隔と保存、確かめた法令の版。', 'inputSchema' => $S([])],
];
$MAP = ['kt_summary' => 'summary', 'kt_due' => 'due', 'kt_places' => 'places', 'kt_workers' => 'workers', 'kt_exposures' => 'exposures', 'kt_rules' => 'rules'];

function reply($id, array $result): void { fwrite(STDOUT, json_encode(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result], JSON_UNESCAPED_UNICODE) . "\n"); fflush(STDOUT); }
function reply_err($id, int $code, string $msg): void { fwrite(STDOUT, json_encode(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $msg]], JSON_UNESCAPED_UNICODE) . "\n"); fflush(STDOUT); }

while (($line = fgets(STDIN)) !== false) {
    $line = trim($line);
    if ($line === '') { continue; }
    $m = json_decode($line, true);
    if (!is_array($m)) { reply_err(null, -32700, 'Parse error'); continue; }
    $id = $m['id'] ?? null;
    $method = (string)($m['method'] ?? '');
    if ($id === null) { continue; }   // 通知（notifications/initialized など）には返事をしない
    switch ($method) {
        case 'initialize':
            reply($id, ['protocolVersion' => (string)($m['params']['protocolVersion'] ?? '2025-06-18'), 'capabilities' => ['tools' => new stdClass()],
                'serverInfo' => ['name' => 'ktokken', 'version' => '0.1.0'],
                'instructions' => 'Kurage 特殊健診・作業環境測定台帳（化学物質などを扱う事業場の、特殊健康診断・作業環境測定・個人ばく露測定の台帳）を読むだけの窓口です。健診や測定の期限が近いものを洗い出す、第3管理区分の場所でまだ記録していない措置を確かめる、報告がまだの健診を数える、といった使い方をします。期限・条件・保存期間は条文の間隔から出した目安なので、法令に合っているかを断定せず、最終判断は産業医・衛生管理者が行うと伝えてください。健診の結果は機微な個人情報です。氏名や所見が返ってこないのは設定によるもので、推し量って補わないでください。登録・変更はできません。']);
            break;
        case 'ping': reply($id, []); break;
        case 'tools/list': reply($id, ['tools' => $TOOLS]); break;
        case 'tools/call':
            $name = (string)($m['params']['name'] ?? '');
            $args = (array)($m['params']['arguments'] ?? []);
            if (!isset($MAP[$name])) {
                reply($id, ['content' => [['type' => 'text', 'text' => 'この機能は使えません: ' . $name]], 'isError' => true]); break;
            }
            [$ok, $text] = kt_api($MAP[$name], $args);
            reply($id, ['content' => [['type' => 'text', 'text' => $text]], 'isError' => !$ok]);
            break;
        default: reply_err($id, -32601, 'Method not found: ' . $method);
    }
}
