<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/node_admin_guard.php';
require_once __DIR__.'/../includes/service_images.php';
if ($_SERVER['REQUEST_METHOD']!=='POST') {http_response_code(405);exit;}
requireNodeAdministrator((new Database())->getConnection());
header('Content-Type: application/json');
header('Cache-Control: no-store');
try {
    $chunk=$_FILES['chunk']??[];
    if (($chunk['error']??1)!==UPLOAD_ERR_OK || !is_uploaded_file($chunk['tmp_name'])) throw new DomainException('Не удалось получить часть файла.');
    $token=(string)($_POST['token']??'');
    if (!isset($_SESSION['image_upload']) || !hash_equals($_SESSION['image_upload'],$token)) throw new DomainException('Обновите страницу перед загрузкой.');
    $token=substr(hash('sha256',$token.':'.imageVersionId(trim($_POST['version']))),0,32);
    session_write_close();
    echo json_encode(imageUploadChunk(trim($_POST['version']),$token,(int)$_POST['offset'],(int)$_POST['total'],$chunk['tmp_name'],strtolower(trim($_POST['sha']??'')),(string)($_POST['family']??'haproxy')));
} catch(Throwable $e) {
    http_response_code(422);
    echo json_encode(['error'=>$e instanceof DomainException?$e->getMessage():'Ошибка загрузки. Проверьте каталог образов и zstd.']);
}
