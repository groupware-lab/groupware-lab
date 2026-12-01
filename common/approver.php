<?php
// --共通部品----承認ルートを設定したphp
//承認ルートをカスタマイズしたいときはここをいじる
// 稟議（課長職以上)

const APPROVER_POSITIONS = [
  'ringi' =>['課長', '部長', '副社長', '社長'],
  'yuukyuu' => ['課長', '部長', '副社長', '社長']
];

//職位が一覧の中にあるか」を調べて、true か false を返す。
function canApprove(?string $position, string $type): bool {
  return in_array($position, APPROVER_POSITIONS[$type] ?? [], true);
}

//承認待ちの申請（稟議・有給）の集計
function getPendingApprovalCounts(PDO $connection, int $userId, ?string $position): array {
  $counts = ['ringi' => 0, 'yuukyuu' => 0, 'total' => 0];

  //稟議
  if(canApprove($position, 'ringi')) {
    $stmt = $connection->prepare(
      "SELECT COUNT(*)
         FROM ringi_approvers 
         JOIN ringi ON ringi.id   = ringi_approvers.ringi_id
         WHERE ringi_approvers.approver_id = :me
           AND ringi_approvers.step_order  = ringi.current_step
           AND ringi_approvers.status      = 'waiting'
           AND ringi.status       = 'pending'"
    );

    $stmt->bindValue(':me', $userId, PDO::PARAM_INT);
    $stmt->execute();
    $counts['ringi'] = (int)$stmt->fetchColumn();
  }

  //有給
  if(canApprove($position, 'yuukyuu')) {
    $stmt = $connection->prepare(
    "SELECT COUNT(*)
     FROM yuukyuu_approvers
     JOIN yuukyuu ON yuukyuu.id          = yuukyuu_approvers.yuukyuu_id
     WHERE yuukyuu_approvers.approver_id = :me
       AND yuukyuu_approvers.step_order  = yuukyuu.current_step
       AND yuukyuu_approvers.status      = 'waiting'
       AND yuukyuu.status                = 'pending'"
  );
  $stmt->bindValue(':me', $userId, PDO::PARAM_INT);
  $stmt->execute();
  $counts['yuukyuu'] = (int)$stmt->fetchColumn();
  }

  $counts['total'] = $counts['ringi'] + $counts['yuukyuu'];

  return $counts;
}