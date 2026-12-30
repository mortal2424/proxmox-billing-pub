<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/node_admin_guard.php';
require_once __DIR__.'/../includes/dns_config.php';
$pdo=(new Database())->getConnection();
requireNodeAdministrator($pdo);
require_once __DIR__.'/../includes/reverse_dns_monitor.php';
header('Cache-Control: private, no-store');

function dnsHtml($v){return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
$config=dnsConfig($pdo);
function reverseRows(array $config): void
{
    $ns=dnsList($config['nameservers']);
    $zones=dnsList($config['reverse_zones'],true);
    $results=hvReverseCache($ns);
    $request=(int)@filemtime(HV_RDNS_REFRESH);
    if(!$zones){echo '<p>Обратные зоны не указаны.</p>';return;}
    $labels=['parent'=>'Родительская зона','Google'=>'Google DNS','Cloudflare'=>'Cloudflare'];
    $states=['ok'=>'Совпадает','bad'=>'Не совпадает','unknown'=>'Нет данных'];
    foreach($zones as $zone){
        [$prefix,$public]=hvReversePrefix($zone);
        $entry=$results[$zone]??[];
        $at=$entry['at']??0;
        $checks=$entry['checks']??[];
        $parent=$checks['parent'][0]??'unknown';
        $status=match(true){
            !$public=>['local','Локальная зона'],
            !$ns=>['unknown','Задайте NS панели'],
            !$at=>['unknown','Ожидает проверки'],
            time()-$at>1800=>['unknown','Данные устарели'],
            $parent==='bad'=>['bad','Не делегирована на NS панели'],
            $parent!=='ok'=>['unknown','Делегирование не подтверждено'],
            ($checks['Google'][0]??'')!=='ok'||($checks['Cloudflare'][0]??'')!=='ok'=>['unknown','Делегирована · проверьте ответы'],
            default=>['ok','Делегирована']
        }; ?>
        <div class="rv-line">
        <div><strong><?=dnsHtml($prefix)?></strong><small><?=dnsHtml($zone)?></small></div>
        <div><b data-rv="<?=$status[0]?>"><?=$status[1]?></b>
        <?php if($public && $at):?><small><?=gmdate('d.m.Y H:i:s',$at)?> UTC</small><?php endif ?>
        <?php if($public && $request && $request>=$at):?><small>Проверка в очереди</small><?php endif ?></div>
        <?php if(!$public):?><div class="rv-local">Для частных адресов публичное делегирование не требуется.</div>
        <?php else:foreach($labels as $key=>$label):[$code,$text]=$checks[$key]??['unknown','—'];?>
        <div><small><?=$label?></small><b data-rv="<?=$code?>"><?=$key==='parent'?(['ok'=>'NS совпадают','bad'=>'NS отличаются','unknown'=>'Нет данных'][$code]):$states[$code]?></b>
        <small><?=dnsHtml(preg_replace('/^NS (совпадают|отличаются) · /u','',$text))?></small></div>
        <?php endforeach;endif ?></div>
    <?php }
}
if($_SERVER['REQUEST_METHOD']==='GET' && isset($_GET['reverse_status'])){
    header('Content-Type: text/html; charset=utf-8');
    header('X-Reverse-Status: 1');
    reverseRows($config);
    exit;
}
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['refresh_reverse'])){
    if(time()-(int)@filemtime(HV_RDNS_REFRESH)>=60 && !touch(HV_RDNS_REFRESH)){
        http_response_code(500);exit('Не удалось поставить проверку в очередь.');
    }
    header('Location: /admin/dns.php#reverse-monitor',true,303);
    exit;
}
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
.hv-dns .rv-line{display:grid;grid-template-columns:1.25fr 1.1fr repeat(3,1fr);gap:16px;padding:15px 0;border-top:1px solid var(--db-border);align-items:center;overflow-wrap:anywhere;font-size:13px}
.rv-line small{display:block;font-size:12px;line-height:1.5;margin:3px 0}
.rv-local{grid-column:3/-1}
.rv-line [data-rv]::before{content:'';display:inline-block;width:9px;height:9px;border-radius:50%;background:#d99824;margin-right:6px}
.rv-line [data-rv=ok]::before{background:#32ac82}
.rv-line [data-rv=bad]::before{background:#e5635d}
.rv-line [data-rv=local]::before{background:#8595a9}
#reverse-monitor{scroll-margin-top:85px}
#reverse-monitor .bar{margin-bottom:14px}
#reverse-monitor h2{margin-bottom:5px}
@media(max-width:1250px){.hv-dns .rv-line{grid-template-columns:repeat(3,1fr)}.rv-line>div:first-child{grid-column:span 2}.rv-local{grid-column:1/-1}}
@media(max-width:680px){.hv-dns .rv-line{grid-template-columns:1fr;gap:6px}.rv-line>div:first-child{grid-column:auto}}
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
<section id="reverse-monitor">
<div class="bar"><div><h2>Делегирование обратных зон</h2>
<small>Автопроверка каждые 15 минут · NS панели · <?=dnsHtml(implode(', ',dnsList(dnsConfig($pdo)['nameservers'])))?></small></div>
<form method="post"><input type="hidden" name="node_csrf" value="<?=dnsHtml($_SESSION['node_csrf'])?>">
<button name="refresh_reverse" value="1" title="Запустить при следующем проходе планировщика"><i class="fas fa-sync"></i> Проверить сейчас</button></form></div>
<div id="reverse-results"><?php reverseRows(dnsConfig($pdo)) ?></div>
<small id="rv-error" role="status"></small>
</section>
<script>
(() => {
    const target=document.getElementById('reverse-results');
    const error=document.getElementById('rv-error');
    async function update(){
        if(document.hidden) return;
        try{
            const res=await fetch('/admin/dns.php?reverse_status=1',{cache:'no-store',signal:AbortSignal.timeout(8000)});
            if(!res.ok || res.headers.get('X-Reverse-Status')!=='1')throw new Error();
            const html=await res.text();
            if(!target.contains(window.getSelection()?.anchorNode))target.innerHTML=html;
            error.textContent='';
        }catch{error.textContent='Не удалось обновить статусы. Повторим через 15 секунд.';}
    }
    setInterval(update,15000);
    document.addEventListener('visibilitychange',update);
})();
</script>
<section><h2>Зоны проектов</h2>
<?php if(!$zones): ?>В панели пока нет зон проектов.
<?php else: ?><table><thead><tr><th>Домен</th><th>Проект</th><th>Размещение</th><th>Состояние</th><th>Изменено</th></tr></thead>
<tbody><?php foreach($zones as $z): ?><tr><td><?=dnsHtml($z['name'])?></td><td>#<?=(int)$z['project_id']?></td><td><?=dnsHtml($z['location'])?></td><td><?=dnsHtml(PS_STATES[$z['state']]??$z['state'])?></td><td><?=dnsHtml($z['changed_at'])?></td></tr><?php endforeach ?></tbody></table><?php endif ?></section></div>
<?php require __DIR__.'/admin_footer.php'; ?>
