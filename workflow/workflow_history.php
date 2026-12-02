<?php
require_once __DIR__ . '/../common/auth_check.php';  
require_once __DIR__ . '/../common/db.php';   
require_once __DIR__ . '/../common/get_user_info.php'; 
require_once __DIR__ . '/../common/ringi_status.php';

//ログインしてる人のセッションを取得（申請者のみの稟議内容を取得）
$applicant_id = $_SESSION['user_id'];

//申請履歴表示の実装
$type = $_GET['type'] ?? 'ringi';
if(!in_array($type, ['ringi', 'yuukyuu'], true)) {
  $type = 'ringi';
}

//申請履歴の絞込み
//状態が変な入力の時すべてへ戻す
$status = $_GET['status'] ?? '';
if(!array_key_exists($status, RINGI_STATUS_LABELS)) {
  $status = '';
}

//日付の形式が変にy/m/dの形式でないときに指定なしへ戻す
$date_from = $_GET['date_from'] ?? '';
if(!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_from)) {
  $date_from = '';
}

//日付の形式が変にy/m/dの形式でないときに指定なしへ戻す
$date_to = $_GET['date_to'] ?? '';
if(!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_to)) {
  $date_to = '';
}

//申請履歴を表示　　稟議書か有給申請か分岐
if($type === 'ringi') {
  $filter = "ringi.applicant_id = :applicant_id";

  if($status !== '') {
    $filter .= " AND ringi.status = :status";
  }

  if($date_from !== '') {
  $filter .= " AND ringi.created_at >= :date_from";
  }

  if($date_to !== '') {
    $filter .= " AND ringi.created_at < DATE_ADD(:date_to, INTERVAL 1 DAY)";
  }

  //id,　プロジェクト名,　費用,　申請状況,　申請日を取得
  $sql = "SELECT ringi.id, ringi.project_name, ringi.estimated_cost, ringi.status, ringi.created_at,
          users.name AS current_approver
          FROM ringi
          LEFT JOIN ringi_approvers
            ON ringi_approvers.ringi_id = ringi.id
            AND ringi_approvers.step_order = ringi.current_step
          LEFT JOIN users
            ON users.id = ringi_approvers.approver_id
          WHERE {$filter}
          ORDER BY ringi.created_at DESC";
} elseif($type === 'yuukyuu') {
  //id, 有給開始日,　終了日,　取得日数,　申請状況,　申請日を取得
  $filter = "yuukyuu.applicant_id = :applicant_id";

  if($status !== '') {
    $filter .= " AND yuukyuu.status = :status";
  }

  //開始日の申請日が開始日以降」
  if($date_from !== '') {
  $filter .= " AND yuukyuu.created_at >= :date_from";
  }

  if($date_to !== '') {
    $filter .= " AND yuukyuu.created_at < DATE_ADD(:date_to, INTERVAL 1 DAY)";
  }

  $sql = "SELECT yuukyuu.id, leave_type, start_date, end_date, days, yuukyuu.status, yuukyuu.created_at,
          users.name AS current_approver
          FROM yuukyuu
          LEFT JOIN yuukyuu_approvers
            ON yuukyuu_approvers.yuukyuu_id = yuukyuu.id
            AND yuukyuu_approvers.step_order = yuukyuu.current_step
          LEFT JOIN users
            ON users.id = yuukyuu_approvers.approver_id
          WHERE {$filter}
          ORDER BY yuukyuu.created_at DESC";
} 

$stmt = $connection->prepare($sql);
$stmt->bindValue(':applicant_id', $_SESSION['user_id'], PDO::PARAM_INT);
if($status !=='') {
  $stmt->bindValue(':status', $status);
}

if($date_from !== '') {
  $stmt->bindValue(':date_from', $date_from);
}

if($date_to !== '') {
  $stmt->bindValue(':date_to', $date_to);
}

$stmt->execute();
$histories = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="ja">
  <head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>申請履歴</title>
    <link href="../assets/css/bootstrap.min.css" rel="stylesheet">
    <link href="../common/common.css" rel="stylesheet">
  </head>

  <body class="app-page d-flex flex-column min-vh-100">
    <?php require_once __DIR__ . '/../common/header.php';?>

    <main class="container-fluid px-4 flex-grow-1">
      <div class="card border border-1 shadow-sm p-3 mt-3">

        <div class="d-flex justify-content-between align-items-center">
          <h2 class="h6 fw-bold mb-3">全件：申請履歴</h2>
        </div>

        <form method="get" class="row g-2 align-items-center mb-3">

          <div class="col-auto d-flex align-items-center">
            <label class="small text-muted me-1">種別</label>
            <select name="type" class="form-select form-select-sm" onchange="this.form.submit();">
              <option value="ringi" <?= $type === 'ringi' ? ' selected' : ''?>>稟議書</option>
              <option value="yuukyuu" <?= $type === 'yuukyuu' ? ' selected' : ''?>>有給申請</option>
            </select>
          </div>

          <div class="col-auto d-flex align-items-center">
            <label class="small text-muted me-1">状態</label>
            <select name="status" class="form-select form-select-sm">
              <option value="">すべて</option>
                <?php foreach(RINGI_STATUS_LABELS as $key => $st): ?>
                  <option value="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8')?>"<?= $key === $status ? ' selected' : '' ?>>
                    <?= htmlspecialchars($st['label'], ENT_QUOTES, 'UTF-8') ?>
                  </option>
                <?php endforeach; ?>
            </select>
          </div>

          <div class="col-auto d-flex align-items-center">
            <label class="small text-muted me-1">期間</label>
            <input type="date" name="date_from" value="<?= htmlspecialchars($date_from, ENT_QUOTES, 'UTF-8') ?>" class="form-control form-control-sm">
            <span class="small mx-1">～</span>
            <input type="date" name="date_to" value="<?= htmlspecialchars($date_to, ENT_QUOTES, 'UTF-8') ?>" class="form-control form-control-sm"> 
          </div>

          <div class="col-auto">
            <button type="submit" class="btn btn-sm btn-primary">絞り込む</button>
            <a href="workflow_history.php?type=<?= htmlspecialchars($type, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-sm btn-outline-secondary">クリア</a>
          </div>          
        </form>

        <?php if(empty($histories)): ?>
          <?php if($status !== '' || $date_from !== '' || $date_to !== ''): ?>
            <p class="text-muted small mb-0">条件に合う申請はありません。</p>
          <?php else: ?>
            <p class="text-muted small mb-0">申請履歴はまだありません。</p>
          <?php endif; ?>
        <?php else: ?>

          <div class="table-responsive">
            <table class="table table-sm table-hover align-middle mb-0">
              <thead class="table-light">
                <tr>
                  <th>申請No</th>
                  <th>申請日</th>
                  <?php if($type === 'ringi'):?>
                    <th>件名</th>
                    <th class="text-end pe-4">費用見積</th>
                  <?php elseif($type === 'yuukyuu'):?>
                    <th>休暇種別</th>
                    <th>取得期間</th>
                    <th>取得日数</th>
                  <?php endif; ?>
                    <th>ステータス</th>
                    <th>現在の承認者</th>
                </tr>
              </thead>

              <tbody>
                <?php foreach($histories as $h): ?>
                  <?php $s = ringiStatusLabel($h['status']); ?>
                  <tr class="position-relative">
                    <!-- 申請NO -->
                    <?php $prefix = ($type === 'ringi') ? 'R' : 'Y'; ?> 
                    <td><?= sprintf('%s-%04d', $prefix, $h['id']) ?></td>

                    <!-- 申請日 -->
                    <td><?= date('Y/m/d', strtotime($h['created_at'])) ?></td>

                    <?php if($type === 'ringi'): ?>
                      <!-- プロジェクト名 -->
                      <td>
                        <a href="../ringi/approval_detail.php?id=<?= (int)$h['id'] ?>"class="stretched-link text-dark text-decoration-none">
                          <?= htmlspecialchars($h['project_name'], ENT_QUOTES, 'UTF-8') ?>
                        </a>
                      </td>
                      <!-- 費用見積 -->
                      <td class="text-end pe-4"><?= number_format((int)$h['estimated_cost']) ?>円</td>
                    <?php elseif($type === 'yuukyuu'): ?>

                      <!-- 休暇種別 -->
                      <td>
                        <a href="../yuukyu/yuukyuu_detail.php?id=<?= (int)$h['id']?>"class="stretched-link text-dark text-decoration-none">
                          <?= htmlspecialchars($h['leave_type'], ENT_QUOTES, 'UTF-8')?>
                        </a>
                      </td>
                      <!-- 取得期間 -->
                      <td><?= date('Y/m/d', strtotime($h['start_date'])), '～', date('Y/m/d', strtotime($h['end_date'])) ?></td>

                      <!-- 取得日数 -->
                      <td><?= htmlspecialchars($h['days'], ENT_QUOTES, 'UTF-8')?></td>
                    <?php endif; ?>

                      <!-- 承認ステータス -->
                      <td>
                        <span class="badge <?= $s['class']?>">
                          <?= htmlspecialchars($s['label'], ENT_QUOTES, 'UTF-8') ?>
                        </span>
                      </td>

                      <!-- 現在の承認者 -->
                      <td>
                        <?= $h['status'] === 'pending' ? htmlspecialchars($h['current_approver'] ?? '-', ENT_QUOTES, 'UTF-8'): '-' ?>
                      </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>

        <a href="workflow_main.php" class="small d-inline-block mt-3">← ワークフローに戻る</a>
      </div>
    </main>
  </body>
</html>
