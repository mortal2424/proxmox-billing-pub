<?php
if (PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/finance.php';
$db=(new Database())->getConnection();
if (!$db->query("SELECT GET_LOCK(CONCAT('fin:',DATABASE()),0)")->fetchColumn()) exit;
$orders=$db->query("SELECT * FROM finance_orders WHERE state IN ('pending','new')
    AND created_at<NOW()-INTERVAL 1 MINUTE AND (checked_at IS NULL OR checked_at<NOW()-INTERVAL 1 MINUTE)
    ORDER BY checked_at,created_at LIMIT 25")->fetchAll(PDO::FETCH_ASSOC);
foreach ($orders as $order) {
    $db->prepare('UPDATE finance_orders SET checked_at=NOW() WHERE id=?')->execute([$order['id']]);
    try { financeSync($db,$order); }
    catch(Throwable $e) { error_log('Payment reconciliation failed #'.$order['id']); }
}
