<?php

function billingDebitHistoryPeriods(): array
{
    return [
        'day' => ['Последние 24 часа', '1 DAY'],
        'week' => ['Последние 7 дней', '7 DAY'],
        'month' => ['Последние 30 дней', '30 DAY'],
        'year' => ['Последний год', '1 YEAR'],
        'all' => ['За всё время', null],
    ];
}

function billingDebitHistoryFilters(array $query): array
{
    $period = $query['debits_timeframe'] ?? 'month';
    $balance = $query['debits_balance'] ?? '';
    $search = $query['debits_search'] ?? '';
    $perPage = $query['debits_per_page'] ?? '20';

    return [
        'debits_timeframe' => is_string($period) && isset(billingDebitHistoryPeriods()[$period]) ? $period : 'month',
        'debits_balance' => in_array($balance, ['main', 'bonus'], true) ? $balance : '',
        'debits_search' => is_string($search) ? mb_substr(mb_scrub(trim($search), 'UTF-8'), 0, 100, 'UTF-8') : '',
        'debits_per_page' => in_array($perPage, ['10', '20', '50', '100'], true) ? (int) $perPage : 20,
        'debits_page' => filter_var($query['debits_page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1,
    ];
}

function loadBillingDebitHistory(PDO $pdo, int $userId, array $filters): array
{
    $where = "WHERE user_id = ? AND type = 'debit'";
    $params = [$userId];

    $interval = billingDebitHistoryPeriods()[$filters['debits_timeframe']][1];
    if ($interval !== null) {
        $cutoff = $pdo->query("SELECT DATE_SUB(NOW(), INTERVAL $interval)")->fetchColumn();
        $where .= ' AND created_at >= ?';
        $params[] = $cutoff;
    }

    if ($filters['debits_balance'] !== '') {
        $where .= ' AND balance_type = ?';
        $params[] = $filters['debits_balance'];
    }

    if ($filters['debits_search'] !== '') {
        $where .= " AND description LIKE ? ESCAPE '!'";
        $params[] = '%' . strtr($filters['debits_search'], ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
    }

    $summary = $pdo->prepare("SELECT COUNT(*) AS total, COALESCE(SUM(amount), 0) AS amount FROM transactions $where");
    $summary->execute($params);
    $result = $summary->fetch(PDO::FETCH_ASSOC);
    $total = (int) $result['total'];
    $perPage = $filters['debits_per_page'];
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min($filters['debits_page'], $pages);

    $rows = $pdo->prepare("SELECT created_at, description, balance_type, amount, metadata
        FROM transactions $where ORDER BY created_at DESC, id DESC LIMIT ? OFFSET ?");
    foreach ($params as $index => $value) {
        $rows->bindValue($index + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $rows->bindValue(count($params) + 1, $perPage, PDO::PARAM_INT);
    $rows->bindValue(count($params) + 2, ($page - 1) * $perPage, PDO::PARAM_INT);
    $rows->execute();

    return [
        'total' => $total,
        'amount' => $result['amount'],
        'page' => $page,
        'pages' => $pages,
        'rows' => $rows->fetchAll(PDO::FETCH_ASSOC),
    ];
}

function formatBillingDebitAmount(string|int|float $amount): string
{
    $formatted = number_format((float) $amount, 6, ',', ' ');
    [$whole, $fraction] = explode(',', $formatted);
    return $whole . ',' . str_pad(rtrim($fraction, '0'), 2, '0') . ' ₽';
}
