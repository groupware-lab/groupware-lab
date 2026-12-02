<?php
// ============================================================
// 社内掲示板（バックエンド）
// データの取得・整形だけを行い、最後に画面（keiziban_view.php）を読み込む
// ============================================================
require_once __DIR__ . '/../common/auth_check.php';      //セッションチェック
require_once __DIR__ . '/../common/get_user_info.php';   //loginユーザー表示
require_once __DIR__ . '/../common/approver.php';        //承認ルートの共通部品
require_once __DIR__ . '/../common/db.php';              //DB接続

////申請中の稟議書の数をカウントして表示
$ringiCounter = 0;

$sql = "SELECT COUNT(*) FROM ringi
        WHERE applicant_id = :applicant_id
        AND status = 'pending'";

$stmt = $connection->prepare($sql);
$stmt->bindValue(':applicant_id', $_SESSION['user_id'], PDO::PARAM_INT);
$stmt->execute();
$ringiCounter = (int)$stmt->fetchColumn();

$isApprover = canApprove($loginUser['position'] ?? null, 'sinsei');

// ============================================================
// 設定
// ============================================================

// 絞り込みの選択肢（画面の option の value => users.department に入っている値）
const KEIZIBAN_DEPARTMENT_MAP = [
    'dev'     => '開発',
    'sales'   => '営業',
    'hr'      => '人事',
    'finance' => '財務',
];

const KEIZIBAN_EXCERPT_LENGTH = 80;   // 一覧に出す本文の文字数（超えたら「…」で省略）
const KEIZIBAN_LIST_LIMIT     = 50;   // 一覧に出す件数の上限

// 一覧用に、本文を短く切る（改行は空白に置き換える）
function keizibanExcerpt(string $content): string
{
    $flat = str_replace(["\r\n", "\r", "\n"], ' ', $content);
    if (mb_strlen($flat) > KEIZIBAN_EXCERPT_LENGTH) {
        return mb_substr($flat, 0, KEIZIBAN_EXCERPT_LENGTH) . '…';
    }
    return $flat;
}

// ============================================================
// 絞り込みの受け取り（?category=dev のように受け取る。一覧にない値は「すべての部署」に戻す）
// ============================================================
$filterCode = is_string($_GET['category'] ?? null) ? $_GET['category'] : 'all';
if (!array_key_exists($filterCode, KEIZIBAN_DEPARTMENT_MAP)) {
    $filterCode = 'all';
}

// ============================================================
// 投稿の取得（投稿者の氏名・部署・職位は users とつないで取る）
// ============================================================
$boardSql = "SELECT k.id, k.title, k.content, k.category, k.created_at,
                    u.name AS author_name,
                    u.department AS author_department,
                    u.position AS author_position
             FROM keiziban k
             INNER JOIN users u ON u.id = k.author_id";
$boardParams = [];
if ($filterCode !== 'all') {
    $boardSql .= " WHERE u.department = ?";
    $boardParams[] = KEIZIBAN_DEPARTMENT_MAP[$filterCode];
}
$boardSql .= " ORDER BY k.created_at DESC, k.id DESC LIMIT " . (int)KEIZIBAN_LIST_LIMIT;

try {
    $boardStmt = $connection->prepare($boardSql);
    $boardStmt->execute($boardParams);
    $boardRows = $boardStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('掲示板一覧取得エラー：' . $e->getMessage());
    http_response_code(500);
    exit('システムエラーが発生しました。しばらくしてから再度お試しください。');
}

// ============================================================
// 画面に渡すデータの整形（$postsView と $filterCode を画面側で使う）
// ============================================================
$postsView = [];
foreach ($boardRows as $row) {
    $postsView[] = [
        'title'      => $row['title'],
        'excerpt'    => keizibanExcerpt($row['content']),
        'category'   => $row['category'],                              // 投稿区分（グレーのバッジ）
        'department' => $row['author_department'],                    // 投稿者の部署（赤のバッジ・フッター）
        'tag'        => null,                                          // 青のバッジ「# ○○」の元データ（未定。入れるとバッジが出る）
        'position'   => $row['author_position'],
        'author'     => $row['author_name'],
        'created'    => date('Y-m-d', strtotime($row['created_at'])),
    ];
}

// ============================================================
// 画面を表示
// ============================================================
require __DIR__ . '/keiziban_view.php';
