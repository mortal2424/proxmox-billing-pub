<?php
if (!isset($debit_history)) {
    http_response_code(404);
    return;
}
?>
<div id="debits-history">
    <form method="get" action="billing.php#billing-history-heading">
        <input type="hidden" name="history_tab" value="debits">
        <?php foreach ($history_payment_query as $name => $value): ?>
            <input type="hidden" name="<?= $name ?>" value="<?= $value ?>">
        <?php endforeach; ?>
        <div class="debit-filters">
            <label>Дата с
                <input type="date" name="debits_from" value="<?= $debit_filters['debits_from'] ?>">
            </label>
            <label>Дата по
                <input type="date" name="debits_to" value="<?= $debit_filters['debits_to'] ?>">
            </label>
            <label>ВМ или LXC
                <select name="debits_guest">
                    <option value="">Все машины</option>
                    <?php foreach ($debit_guests as $id => $guest):
                        $type = $guest['vm_type'] === 'lxc' ? 'LXC' : 'ВМ';
                        $label = "{$guest['hostname']} · $type #{$guest['vm_id']}";
                        if ($guest['node_name'] !== null) {
                            $label .= " · {$guest['node_name']}";
                        }
                    ?>
                        <option value="<?= (int) $id ?>"<?= $debit_filters['debits_guest'] === (int) $id ? ' selected' : '' ?>><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Период
                <select name="debits_timeframe">
                    <?php foreach (billingDebitHistoryPeriods() as $key => [$label]): ?>
                        <option value="<?= $key ?>"<?= $debit_filters['debits_timeframe'] === $key ? ' selected' : '' ?>><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Баланс
                <select name="debits_balance">
                    <?php foreach (['' => 'Все балансы', 'main' => 'Основной', 'bonus' => 'Бонусный'] as $key => $label): ?>
                        <option value="<?= $key ?>"<?= $debit_filters['debits_balance'] === $key ? ' selected' : '' ?>><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Описание или номер ВМ
                <input type="search" name="debits_search" maxlength="100" placeholder="Например, #114" value="<?= htmlspecialchars($debit_filters['debits_search'], ENT_QUOTES, 'UTF-8') ?>">
            </label>
            <label>Строк на странице
                <select name="debits_per_page">
                    <?php foreach ($history_page_sizes as $size): ?>
                        <option value="<?= $size ?>"<?= $debit_filters['debits_per_page'] === (int) $size ? ' selected' : '' ?>><?= $size ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <div class="debit-filter-actions">
            <button type="submit" class="btn btn-primary">Применить</button>
            <?php if ($debit_filters !== billingDebitHistoryFilters([])): ?>
                <a class="btn" href="<?= $history_url(['history_tab' => 'debits'] + billingDebitHistoryFilters([])) ?>">Сбросить</a>
            <?php endif; ?>
        </div>
        <small>Выбранные даты имеют приоритет над периодом. Конечная дата включается целиком.</small>
    </form>

    <?php if (!empty($debit_history['error'])): ?>
        <p class="debit-empty" role="alert"><?= htmlspecialchars($debit_history['error']) ?></p>
    <?php else: ?>
    <div class="debit-summary">
        <span>Списано по фильтрам</span>
        <strong><?= formatBillingDebitAmount($debit_history['amount']) ?></strong>
        <span>Операций: <?= $debit_history['total'] ?></span>
    </div>
    <?php if (!$debit_history['rows']): ?>
        <p class="debit-empty">Списаний по выбранным фильтрам нет.</p>
    <?php else: ?>
        <div class="debit-ledger-scroll" tabindex="0" role="region" aria-label="Таблица списаний">
            <table class="debit-ledger">
                <thead><tr><th scope="col">Дата</th><th scope="col">Операция</th><th scope="col">Баланс</th><th scope="col">Сумма</th></tr></thead>
                <tbody>
                    <?php foreach ($debit_history['rows'] as $debit):
                        $metadata = json_decode($debit['metadata'] ?? '', true);
                        $timestamp = strtotime($debit['created_at'] ?? '');
                    ?>
                        <tr>
                            <td>
                                <?php if ($timestamp !== false): ?>
                                    <time datetime="<?= date(DATE_ATOM, $timestamp) ?>"><?= date('d.m.Y H:i', $timestamp) ?></time>
                                <?php else: ?>—<?php endif; ?>
                            </td>
                            <td>
                                <?= htmlspecialchars($debit['description'], ENT_QUOTES, 'UTF-8') ?>
                                <?php if (isset($metadata['tariff_name']) || isset($metadata['disk']) || isset($metadata['cpu'])): ?>
                                    <details>
                                        <summary>Детализация</summary>
                                        <dl>
                                            <?php if (isset($metadata['tariff_name'])): ?>
                                                <dt>Тариф</dt>
                                                <dd><?= htmlspecialchars((string) $metadata['tariff_name'], ENT_QUOTES, 'UTF-8') ?><?php if (isset($metadata['tariff_price'])): ?> · <?= formatBillingDebitAmount((float) $metadata['tariff_price']) ?>/мес.<?php endif; ?></dd>
                                            <?php else: ?>
                                                <?php foreach ([
                                                    ['cpu', 'cpu_price', 'vCPU', ''],
                                                    ['memory', 'memory_price', 'RAM', ' МБ'],
                                                    ['disk', 'disk_price', 'Диск', ' ГБ'],
                                                ] as [$resource, $price, $label, $unit]): ?>
                                                    <?php if (isset($metadata[$resource], $metadata[$price])): ?>
                                                        <dt><?= $label ?></dt>
                                                        <dd><?= (int) $metadata[$resource] ?><?= $unit ?> × <?= formatBillingDebitAmount((float) $metadata[$price]) ?></dd>
                                                    <?php endif; ?>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </dl>
                                    </details>
                                <?php endif; ?>
                            </td>
                            <td><?= $debit['balance_type'] === 'bonus' ? 'Бонусный' : 'Основной' ?></td>
                            <td>−<?= formatBillingDebitAmount($debit['amount']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($debit_history['pages'] > 1): ?>
            <nav class="pagination" aria-label="Страницы истории списаний">
                <?php if ($debit_history['page'] > 1): ?>
                    <a class="page-link" href="<?= $history_url(['history_tab' => 'debits', 'debits_page' => $debit_history['page'] - 1]) ?>">Назад</a>
                <?php endif; ?>
                <span class="page-info">Страница <?= $debit_history['page'] ?> из <?= $debit_history['pages'] ?></span>
                <?php if ($debit_history['page'] < $debit_history['pages']): ?>
                    <a class="page-link" href="<?= $history_url(['history_tab' => 'debits', 'debits_page' => $debit_history['page'] + 1]) ?>">Вперёд</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
    <?php endif; ?>
</div>
