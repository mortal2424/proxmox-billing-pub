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
<section class="net-vpns" aria-labelledby="pn-vpn-heading">
    <h2 id="pn-vpn-heading">Межзонные сети L3VPN</h2>
    <?php $jobs=vpnJobList($pdo,$userId); if ($jobs): ?>
    <details class="net-jobs" <?= array_filter(array_column($jobs,'busy'))?'open':'' ?>><summary>Заявки на настройку · <?= count($jobs) ?></summary>
    <div id="vpn-jobs" role="status" style="scroll-margin-top:90px">
        <?php foreach ($jobs as $job): ?>
        <p data-job="<?= $job['id'] ?>" data-busy="<?= (int)$job['busy'] ?>">
            <strong>№<?= $job['id'] ?> · <?= pnEscape($job['name']) ?></strong>
            <span><?= pnEscape($job['status']) ?></span>
            <?php if ($job['ticket']): ?><a href="/templates/support.php?ticket_id=<?= $job['ticket'] ?>">Тикет №<?= $job['ticket'] ?></a><?php endif; ?>
        </p>
        <?php endforeach; ?>
    </div>
    </details>
    <script src="/js/vpn-jobs.js?v=1" defer></script>
    <?php endif; ?>
    <?php if (!$vpns): ?><p class="pn-muted">Межзонных сетей пока нет.</p><?php endif ?>
    <?php foreach ($vpns as $vpn): $endpoints=$vpnEndpoints[$vpn['id']]; ?>
        <article class="pn-card" data-vpn-card="<?= (int)$vpn['id'] ?>">

            <?php
            $totalMembers=0; $availableGuests=[]; $activeSegments=[];
            $canEdit=$vpn['state']==='active' && !array_diff(array_column($endpoints,'state'),['ready']);
            $newChoices=array_diff_key($vpnChoices,array_flip(array_column($endpoints,'node_id')));
            foreach ($endpoints as $ep) {
                $segment=(int)$ep['network_id'];
                $totalMembers+=count($members[$segment]??[]);
                if ($ep['state']==='ready' && isset($networkIndex[$segment]) && $networkIndex[$segment]['state']==='ready') {
                    $activeSegments[(int)$ep['node_id']]=$ep;
                }
            }
            foreach ($vms as $guest) {
                $ep=$activeSegments[$guest['node_id']]??null;
                if ($ep && !in_array($guest['id'],array_column($members[$ep['network_id']]??[],'vm_record_id'))) $availableGuests[]=$guest;
            }
            ?>
            <details class="net-item" id="vpn-<?= (int)$vpn['id'] ?>">
            <summary><i class="fas fa-network-wired"></i><strong><?= pnEscape($vpn['name']) ?></strong>
                <span>VLAN <?= (int)$vpn['vlan'] ?></span><span><?= pnEscape($vpn['subnet']) ?></span>
                <span class="net-tag <?= $vpn['state']==='active'?'net-on':'pn-warning' ?>"><?= $vpn['state']==='active'?'● Активна':pnEscape($vpnLabels[$vpn['state']]??$vpn['state']) ?></span>
                <span>Нод · <?= count($endpoints) ?></span><span>Ресурсов · <?= $totalMembers ?></span>
            </summary>
            <div class="net-inner">
            <?php if (!empty($focusView) && in_array($vpn['state'], ['provisioned','active'], true)): ?>
            <ol class="focus-progress">
                <li>✓ Заявка принята</li>
                <li>✓ VLAN создан на нодах</li>
                <li><?= $vpn['state']==='active' ? '✓ Можно подключать ВМ' : 'Ожидаем подтверждения связности' ?></li>
            </ol>
            <?php endif ?>
            <?php if($vpn['state']==='provisioned'): ?><p class="pn-muted">VLAN создан на нодах. Администратор должен соединить внешнюю трассу и подтвердить связность по тикету. После подтверждения станет доступно подключение ВМ.</p><?php endif; ?>
            <div class="vpn-summary">
                <details class="vpn-edit">
                    <summary>Управление нодами</summary>
                    <?php if (!$canEdit): ?><p class="pn-muted">Дождитесь завершения изменений и подтверждения связности.</p><?php endif ?>
                    <?php foreach ($endpoints as $ep):
                        $memberCount=count($members[$ep['network_id']]??[]);
                        $reason=$memberCount?'Подключено ресурсов · '.$memberCount:(count($endpoints)<=2?'Минимум две ноды':'');
                    ?>
                    <div class="vpn-row">
                        <span><?= pnEscape($ep['zone_name'].' · '.$ep['node_name']) ?></span>
                        <?php if ($reason): ?><small><?= pnEscape($reason) ?></small><?php endif ?>
                        <?php if ($canEdit): ?>
                        <form method="post" data-confirm="Отключить ноду <?= pnEscape($ep['node_name']) ?> от этой сети? Остальные ноды сохранят связность.">
                            <?php pnFields('vpn_remove_node',(int)$ep['network_id']); ?>
                            <input type="hidden" name="vpn_id" value="<?= (int)$vpn['id'] ?>">
                            <input type="hidden" name="node_id" value="<?= (int)$ep['node_id'] ?>">
                            <button class="pn-button pn-danger" <?= $reason?'disabled':'' ?>>Убрать из сети</button>
                        </form>
                        <?php endif ?>
                    </div>
                    <?php endforeach ?>
                    <p class="pn-muted">В сети должны остаться минимум две ноды. Для отключения ноды сначала отсоедините от этой сети все её ресурсы.</p>
                    <?php if ($canEdit && $newChoices): ?>
                    <form method="post" class="pn-service-settings">
                        <?php pnFields('vpn_expand'); ?><input type="hidden" name="vpn_id" value="<?= (int)$vpn['id'] ?>">
                        <fieldset><legend>Добавить ноды</legend><?php $renderVpnChoices($newChoices); ?></fieldset>
                        <button class="pn-button">Добавить выбранные ноды</button>
                    </form>
                    <?php elseif ($canEdit): ?><p class="pn-muted">Все доступные подготовленные ноды с внешним мостом уже добавлены.</p><?php endif ?>
                </details>
            </div>
            <?php foreach ($endpoints as $ep):
                $network=$networkIndex[$ep['network_id']]??null;
                $connected=$members[$ep['network_id']]??[];
                $isReady=isset($activeSegments[$ep['node_id']]);
                $endpointLabel=['ready'=>'Готова','removing'=>'Отключается','remove_error'=>'Нужна проверка отключения','removed'=>'Отключена','attention'=>'Нужна проверка'][$ep['state']]??'Настраивается';
            ?>
                <div class="vpn-row vpn-location">
                    <strong><i class="fas fa-server"></i> <?= pnEscape($ep['node_name']) ?></strong>
                    <span><?= pnEscape($ep['zone_name']) ?></span>
                    <small><?= pnEscape($endpointLabel) ?> · <?= count($connected) ?> подкл.</small>
                    <?php if ($isReady && $vpn['state']==='active'): ?>
                    <a class="pn-button vpn-create" href="/templates/order_vm.php?private_network_id=<?= (int)$ep['network_id'] ?>"><i class="fas fa-plus" aria-hidden="true"></i> Создать ресурс</a>
                    <?php endif ?>
                </div>
                <?php if ($network && $connected) require __DIR__.'/network_members.php'; ?>
            <?php endforeach ?>
            <?php if ($vpn['state']==='active' && $availableGuests): ?>
                <details class="pn-service-disclosure vpn-attach">
                    <summary>Подключить ресурс</summary>
                    <form method="post" class="pn-attach">
                        <?php pnFields('vpn_attach'); ?><input type="hidden" name="vpn_id" value="<?= (int)$vpn['id'] ?>">
                        <div class="pn-inline">
                            <select name="vm_id" required aria-label="Ресурс для подключения">
                                <option value="">Выберите ВМ или контейнер</option>
                                <?php foreach ($availableGuests as $guest): ?>
                                <option value="<?= (int)$guest['id'] ?>"><?= pnEscape($guest['hostname'].' · '.$activeSegments[$guest['node_id']]['node_name'].' · '.strtoupper($guest['vm_type'])) ?></option>
                                <?php endforeach ?>
                            </select>
                            <button class="pn-button">Подключить</button>
                        </div>
                        <p class="pn-muted">Нода определяется по ресурсу. QEMU Guest Agent поможет настроить IPv4 без шлюза.</p>
                    </form>
                </details>
            <?php endif ?>
            <footer class="pn-vpn-actions">
                <?php if ($vpn['state']!=='deleting'): ?>
                <form method="post" data-confirm="Запросить удаление межзонной сети? Отключите от её сегментов все ресурсы.">
                    <?php pnFields('vpn_delete'); ?><input type="hidden" name="vpn_id" value="<?= (int)$vpn['id'] ?>">
                    <button class="pn-button pn-danger">Удалить всю сеть</button>
                </form>
            <?php endif; ?>
                <?php if ($vpn['ticket_id']): ?>
                    <a class="pn-button pn-ticket" href="/templates/support.php?ticket_id=<?= (int)$vpn['ticket_id'] ?>">
                        <i class="fas fa-ticket" aria-hidden="true"></i> Тикет №<?= (int)$vpn['ticket_id'] ?>
                    </a>
                <?php endif; ?>
            </footer></div></details>
        </article>
    <?php endforeach; ?>
</section>
