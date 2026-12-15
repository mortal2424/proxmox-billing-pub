<?php if ($networkPage>1 || $networkView['more']): ?>
<nav class="pn-actions" aria-label="Страницы ресурсов">
    <?php if ($networkPage>1): ?><a class="pn-button pn-secondary" href="?network_page=<?= $networkPage-1 ?><?= $networkAnchor??'#network-topology' ?>">Назад</a><?php endif; ?>
    <span>Страница ресурсов <?= $networkPage ?></span>
    <?php if ($networkView['more']): ?><a class="pn-button pn-secondary" href="?network_page=<?= $networkPage+1 ?><?= $networkAnchor??'#network-topology' ?>">Далее</a><?php endif; ?>
</nav>
<?php endif; ?>
