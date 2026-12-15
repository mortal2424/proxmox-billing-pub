<?php
session_start();
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/node_admin_guard.php';
require_once __DIR__.'/../includes/node_setup.php';
$pdo=(new Database())->getConnection(); requireNodeAdministrator($pdo);
$id=(int)($_GET['id']??$_POST['id']??0);
$q=$pdo->prepare('SELECT * FROM proxmox_nodes WHERE id=?'); $q->execute([$id]); $node=$q->fetch(PDO::FETCH_ASSOC);
if (!$node) { http_response_code(404); exit('Нода не найдена'); }
$error=null;
if ($_SERVER['REQUEST_METHOD']==='POST') {
    set_time_limit(330);
    try { performNodeSetup($pdo,$id); $_SESSION['success']='Настройка ноды завершена. API, сети и Cloud-Init проверены'; header('Location: setup_node.php?id='.$id,true,303); exit; }
    catch (Throwable $e) { $error=$e instanceof PDOException?'Требуется миграция настройки нод':$e->getMessage(); }
    $pdo=(new Database())->getConnection(); $q=$pdo->prepare('SELECT * FROM proxmox_nodes WHERE id=?'); $q->execute([$id]); $node=$q->fetch(PDO::FETCH_ASSOC);
}
$title='Подготовка ноды'; require __DIR__.'/admin_header.php';
require __DIR__.'/admin_sidebar.php';
$publicKey=''; try { $paths=nodeSetupPaths(); $publicKey=trim(file_get_contents($paths[0].'.pub')); } catch(Throwable $e) {}
?>
<main class="aw-main aw-service-page"><div class="aw-card" style="padding:24px;max-width:1000px;margin:24px auto"><h1>Настройка ноды <?= htmlspecialchars($node['node_name']) ?></h1>
<p>Обязательный этап перед размещением новых ВМ. Состояние: <strong><?= htmlspecialchars($node['setup_state']??'pending') ?></strong></p>
<?php if ($error): ?><p role="alert"><?= htmlspecialchars($error) ?></p><?php endif; ?>
<?php if (isset($_SESSION['success'])): ?><p role="status"><?= htmlspecialchars($_SESSION['success']) ?></p><?php unset($_SESSION['success']); endif; ?>
<p>Подготовка создаст отсутствующий служебный API-токен либо проверит существующий, настроит роли, разрешит изолированные мосты только на этой ноде установит Cloud-Init snippet гостевого агента, dnsmasq и сервисы NAT/DHCP для приватных сетей. Секрет токена сохраняется зашифрованным и не выводится в интерфейс. Существующие ВМ и их сети не изменяются. Пулы сетей и хранилищ выбираются отдельно администратором.</p>
<form method="post"><input type="hidden" name="node_csrf" value="<?= htmlspecialchars($_SESSION['node_csrf'],ENT_QUOTES) ?>"><input type="hidden" name="id" value="<?= $id ?>"><button type="submit" class="btn btn-primary">Произвести настройку ноды</button> <a href="nodes.php" class="btn">К списку нод</a> <a href="node_placement_pools.php?id=<?= $id ?>" class="btn">Пулы размещения</a></form>
<details style="margin-top:24px"><summary>Первое подключение нового сервера</summary><p>На новой ноде один раз установите ограниченный bootstrap-доступ из файлов этого выпуска. Это разрешает панели штатную настройку и управление сервисами приватных сетей. Приватный ключ хранится вне сайта. SSH-ключ сервера должен быть предварительно проверен и записан в приватный known_hosts панели.</p><pre style="white-space:pre-wrap"><?= htmlspecialchars($publicKey?:'Приватный SSH-каталог панели ещё не настроен') ?></pre><p>Сохраните публичную строку в файл panel-setup.pub рядом с каталогом install/cloud-init и выполните от root на ноде:</p><pre>bash install/cloud-init/install-node-setup-access.sh panel-setup.pub</pre><p>После регистрации API-подключения нажмите кнопку настройки. Без успешной подготовки планировщик не размещает на ноде новые ресурсы.</p></details>
</div></main><?php require __DIR__.'/admin_footer.php'; ?>
