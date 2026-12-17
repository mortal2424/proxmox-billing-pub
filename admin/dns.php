<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/node_admin_guard.php';
require_once __DIR__.'/../includes/dns_config.php';
$pdo=(new Database())->getConnection();
requireNodeAdministrator($pdo);
header('Cache-Control: private, no-store');

function dnsHtml($v){return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
$config=dnsConfig($pdo);
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        foreach (['nameservers','reverse_zones'] as $key) {
            if (!is_string($_POST[$key]??null)) throw new DomainException('Заполните форму заново.');
            $config[$key]=$_POST[$key];
        }
        $ns=dnsList($config['nameservers']);
        $reverse=dnsList($config['reverse_zones'],true);
        if (!$ns) throw new DomainException('Укажите хотя бы один сервер DNS.');
        $pdo->prepare('INSERT INTO dns_config(id,nameservers,reverse_zones) VALUES(1,?,?) ON DUPLICATE KEY UPDATE nameservers=VALUES(nameservers),reverse_zones=VALUES(reverse_zones)')
            ->execute([implode("\n",$ns),implode("\n",$reverse)]);
        $_SESSION['dns_saved']=true;
        header('Location: /admin/dns.php',true,303);
        exit;
    } catch (DomainException $e) { $error=$e->getMessage(); }
}
$zones=psRows($pdo,"SELECT s.name,s.project_id,s.state,s.changed_at,z.name location FROM project_services s JOIN proxmox_clusters z ON z.id=s.cluster_id WHERE s.kind='dns' ORDER BY s.changed_at DESC LIMIT 200");
$title='Управление DNS | HomeVlad Cloud';
require __DIR__.'/admin_header.php';
require __DIR__.'/admin_sidebar.php';
?>
<style>
.hv-dns section{background:var(--db-card-bg);color:var(--db-text);border:1px solid var(--db-border);padding:20px;border-radius:14px;margin:16px 0;overflow:auto}
.hv-dns .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(320px,100%),1fr));gap:20px;margin-bottom:16px}
.hv-dns textarea{display:block;box-sizing:border-box;resize:vertical;width:100%;color:inherit;background:var(--db-bg);border:1px solid var(--db-border);padding:14px;border-radius:10px;margin-top:10px;font:14px/1.6 monospace}
.hv-dns .bar{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
.hv-dns button{border:0;border-radius:9px;background:#326e61;color:white;padding:12px 22px;font-weight:600;cursor:pointer}
.hv-dns h2{margin:0 0 16px;font-size:18px}.hv-dns table{width:100%;border-collapse:collapse;text-align:left}.hv-dns td,.hv-dns th{padding:12px;border-bottom:1px solid var(--db-border)}.hv-dns .error{color:#bf3337}
</style>
<div class="settings-wrapper hv-dns">
<div class="settings-header"><div class="header-left"><h1>Управление DNS</h1></div></div>
<?php if(isset($error)): ?><p role="alert" class="error"><?=dnsHtml($error)?></p>
<?php elseif(!empty($_SESSION['dns_saved'])): unset($_SESSION['dns_saved']);?><p role="status">Настройки сохранены</p><?php endif ?>
<section><h2>Настройки PowerDNS</h2>
<form method="post">
<input type="hidden" name="node_csrf" value="<?=dnsHtml($_SESSION['node_csrf'])?>">
<div class="grid"><label><b>NS для новых зон</b>
<textarea required rows="5" name="nameservers" title="Первый сервер используется в SOA. По одному имени в строке" placeholder="ns1.example.org&#10;ns2.example.org"><?=dnsHtml($config['nameservers'])?></textarea></label>
<label><b>Обратные зоны для PTR</b>
<textarea rows="5" name="reverse_zones" title="Только делегированные вам зоны. Пустой список отключает PTR" placeholder="2.0.192.in-addr.arpa&#10;8.b.d.0.1.0.0.2.ip6.arpa"><?=dnsHtml($config['reverse_zones'])?></textarea></label></div>
<div class="bar"><small>Сохранение не изменяет существующие зоны PowerDNS.</small><button>Сохранить настройки</button></div></form></section>
<section><h2>Зоны проектов</h2>
<?php if(!$zones): ?>В панели пока нет зон проектов.
<?php else: ?><table><thead><tr><th>Домен</th><th>Проект</th><th>Размещение</th><th>Состояние</th><th>Изменено</th></tr></thead>
<tbody><?php foreach($zones as $z): ?><tr><td><?=dnsHtml($z['name'])?></td><td>#<?=(int)$z['project_id']?></td><td><?=dnsHtml($z['location'])?></td><td><?=dnsHtml(PS_STATES[$z['state']]??$z['state'])?></td><td><?=dnsHtml($z['changed_at'])?></td></tr><?php endforeach ?></tbody></table><?php endif ?></section></div>
<?php require __DIR__.'/admin_footer.php'; ?>
