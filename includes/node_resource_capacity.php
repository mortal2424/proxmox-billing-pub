<?php
require_once __DIR__ . '/guest_operation_lock.php';
/** Strict no-overcommit accounting uses configured resources, not CPU load or ballooned RAM. */
function nodeCapacityPositiveInt(mixed $value, string $label): int
{
    if (!is_int($value) && !is_string($value)) throw new RuntimeException('Не удалось определить '.$label);
    $number = filter_var($value, FILTER_VALIDATE_INT);
    if ($number === false || $number < 1) throw new RuntimeException('Не удалось определить '.$label);
    return $number;
}
function nodeCapacityMemoryMiB(mixed $value): int
{
    if (is_int($value) || (is_string($value) && ctype_digit($value))) return nodeCapacityPositiveInt($value, 'RAM гостя');
    if (!is_string($value)) throw new RuntimeException('Не удалось определить RAM гостя');
    $memory = [];
    foreach (explode(',', $value) as $field) {
        if (!preg_match('/^(current|max)=([1-9][0-9]*)$/D', $field, $match)) throw new RuntimeException('Неизвестный формат RAM гостя');
        $memory[$match[1]] = nodeCapacityPositiveInt($match[2], 'RAM гостя');
    }
    if (!isset($memory['current'])) throw new RuntimeException('Не удалось определить RAM гостя');
    return max($memory);
}
function nodeResourceCapacityBudget(array $status, array $inventories, callable $readConfig): array
{
    $totalCpu = nodeCapacityPositiveInt($status['cpuinfo']['cpus'] ?? null, 'число CPU ноды');
    $totalMemory = nodeCapacityPositiveInt($status['memory']['total'] ?? null, 'общий объём RAM ноды');
    $freeMemory = filter_var($status['memory']['free'] ?? null, FILTER_VALIDATE_INT);
    if ($freeMemory === false || $freeMemory < 0) throw new RuntimeException('Не удалось определить свободную RAM ноды');
    $allocatedCpu = $allocatedMemory = 0;
    foreach (['qemu','lxc'] as $type) {
        if (!isset($inventories[$type]) || !is_array($inventories[$type])) throw new RuntimeException('Не удалось получить список гостей ноды');
        $seen = [];
        foreach ($inventories[$type] as $guest) {
            if (!is_array($guest)) throw new RuntimeException('Некорректный список гостей ноды');
            if (!empty($guest['template'])) continue;
            $vmid = nodeCapacityPositiveInt($guest['vmid'] ?? null, 'VMID гостя');
            if (isset($seen[$vmid])) throw new RuntimeException('Повторяющийся VMID в списке гостей');
            $seen[$vmid] = true;
            $config = $readConfig($type,$vmid);
            if (!is_array($config) || !$config) throw new RuntimeException('Не удалось получить конфигурацию гостя');
            if (!empty($config['template'])) continue;
            if ($type === 'qemu') {
                $cores = nodeCapacityPositiveInt($config['cores'] ?? 1, 'число ядер гостя');
                $sockets = nodeCapacityPositiveInt($config['sockets'] ?? 1, 'число сокетов гостя');
                if ($cores > intdiv(PHP_INT_MAX,$sockets)) throw new RuntimeException('Некорректное число CPU гостя');
                $cpu = $cores*$sockets;
            } else {
                // An unbounded container can use every host CPU and leaves no allocatable CPU budget.
                $cpu = !isset($config['cores']) || (string)$config['cores'] === '0' ? $totalCpu : nodeCapacityPositiveInt($config['cores'],'число ядер контейнера');
            }
            $memoryMiB = nodeCapacityMemoryMiB($config['memory'] ?? null);
            if ($memoryMiB > intdiv(PHP_INT_MAX,1048576) || $allocatedCpu > PHP_INT_MAX-$cpu || $allocatedMemory > PHP_INT_MAX-$memoryMiB*1048576) throw new RuntimeException('Некорректный объём ресурсов гостя');
            $allocatedCpu += $cpu;
            $allocatedMemory += $memoryMiB*1048576;
        }
    }
    return ['total_cpu'=>$totalCpu,'allocated_cpu'=>$allocatedCpu,'available_cpu'=>max(0,$totalCpu-$allocatedCpu),
        'total_memory'=>$totalMemory,'allocated_memory'=>$allocatedMemory,'available_memory'=>max(0,min($freeMemory,$totalMemory-$allocatedMemory))];
}
function nodeResourceCapacityFits(array $budget, int $cpu, int $ramMiB): bool
{
    return $cpu > 0 && $ramMiB > 0 && $ramMiB <= intdiv(PHP_INT_MAX,1048576)
        && $cpu <= $budget['available_cpu'] && $ramMiB*1048576 <= $budget['available_memory'];
}
function assertNodeResourceCapacity(array $node, callable $request, int $cpu, int $ramMiB): void
{
    if (empty($node['enforce_resource_capacity'])) return;
    $base = '/nodes/'.rawurlencode($node['node_name']);
    $status = $request('GET',$base.'/status');
    $inventories = ['qemu'=>$request('GET',$base.'/qemu'),'lxc'=>$request('GET',$base.'/lxc')];
    if (!is_array($status)) throw new RuntimeException('Не удалось проверить ресурсы ноды');
    $budget = nodeResourceCapacityBudget($status,$inventories,static fn($type,$id) => $request('GET', $base.'/'.$type.'/'.$id.'/config'));
    if (!nodeResourceCapacityFits($budget,$cpu,$ramMiB)) throw new DomainException('На выбранной ноде недостаточно свободных CPU или RAM для нового ресурса. Повторите заказ для выбора другой ноды.');
}
function nodeCapacityPolicySchema(PDO $pdo, bool $apply = false): array
{
    $query=$pdo->query("SHOW COLUMNS FROM proxmox_nodes WHERE Field='enforce_resource_capacity'");
    $exists=(bool)$query->fetch(PDO::FETCH_ASSOC);
    if (!$exists && $apply) {
        $pdo->exec('ALTER TABLE proxmox_nodes ADD COLUMN enforce_resource_capacity TINYINT(1) NOT NULL DEFAULT 0');
        return ['ready'=>true,'changed'=>true];
    }
    return ['ready'=>$exists,'changed'=>false];
}

/** Keep the fresh inventory check and remote creation in the same node critical section. */
function withNodeResourceCapacity(PDO $pdo, int $nodeId, string $nodeName, callable $request, int $cpu, int $ramMiB, callable $operation): mixed
{
    if ($nodeId < 1) throw new InvalidArgumentException('Некорректная нода');
    return withGuestOperationLocks(['placement-node:'.$nodeId], static function() use ($pdo,$nodeId,$nodeName,$request,$cpu,$ramMiB,$operation) {
        $find=$pdo->prepare('SELECT * FROM proxmox_nodes WHERE id=?');
        $find->execute([$nodeId]);
        $node=$find->fetch(PDO::FETCH_ASSOC);
        if (!$node) throw new RuntimeException('Нода больше недоступна');
        if (isset($node['setup_state']) && $node['setup_state']!=='ready') throw new DomainException('Сначала произведите настройку выбранной ноды');
        if ($node['node_name'] !== $nodeName) throw new RuntimeException('Настройки ноды изменились. Повторите заказ');
        assertNodeResourceCapacity($node,$request,$cpu,$ramMiB);
        return $operation();
    });
}
