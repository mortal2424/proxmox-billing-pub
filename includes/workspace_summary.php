<?php

function workspaceAccountSummary(PDO $pdo, int $userId): ?array
{
    $project=(int)($_SESSION['active_project']??0);
    $owner=$project?(int)projectResolve($pdo,$userId,$project)['owner_id']:$userId;
    $query = $pdo->prepare("SELECT u.balance,u.bonus_balance,
        (SELECT COUNT(*) FROM vms v WHERE v.user_id=$owner AND v.project_id=$project AND (v.status IS NULL OR v.status<>'deleted')) AS resources,
        (SELECT COUNT(*) FROM vms v WHERE v.user_id=$owner AND v.project_id=$project AND v.status='running') AS running,
        (SELECT COUNT(*) FROM tickets t WHERE t.user_id=u.id AND t.status IN ('open','pending','answered')) AS tickets
        FROM users u WHERE u.id=? AND u.is_active=1");
    $query->execute([$userId]);
    return $query->fetch(PDO::FETCH_ASSOC) ?: null;
}
