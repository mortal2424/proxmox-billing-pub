<div class="aw-card aw-record-metrics">
    <?php foreach ($recordMetrics as [$label, $value, $icon, $tone]): ?>
        <div class="aw-stat">
            <span class="aw-tile <?= htmlspecialchars($tone) ?>" aria-hidden="true">
                <i class="fas fa-<?= htmlspecialchars($icon) ?>"></i>
            </span>
            <div>
                <small><?= htmlspecialchars($label) ?></small>
                <strong><?= htmlspecialchars((string) $value) ?></strong>
            </div>
        </div>
    <?php endforeach; ?>
</div>
