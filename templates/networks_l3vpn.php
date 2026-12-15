<?php
if (!isset($vpnReady,$vpns,$vpnChoices)) { http_response_code(404); return; }
$vpnLabels=['pending'=>'Ожидает настройки', 'active'=>'Настроена', 'deleting'=>'Ожидает очистки'];
function pnVpnChoices(array $choices,array $endpoints=[]): void {
    $known=array_map('intval',array_column($endpoints,'node_id'));
    foreach ($choices as $node) {
        if (in_array((int)$node['id'],$known,true)) continue; ?>
        <label class="pn-vpn-node"><input type="checkbox" name="vpn_nodes[]" value="<?= (int)$node['id'] ?>">
            <span><?= pnEscape($node['zone'].' · '.$node['node_name']) ?></span></label>
    <?php }
}
?>
<section class="pn-card" aria-labelledby="pn-vpn-heading">
    <h2 id="pn-vpn-heading">Межзонные сети L3VPN</h2>
    <?php if (!$vpnReady || !$vpnConfig): ?><p class="pn-muted">Межзонные сети ещё не настроены администратором.</p><?php endif; ?>
    <?php if ($vpnReady && count(array_unique(array_column($vpnChoices,'cluster_id')))>=2): ?>
        <details class="pn-service-disclosure"><summary>Включить L3VPN между зонами</summary>
            <form method="post" class="pn-service-settings">
                <?php pnFields('vpn_create'); ?>
                <label for="vpn-name">Название</label><input id="vpn-name" name="name" maxlength="60" required>
                <label for="vpn-subnet">Подсеть /24</label><input id="vpn-subnet" name="subnet" placeholder="10.42.0.0/24" required>
                <fieldset><legend>Ноды минимум из двух зон</legend><?php pnVpnChoices($vpnChoices); ?></fieldset>
                <p class="pn-muted">Панель проверит общий VLAN и откроет тикет на настройку оборудования.</p>
                <button class="pn-button">Запросить настройку</button>
            </form>
        </details>
    <?php elseif ($vpnReady && $vpnConfig): ?>
        <p class="pn-muted">Для создания сети нужны ресурсы на подготовленных нодах минимум в двух зонах.</p>
    <?php endif; ?>
    <?php foreach ($vpns as $vpn): $endpoints=$vpnEndpoints[$vpn['id']]; ?>
        <article class="pn-card">
            <header class="pn-heading"><div><h3><?= pnEscape($vpn['name']) ?></h3><p>VLAN <?= (int)$vpn['vlan'] ?> · <?= pnEscape($vpn['subnet']) ?></p></div>
                <span class="pn-badge"><?= pnEscape($vpnLabels[$vpn['state']]??$vpn['state']) ?></span></header>
            <ul><?php foreach ($endpoints as $endpoint): ?>
                <li><?= isset($nodes[$endpoint['node_id']]) ? pnEscape($endpoint['zone_name'].' · '.$endpoint['node_name']) : 'Нода без ваших ресурсов' ?>
                    · <?= $endpoint['state']==='ready'?'готова':($endpoint['state']==='attention'?'требует проверки':($endpoint['state']==='removed'?'очищена':'ожидает настройки')) ?></li>
            <?php endforeach; ?></ul>
            <?php if ($vpn['ticket_id']): ?><a href="/templates/support.php?ticket_id=<?= (int)$vpn['ticket_id'] ?>">Тикет #<?= (int)$vpn['ticket_id'] ?></a><?php endif; ?>
            <?php if ($vpn['state']!=='deleting'): ?>
                <?php if (array_diff_key($vpnChoices,array_flip(array_map('intval',array_column($endpoints,'node_id'))))): ?>
                <details class="pn-service-disclosure"><summary>Добавить ноды</summary><form method="post" class="pn-service-settings">
                    <?php pnFields('vpn_expand'); ?><input type="hidden" name="vpn_id" value="<?= (int)$vpn['id'] ?>">
                    <fieldset><legend>Новые ноды для этого VLAN</legend><?php pnVpnChoices($vpnChoices,$endpoints); ?></fieldset>
                    <button class="pn-button">Запросить расширение</button>
                </form></details>
                <?php endif; ?>
                <form method="post" data-confirm="Запросить удаление межзонной сети? Отключите от её сегментов все ресурсы.">
                    <?php pnFields('vpn_delete'); ?><input type="hidden" name="vpn_id" value="<?= (int)$vpn['id'] ?>">
                    <button class="pn-button pn-danger">Запросить удаление</button>
                </form>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
</section>
