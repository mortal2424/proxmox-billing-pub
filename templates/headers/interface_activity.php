<?php
// Use the account's financial data only. An invited project's owner can be
// different from the account that is viewing the overview.
if ($userId !== (int) ($_SESSION['user']['id'] ?? 0)) {
    return;
}

$query = $pdo->prepare("SELECT type, amount, description, created_at
    FROM transactions
    WHERE user_id = ? AND type IN ('credit', 'debit')
    ORDER BY created_at DESC, id DESC LIMIT 5");
$query->execute([$userId]);
$recentOperations = $query->fetchAll(PDO::FETCH_ASSOC);
?>
<section class="cloud-panel cloud-activity" aria-labelledby="cloud-activity-title">
    <header class="cloud-section-head">
        <h2 id="cloud-activity-title">Последние операции</h2>
        <a href="/templates/billing.php?view=history">Открыть историю <span aria-hidden="true">→</span></a>
    </header>
    <?php if (!$recentOperations): ?>
        <p class="cloud-empty">Операций пока нет.</p>
    <?php else: ?>
        <ul class="cloud-activity-list">
            <?php foreach ($recentOperations as $operation): ?>
                <?php $debit = $operation['type'] === 'debit'; ?>
                <li>
                    <span><?= htmlspecialchars($operation['description'] ?: ($debit ? 'Списание' : 'Пополнение'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
                    <strong><?= $debit ? '−' : '+' ?><?= $money(abs((float) $operation['amount'])) ?></strong>
                    <time datetime="<?= htmlspecialchars(str_replace(' ', 'T', $operation['created_at'])) ?>"><?= date('d.m.Y H:i', strtotime($operation['created_at'])) ?></time>
                </li>
            <?php endforeach ?>
        </ul>
    <?php endif ?>
</section>
