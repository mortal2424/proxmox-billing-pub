<?php
require_once __DIR__ . '/guest_operation_lock.php';

function guestOrderRequestPath(int $userId, string $request): string
{
    if (!preg_match('/^[a-f0-9]{32}$/D', $request)) throw new InvalidArgumentException('Некорректный идентификатор заказа');
    $root = getenv('PROXMOX_GUEST_LOCK_DIR') ?: __DIR__ . '/../backups/guest-locks';
    $directory = $root . '/orders';
    if (is_link($root) || is_link($directory) || (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory))) {
        throw new RuntimeException('Журнал заказов недоступен');
    }
    return $directory . '/' . hash('sha256', $userId . ':' . $request) . '.json';
}

function readGuestOrderRequest(string $path): ?array
{
    if (is_link($path)) throw new RuntimeException('Недопустимый путь журнала заказа');
    if (!is_file($path)) return null;
    $raw = file_get_contents($path, false, null, 0, 65537);
    if ($raw === false || strlen($raw) > 65536) throw new RuntimeException('Не удалось прочитать журнал заказа');
    return json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
}

function writeGuestOrderRequest(string $path, array $state): void
{
    if (is_link($path)) throw new RuntimeException('Недопустимый путь журнала заказа');
    $temporary = tempnam(dirname($path), '.order-');
    if ($temporary === false) throw new RuntimeException('Не удалось сохранить журнал заказа');
    try {
        $body = json_encode($state + ['updated_at'=>time()], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        if (!chmod($temporary, 0600) || file_put_contents($temporary, $body) !== strlen($body) || !rename($temporary, $path)) {
            throw new RuntimeException('Не удалось сохранить журнал заказа');
        }
    } finally {
        if (is_file($temporary)) unlink($temporary);
    }
}

function checkpointGuestOrder(array $params, int $nodeId, int $vmid, string $type, string $marker): void
{
    if (empty($params['order_request'])) return;
    $path = guestOrderRequestPath((int)$params['user_id'], $params['order_request']);
    $state = readGuestOrderRequest($path);
    if (!$state || $state['state'] !== 'pending') throw new RuntimeException('Журнал заказа не готов');
    $state['remote'] = ['node_id'=>$nodeId, 'vmid'=>$vmid, 'type'=>$type, 'marker'=>$marker];
    $state['updated_at'] = time();
    writeGuestOrderRequest($path, $state);
}

function recoverGuestOrder(PDO $pdo, array $state): ?array
{
    $remote = $state['remote'] ?? null;
    if (!$remote) return null;
    $find = $pdo->prepare("SELECT * FROM vms WHERE node_id=? AND vm_id=? AND vm_type=? AND user_id=? AND status<>'deleted'");
    $find->execute([$remote['node_id'], $remote['vmid'], $remote['type'], $state['user_id']]);
    $rows = $find->fetchAll(PDO::FETCH_ASSOC);
    if (count($rows) !== 1) return null;
    $guest = $rows[0];
    $find = $pdo->prepare('SELECT * FROM proxmox_nodes WHERE id=?');
    $find->execute([$remote['node_id']]);
    $node = $find->fetch(PDO::FETCH_ASSOC);
    if (!$node) return null;
    $config = (new ProxmoxApiClient($node))->request('GET', '/nodes/' . rawurlencode($node['node_name']) . '/' . $remote['type'] . '/' . $remote['vmid'] . '/config');
    if (trim((string)($config['description'] ?? '')) !== $remote['marker']) return null;
    if (!empty($guest['is_custom'])) {
        $hasGuestId = $pdo->query("SHOW COLUMNS FROM vm_billing LIKE 'guest_id'")->fetch() !== false;
        $find = $pdo->prepare('SELECT COUNT(*) FROM vm_billing WHERE ' . ($hasGuestId ? 'guest_id' : 'vm_id') . '=? AND user_id=?');
        $find->execute([$hasGuestId ? $guest['id'] : $guest['vm_id'], $state['user_id']]);
        if ((int)$find->fetchColumn() !== 1) return null;
    }
    return [['guest_id'=>(int)$guest['id'], 'vmid'=>(int)$guest['vm_id'], 'hostname'=>$guest['hostname'],
        'warning'=>'Восстановлен результат ранее отправленного заказа. Проверьте состояние ресурса перед запуском.'],
        ['id'=>(int)$node['id'], 'node_name'=>$node['node_name']]];
}

function withGuestOrderRequest(int $userId, array $input, callable $create): array
{
    $request = $input['order_request'] ?? null;
    if ($request === null) return $create($input); // Compatibility with older mobile clients.
    if (!is_string($request)) throw new InvalidArgumentException('Некорректный идентификатор заказа');
    return withGuestOperationLocks(['order-request:' . $userId . ':' . $request], function () use ($userId, $request, $input, $create): array {
        $path = guestOrderRequestPath($userId, $request);
        $state = readGuestOrderRequest($path);
        $parameters = array_intersect_key($input, array_flip(['vm_type','zone_id','hostname','network_pool','storage_pool','tariff_id','install_method','cloud_image','cloud_firmware','iso','template','is_custom','custom_cpu','custom_ram','custom_disk','os_type','os_version']));
        // Preserve fingerprints of pre-feature requests that had no private network field.
        if (!empty($input['private_network_id'])) $parameters['private_network_id']=(int)$input['private_network_id'];
        if (($input['access_method']??'password')==='ssh') {
            $parameters['access_method']='ssh';
            $parameters['ssh_key_ids']=$input['ssh_key_ids']??[];
        }
        if (isset($GLOBALS['hv_project_scope'])) {
            $parameters['project_id']=projectId();
            $parameters['actor']=(int)$_SESSION['user']['id'];
        }
        ksort($parameters);
        $fingerprint = hash('sha256', json_encode($parameters, JSON_THROW_ON_ERROR));
        if ($state && $state['state'] !== 'failed' && (isset($state['remote']) || $state['state'] === 'completed')) {
            if (!hash_equals($state['fingerprint'], $fingerprint)) throw new DomainException('Этот запрос уже отправлен с другими параметрами. Откройте новую форму заказа');
            if ($state['state'] === 'completed') return $state['result'];
            $result = recoverGuestOrder((new Database())->getConnection(), $state);
            if ($result !== null) {
                $state['state'] = 'completed';
                $state['result'] = $result;
                $state['updated_at'] = time();
                writeGuestOrderRequest($path, $state);
                return $result;
            }
            throw new RuntimeException('Заказ ' . $request . ' требует сверки с Proxmox. Обратитесь в поддержку, чтобы завершить восстановление', 19001);
        }
        $state = ['state'=>'pending', 'user_id'=>$userId, 'request'=>$request, 'fingerprint'=>$fingerprint, 'created_at'=>time()];
        writeGuestOrderRequest($path, $state);
        try {
            $result = $create($input);
            $state = readGuestOrderRequest($path);
            $state['state'] = 'completed';
            // Persist only public node identity, never its credentials.
            $state['result'] = [$result[0], ['id'=>$result[1]['id'], 'node_name'=>$result[1]['node_name']]];
            $state['updated_at'] = time();
            writeGuestOrderRequest($path, $state);
            return $result;
        } catch (Throwable $error) {
            $state = readGuestOrderRequest($path);
            $state['state'] = isset($state['remote']) ? 'uncertain' : 'failed';
            $state['updated_at'] = time();
            writeGuestOrderRequest($path, $state);
            throw $error;
        }
    });
}
