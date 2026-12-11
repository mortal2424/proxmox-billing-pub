<?php
require __DIR__ . '/../includes/node_health.php';

function healthCheck(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$socket = stream_socket_server('tcp://127.0.0.1:0', $code, $error);
if (!$socket) throw new RuntimeException($error);
$address = stream_socket_get_name($socket, false);
healthCheck(nodeHealthTransportState($address) === 'unknown', 'Reachable TCP port must not be reported offline');
fclose($socket);
healthCheck(nodeHealthTransportState($address) === 'offline', 'Closed API port must be offline');
$port = (int)substr(strrchr($address, ':'), 1);
healthCheck(probeNodeHealth(['hostname'=>'127.0.0.1', 'api_port'=>$port, 'username'=>'fixture@pam']) === 'offline', 'Scheduled password probe lost offline state');
healthCheck(probeNodeHealth(['hostname'=>'invalid/host', 'api_port'=>8006]) === 'unknown', 'Invalid configuration must remain unknown');
echo "PASS reachable, unreachable and invalid node health states\n";
