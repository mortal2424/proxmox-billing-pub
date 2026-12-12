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

function billingDebitDate(mixed $value): string
{
    if (!is_string($value) || !preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $value, $parts)) {
        return '';
    }
    return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $value : '';
}

function billingDebitGuests(PDO $pdo, int $userId): array
{
    $statement = $pdo->prepare("SELECT v.id, v.vm_id, v.vm_type, v.hostname, v.created_at, n.node_name
        FROM vms v LEFT JOIN proxmox_nodes n ON n.id = v.node_id
        WHERE v.user_id = ? AND v.vm_type IN ('qemu', 'lxc')
        ORDER BY v.hostname, v.vm_type, v.vm_id, v.id");
    $statement->execute([$userId]);
    return $statement->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
}

function billingDebitHistoryFilters(array $query): array
{
    $period = $query['debits_timeframe'] ?? 'month';
    $balance = $query['debits_balance'] ?? '';
    $search = $query['debits_search'] ?? '';
    $perPage = $query['debits_per_page'] ?? '20';

    return [
        'debits_from' => billingDebitDate($query['debits_from'] ?? null),
        'debits_to' => billingDebitDate($query['debits_to'] ?? null),
        'debits_guest' => filter_var($query['debits_guest'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: '',
        'debits_timeframe' => is_string($period) && isset(billingDebitHistoryPeriods()[$period]) ? $period : 'month',
        'debits_balance' => in_array($balance, ['main', 'bonus'], true) ? $balance : '',
        'debits_search' => is_string($search) ? mb_substr(mb_scrub(trim($search), 'UTF-8'), 0, 100, 'UTF-8') : '',
        'debits_per_page' => in_array($perPage, ['10', '20', '50', '100'], true) ? (int) $perPage : 20,
        'debits_page' => filter_var($query['debits_page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1,
    ];
}

function loadBillingDebitHistory(PDO $pdo, int $userId, array $filters, array $guests = []): array
{
    $where = "WHERE user_id = ? AND type = 'debit'";
    $params = [$userId];

    $from = $filters['debits_from'];
    $to = $filters['debits_to'];
    $guestId = $filters['debits_guest'];
    $error = '';
    if ($from !== '' && $to !== '' && $from > $to) {
        $error = 'Дата начала должна быть не позже даты окончания.';
    } elseif ($guestId !== '' && !isset($guests[$guestId])) {
        $error = 'Выберите машину из списка своих ресурсов.';
    }
    if ($error !== '') {
        return ['total' => 0, 'amount' => '0', 'page' => 1, 'pages' => 1, 'rows' => [], 'error' => $error];
    }

    if ($from !== '' || $to !== '') {
        if ($from !== '') {
            $where .= ' AND created_at >= ?';
            $params[] = $from . ' 00:00:00';
        }
        if ($to !== '') {
            $where .= ' AND created_at <= ?';
            $params[] = $to . ' 23:59:59';
        }
    } else {
        $interval = billingDebitHistoryPeriods()[$filters['debits_timeframe']][1];
        if ($interval !== null) {
            $cutoff = $pdo->query("SELECT DATE_SUB(NOW(), INTERVAL $interval)")->fetchColumn();
            $where .= ' AND created_at >= ?';
            $params[] = $cutoff;
        }
    }

    if ($guestId !== '') {
        $guest = $guests[$guestId];
        $recordedId = "CASE WHEN JSON_VALID(metadata) THEN JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.guest_id')) END";
        $where .= " AND (($recordedId) = ?";
        $params[] = (string) $guestId;

        // Old transactions have only the guest type and Proxmox VMID in their description.
        // A reused VMID or a duplicate across nodes must not attach someone else's history.
        $matchingGuests = array_filter($guests, static fn (array $candidate): bool =>
            $candidate['vm_id'] == $guest['vm_id'] && $candidate['vm_type'] === $guest['vm_type']
        );
        if (count($matchingGuests) === 1 && $guest['created_at'] !== null) {
            $where .= " OR (($recordedId) IS NULL AND description LIKE ? AND created_at >= ?)";
            $type = $guest['vm_type'] === 'lxc' ? 'контейнер' : 'ВМ';
            $params[] = "Списание за $type #{$guest['vm_id']} (%";
            $params[] = $guest['created_at'];
        }
        $where .= ')';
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
