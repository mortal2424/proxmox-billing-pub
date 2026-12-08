<?php
require_once __DIR__ . '/ProxmoxApiClient.php';

function nodeHealthTransportState(string $endpoint): string
{
    // Distinguish an unreachable API port from a reachable port with TLS or protocol problems.
    $socket = @stream_socket_client('tcp://' . $endpoint, $errno, $message, 3);
    if (!$socket) return 'offline';
    fclose($socket);
    return 'unknown';
}

function probeNodeHealth(array $node): string
{
    $host = (string) ($node['hostname'] ?? '');
    $port = (int) (($node['api_port'] ?? 0) ?: 8006);
    if ((!filter_var($host, FILTER_VALIDATE_IP) && !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME))
        || $port < 1 || $port > 65535) {
        return 'unknown';
    }
    $endpoint = (str_contains($host, ':') ? '[' . $host . ']' : $host) . ':' . $port;
    if (str_contains((string) $node['username'], '!')) {
        try {
            $node['api_port'] = $port;
            (new ProxmoxApiClient($node, 5))->request('GET', '/nodes/' . rawurlencode($node['node_name']) . '/status');
            return 'online';
        } catch (ProxmoxConnectionException) {
            return nodeHealthTransportState($endpoint);
        } catch (RuntimeException $error) {
            // An authentication or configuration error does not establish that the node is down.
            return in_array($error->getCode(), [502, 503, 504], true) ? 'offline' : 'unknown';
        } catch (Throwable) {
            return 'unknown';
        }
    }

    $http_response_header = [];
    try {
        $context = stream_context_create([
            'ssl' => proxmoxTlsOptions($host, $port),
            'http' => ['timeout' => 5, 'follow_location' => 0, 'ignore_errors' => true,
                'header' => "Connection: close\r\n"],
        ]);
        $body = @file_get_contents("https://$endpoint/api2/json/version", false, $context, 0, 4096);
        if ($body === false) return nodeHealthTransportState($endpoint);
        $code = 0;
        foreach ($http_response_header as $header) {
            if (preg_match('~^HTTP/\S+ (\d{3})~', $header, $match)) $code = (int) $match[1];
        }
        return in_array($code, [200, 401, 403], true) ? 'online' : 'unknown';
    } catch (Throwable) {
        return 'unknown';
    }
}

function saveNodeHealthCheck(PDO $pdo, array $node, string $status): void
{
    $query = $pdo->prepare('UPDATE proxmox_nodes SET status=?, last_check=NOW()
        WHERE id=? AND cluster_id <=> ? AND is_active=? AND hostname=? AND api_port <=> ?
            AND node_name=? AND username <=> ? AND password <=> ?');
    $query->execute([$status, $node['id'], $node['cluster_id'], $node['is_active'], $node['hostname'],
        $node['api_port'], $node['node_name'], $node['username'], $node['password']]);
}
