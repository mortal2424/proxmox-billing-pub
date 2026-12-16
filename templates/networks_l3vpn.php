<?php
if (!isset($vpnReady,$vpns,$vpnChoices)) { http_response_code(404); return; }
$vpnLabels=['pending'=>'Требуется настройка нод', 'provisioned'=>'Ожидает подтверждения связности', 'active'=>'Активна · связность подтверждена', 'deleting'=>'Ожидает очистки'];
$renderVpnChoices=static function(array $choices,array $endpoints=[]): void {
    $known=array_map('intval',array_column($endpoints,'node_id'));
    foreach ($choices as $node) {
        if (in_array((int)$node['id'],$known,true)) continue; ?>
        <label class="pn-vpn-node"><input type="checkbox" name="vpn_nodes[]" value="<?= (int)$node['id'] ?>">
            <span><?= pnEscape($node['zone'].' · '.$node['node_name']) ?></span></label>
    <?php }
};
?>
<section class="pn-card" aria-labelledby="pn-vpn-heading">
    <h2 id="pn-vpn-heading">Межзонные сети L3VPN</h2>
    <?php $jobs=vpnJobList($pdo,$userId); if ($jobs): ?>
    <div id="vpn-jobs" role="status" style="scroll-margin-top:90px">
        <?php foreach ($jobs as $job): ?>
        <p data-job="<?= $job['id'] ?>" data-busy="<?= (int)$job['busy'] ?>">
            <strong>№<?= $job['id'] ?> · <?= pnEscape($job['name']) ?></strong>
            <span><?= pnEscape($job['status']) ?></span>
            <?php if ($job['ticket']): ?><a href="/templates/support.php?ticket_id=<?= $job['ticket'] ?>">Тикет №<?= $job['ticket'] ?></a><?php endif; ?>
        </p>
        <?php endforeach; ?>
    </div>
    <script src="/js/vpn-jobs.js?v=1" defer></script>
    <?php endif; ?>
    <?php $canRequestVpn=$vpnReady && count($vpnChoices)>=2; ?>
    <details class="pn-service-disclosure pn-vpn-create">
        <summary><i class="fas fa-plus" aria-hidden="true"></i><span>Создать VLAN-сеть между нодами</span></summary>
        <form method="post" class="pn-service-settings" data-vpn-create>
            <?php pnFields('vpn_create'); ?>
            <label for="vpn-name">Название</label><input id="vpn-name" name="name" maxlength="60" required>
            <label for="vpn-subnet">Подсеть /24</label><input id="vpn-subnet" name="subnet" placeholder="10.42.0.0/24" required>
            <fieldset>
                <legend>Минимум две ноды одной или разных зон</legend>
                <?php if (!$nodes): ?><p class="pn-muted">На доступных нодах пока нет ваших ресурсов.</p><?php endif; ?>
                <?php foreach ($nodes as $node): $eligible=isset($vpnChoices[$node['id']]); ?>
                    <label class="pn-vpn-node">
                        <input type="checkbox" name="vpn_nodes[]" value="<?= (int)$node['id'] ?>"
                               data-zone="<?= (int)$node['cluster_id'] ?>"<?= $eligible?'':' disabled' ?>>
                        <span><?= pnEscape($node['zone'].' · '.$node['node_name']) ?>
                            <?php if (!$eligible): ?><small>Администратор не выбрал внешний мост или нода не подготовлена</small><?php endif; ?></span>
                    </label>
                <?php endforeach; ?>
            </fieldset>
            <?php if (!$vpnReady || !$vpnConfig): ?>
                <p class="pn-muted" id="vpn-request-help">Администратору нужно выбрать внешний vmbr-мост в настройках нод. После настройки здесь можно создать сеть.</p>
            <?php elseif (!$canRequestVpn): ?>
                <p class="pn-muted" id="vpn-request-help">Нужны свои ресурсы минимум на двух подготовленных нодах одной или разных зон.</p>
            <?php else: ?>
                <p class="pn-muted" id="vpn-request-help">Панель выберет первый общий свободный VLAN (кроме VLAN 1), создаст его на выбранных нодах и откроет тикет для соединения на внешнем оборудовании.</p>
            <?php endif; ?>
            <button class="pn-button" aria-describedby="vpn-request-help"<?= $canRequestVpn?'':' disabled' ?>>Создать VLAN и открыть тикет</button>
        </form>
    </details>
    <?php foreach ($vpns as $vpn): $endpoints=$vpnEndpoints[$vpn['id']]; ?>
        <article class="pn-card">
            <header class="pn-heading"><div><h3><?= pnEscape($vpn['name']) ?></h3><p>VLAN <?= (int)$vpn['vlan'] ?> · <?= pnEscape($vpn['subnet']) ?></p></div>
                <span class="pn-badge"><?= pnEscape($vpnLabels[$vpn['state']]??$vpn['state']) ?></span></header>
            <?php if($vpn['state']==='provisioned'): ?><p class="pn-muted">VLAN создан на нодах. Администратор должен соединить внешнюю трассу и подтвердить связность по тикету. После подтверждения станет доступно подключение ВМ.</p><?php endif; ?>
            <ul><?php foreach ($endpoints as $endpoint): ?>
                <li><?= isset($nodes[$endpoint['node_id']]) ? pnEscape($endpoint['zone_name'].' · '.$endpoint['node_name']) : 'Нода без ваших ресурсов' ?>
                    · <?= $endpoint['state']==='ready'?'готова':($endpoint['state']==='attention'?'требует проверки':($endpoint['state']==='removed'?'очищена':'ожидает настройки')) ?></li>
            <?php endforeach; ?></ul>
            <?php if ($vpn['ticket_id']): ?><a href="/templates/support.php?ticket_id=<?= (int)$vpn['ticket_id'] ?>">Тикет #<?= (int)$vpn['ticket_id'] ?></a><?php endif; ?>
            <?php if ($vpn['state']!=='deleting'): ?>
                <?php if (array_diff_key($vpnChoices,array_flip(array_map('intval',array_column($endpoints,'node_id'))))): ?>
                <details class="pn-service-disclosure"><summary>Добавить ноды</summary><form method="post" class="pn-service-settings">
                    <?php pnFields('vpn_expand'); ?><input type="hidden" name="vpn_id" value="<?= (int)$vpn['id'] ?>">
                    <fieldset><legend>Новые ноды для этого VLAN</legend><?php $renderVpnChoices($vpnChoices,$endpoints); ?></fieldset>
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
