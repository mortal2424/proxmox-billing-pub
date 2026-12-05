<?php
$escape = static fn ($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<main class="aw-main aw-service-page">
    <header class="aw-titlebar">
        <h1>Статьи документации</h1>
        <div class="aw-actions">
            <a class="aw-button" href="/admin/docs_categories.php">Категории</a>
            <a class="aw-primary" href="/admin/docs_editor.php?action=create">Новая статья</a>
        </div>
    </header>
    <section class="aw-card" data-record-list>
        <header class="aw-card-head">
            <h2>Список статей</h2>
            <input type="search" data-record-search placeholder="Название или категория" aria-label="Поиск статей">
        </header>
        <?php if (!$articles): ?>
            <p class="aw-empty">Статей пока нет.</p>
        <?php else: ?>
            <div class="aw-table-scroll" role="region" aria-label="Таблица статей" tabindex="0">
                <table class="aw-table">
                    <thead><tr><th>Статья</th><th>Категория</th><th>Статус</th><th>Действия</th></tr></thead>
                    <tbody>
                    <?php foreach ($articles as $article): ?>
                        <tr data-record-row>
                            <th scope="row"><?= $escape($article['title']) ?></th>
                            <td><?= $escape($article['category'] ?? 'Без категории') ?></td>
                            <td><span class="aw-pill <?= $article['status'] === 'published' ? 'ok' : '' ?>"><?= $article['status'] === 'published' ? 'Опубликована' : 'Черновик' ?></span></td>
                            <td><div class="aw-actions">
                                <a class="aw-button" href="/admin/docs_editor.php?action=edit&amp;id=<?= (int)$article['id'] ?>">Редактировать</a>
                                <?php if ($article['status'] === 'published'): ?><a class="aw-button" href="/docs/docs.php?action=view&amp;doc=<?= urlencode($article['slug']) ?>">Просмотреть</a><?php endif; ?>
                            </div></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="aw-empty" data-record-empty hidden>Нет статей по этому запросу.</p>
        <?php endif; ?>
    </section>
</main>
