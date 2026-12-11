<?php
session_start();
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';
if (!isAdmin()) { http_response_code(403); exit('Доступ запрещён'); }
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/customer_invoice.php';
$pdo = (new Database())->getConnection();
$entity = $pdo->query('SELECT * FROM legal_entity_info ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC) ?: ['company_name'=>'Название вашей организации'];
$style = is_string($_GET['style'] ?? null) ? $_GET['style'] : 'classic';
$payment = ['id'=>0,'invoice_number'=>'ПРИМЕР','amount'=>3000,'created_at'=>date('Y-m-d'),'control_word'=>'ОБРАЗЕЦ'];
$user = ['id'=>0,'full_name'=>'Пример плательщика'];
$pdf = new Dompdf\Dompdf(['defaultFont'=>'DejaVu Sans','isRemoteEnabled'=>false,'isPhpEnabled'=>false]);
$pdf->loadHtml(customerInvoiceHtml($payment, $user, $entity, $style), 'UTF-8');
$pdf->setPaper('A4');
$pdf->render();
$pdf->stream('invoice-preview.pdf', ['Attachment'=>false]);
