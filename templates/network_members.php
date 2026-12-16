<?php if (!isset($connected,$network,$isReady)) exit; ?>
<?php foreach ($connected as $m): ?><div class="pn-member"><div><strong><?= pnEscape($m['hostname']??'Ресурс удалён из панели') ?></strong><small><?= pnEscape($m['slot'].($m['slot']==='net0'?' · основной':'')) ?> · <?= pnEscape($m['mac']) ?><?= $m['state']==='ready'?'':' · требуется проверка подключения' ?></small></div><?php if ($m['hostname']!==null && $isReady && ($m['slot']!=='net0' || $m['vm_type']==='qemu')): ?>
<div class="pn-member-actions">
<?php if ($ipReady && $vpn && $vpn['state']==='active' && $m['vm_type']==='qemu' && $m['state']==='ready'): ?>
<form method="post" data-vpn-ip id="vpn-member-<?= (int)$network['id'] ?>-<?= (int)$m['vm_record_id'] ?>">
    <?php pnFields('configure_ip',(int)$network['id']); ?>
    <input type="hidden" name="vm_id" value="<?= (int)$m['vm_record_id'] ?>">
    <small role="status">Проверяем IPv4…</small>
    <button class="pn-button" hidden title="Назначить свободный IPv4 с маской /24 без шлюза"><i class="fas fa-network-wired" aria-hidden="true"></i> Настроить IP</button>
</form>
<?php endif ?>
<form method="post" data-confirm="Отключить интерфейс <?= pnEscape($m['slot']) ?>? Если это последняя сеть, доступ по SSH и RDP пропадёт. Останется доступ через консоль."><?php pnFields('detach',(int)$network['id']); ?><input type="hidden" name="vm_id" value="<?= (int)$m['vm_record_id'] ?>"><button class="pn-button pn-secondary" <?= !in_array($m['status'],['running','stopped'],true)?'disabled':'' ?>>Отключить</button></form></div><?php endif; ?></div><?php endforeach; ?>