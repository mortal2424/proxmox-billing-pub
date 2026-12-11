<?php
require __DIR__ . '/../includes/guest_order_requests.php';

function orderCheck(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

// Only a fixture API is used. No Proxmox connection is opened.
final class ProxmoxApiClient
{
    public static string $marker = 'fixture-marker';
    public function __construct(array $node) {}
    public function request(string $method, string $path): array { return ['description'=>self::$marker]; }
}
final class Database
{
    public static PDO $fixture;
    public function getConnection(): PDO { return self::$fixture; }
}

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
Database::$fixture = $pdo;
$pdo->exec('CREATE TABLE vms(id INT, node_id INT, vm_id INT, vm_type TEXT, user_id INT, status TEXT, hostname TEXT, is_custom INT)');
$pdo->exec('CREATE TABLE proxmox_nodes(id INT, node_name TEXT)');
$pdo->exec("INSERT INTO proxmox_nodes VALUES(1,'fixture'),(2,'fixture2')");
$pdo->exec("INSERT INTO vms VALUES(10,1,120,'qemu',7,'stopped','first',0),(11,2,120,'qemu',7,'stopped','other-node',0)");
$state = ['user_id'=>7, 'remote'=>['node_id'=>1, 'vmid'=>120, 'type'=>'qemu', 'marker'=>'fixture-marker']];
$recovered = recoverGuestOrder($pdo, $state);
orderCheck($recovered[0]['guest_id'] === 10, 'Recovery crossed node boundary');
$state['user_id'] = 8;
orderCheck(recoverGuestOrder($pdo, $state) === null, 'Recovery crossed owner boundary');
$state['user_id'] = 7;
ProxmoxApiClient::$marker = 'different-marker';
orderCheck(recoverGuestOrder($pdo, $state) === null, 'Recovery accepted a different guest');
$path = tempnam(sys_get_temp_dir(), 'homevlad-order-test-');
try {
    writeGuestOrderRequest($path, ['state'=>'uncertain','remote'=>$state['remote']]);
    orderCheck(readGuestOrderRequest($path)['state'] === 'uncertain', 'Journal lost state');
    file_put_contents($path, '{truncated');
    try { readGuestOrderRequest($path); throw new RuntimeException('Accepted damaged journal'); }
    catch (JsonException) {}
} finally { unlink($path); }

if (PHP_OS_FAMILY !== 'Windows') {
    $directory = sys_get_temp_dir() . '/homevlad-order-' . bin2hex(random_bytes(8));
    mkdir($directory, 0700);
    putenv('PROXMOX_GUEST_LOCK_DIR=' . $directory);
    try {
        $calls = 0;
        $create = function () use (&$calls): array { $calls++; return [['guest_id'=>10,'vmid'=>120], ['id'=>1,'node_name'=>'fixture','password'=>'secret']]; };
        $input = ['order_request'=>str_repeat('a',32),'vm_type'=>'qemu','hostname'=>'first'];
        withGuestOrderRequest(7, $input, $create);
        withGuestOrderRequest(7, $input, $create);
        orderCheck($calls === 1, 'Retry created another guest');
        $journal = readGuestOrderRequest(guestOrderRequestPath(7, $input['order_request']));
        orderCheck(!str_contains(json_encode($journal), 'secret'), 'Journal persisted node credentials');
        try { withGuestOrderRequest(7, array_replace($input, ['hostname'=>'changed']), $create); throw new RuntimeException('Accepted changed order'); }
        catch (DomainException) {}
        orderCheck($calls === 1, 'Changed retry reached creation');
        ProxmoxApiClient::$marker = 'fixture-marker';
        $uncertain = ['order_request'=>str_repeat('b',32),'vm_type'=>'qemu','hostname'=>'first'];
        try {
            withGuestOrderRequest(7, $uncertain, function (array $parameters): array {
                checkpointGuestOrder($parameters + ['user_id'=>7], 1, 120, 'qemu', 'fixture-marker');
                throw new RuntimeException('Fixture lost response after database commit');
            });
        } catch (RuntimeException) {}
        $recovered = withGuestOrderRequest(7, $uncertain, $create);
        orderCheck($recovered[0]['guest_id'] === 10 && $calls === 1, 'Uncertain commit repeated remote creation');
    } finally {
        foreach (glob($directory . '/orders/*') ?: [] as $file) unlink($file);
        foreach (glob($directory . '/*.lock') ?: [] as $file) unlink($file);
        rmdir($directory . '/orders');
        rmdir($directory);
    }
} else {
    echo "SKIP POSIX flock/0700 integration on Windows; executed in Linux CI\n";
}
echo "PASS order journal, ownership, node isolation and provisioning marker recovery\n";
