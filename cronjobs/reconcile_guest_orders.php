<?php
require_once __DIR__ . '/../includes/cli_only.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/ProxmoxApiClient.php';
require_once __DIR__ . '/../includes/guest_order_requests.php';

if ($argc !== 1) { fwrite(STDERR, "Usage: php cronjobs/reconcile_guest_orders.php\n"); exit(2); }
$directory = (getenv('PROXMOX_GUEST_LOCK_DIR') ?: __DIR__ . '/../backups/guest-locks') . '/orders';
$unresolved = 0;
foreach (glob($directory . '/*.json') ?: [] as $path) {
    try {
        $state = readGuestOrderRequest($path);
        if (!$state || !in_array($state['state'], ['pending', 'uncertain'], true)) continue;
        withGuestOperationLocks(['order-request:' . $state['user_id'] . ':' . $state['request']], function () use ($path, &$unresolved): void {
            $state = readGuestOrderRequest($path);
            if (!in_array($state['state'], ['pending', 'uncertain'], true)) return;
            $result = recoverGuestOrder((new Database())->getConnection(), $state);
            if ($result !== null) {
                $state['state'] = 'completed';
                $state['result'] = $result;
                $state['updated_at'] = time();
                writeGuestOrderRequest($path, $state);
                echo 'Recovered order ' . $state['request'] . PHP_EOL;
            } elseif (!isset($state['remote'])) {
                $state['state'] = 'failed';
                $state['updated_at'] = time();
                writeGuestOrderRequest($path, $state);
                echo 'Order can be retried ' . $state['request'] . PHP_EOL;
            } else {
                $unresolved++;
                echo json_encode(['request'=>$state['request'], 'user_id'=>$state['user_id'], 'remote'=>$state['remote'], 'state'=>'requires_review'], JSON_THROW_ON_ERROR) . PHP_EOL;
            }
        });
    } catch (Throwable $error) {
        $unresolved++;
        fwrite(STDERR, 'Order reconciliation failed: ' . $error->getMessage() . PHP_EOL);
    }
}
exit($unresolved > 0 ? 1 : 0);
