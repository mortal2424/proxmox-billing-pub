<?php
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/../includes/db.php';
require __DIR__.'/../includes/finance.php';
$db=(new Database)->getConnection();
$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$sql=file_get_contents(__DIR__.'/../migrations/20261231_finance.sql');
if (!preg_match('/CREATE TABLE IF NOT EXISTS finance_orders.*?ENGINE=InnoDB;/s',$sql,$m)) exit(1);
$db->exec(str_replace('CREATE TABLE IF NOT EXISTS','CREATE TEMPORARY TABLE',$m[0]));
$db->exec('CREATE TEMPORARY TABLE users(id INT PRIMARY KEY,balance DECIMAL(10,2))');
$db->exec('CREATE TEMPORARY TABLE payments(id INT AUTO_INCREMENT PRIMARY KEY,user_id INT,amount DECIMAL(10,2),description TEXT,payment_method TEXT,status TEXT,paid_at DATETIME)');
$db->exec('CREATE TEMPORARY TABLE balance_history(user_id INT,amount DECIMAL(10,2),operation_type TEXT,description TEXT)');
$db->exec("INSERT INTO users(id,balance) VALUES(1,100)");
function verifyFinance($ok) { if (!$ok) throw new Exception('Finance assertion failed'); }
foreach([1,0] as $test) {
    $id=bin2hex(random_bytes(16));
    $db->prepare("INSERT INTO finance_orders(id,user_id,amount,sandbox,merchant,provider) VALUES(?,1,50,?,'123','yookassa')")->execute([$id,$test]);
    $r=['id'=>'remote-'.$id,'status'=>'succeeded','paid'=>true,'amount'=>['value'=>'50.00','currency'=>'RUB'],'metadata'=>['order'=>$id],'test'=>(bool)$test];
    foreach([['test'=>!$r['test']],['amount'=>['value'=>'10.00','currency'=>'RUB']],['metadata'=>[]]] as $bad) {
        try { financeApply($db,$id,$bad+$r); throw new Exception('Mismatch accepted'); }
        catch(RuntimeException $e){verifyFinance($e->getMessage()==='Gateway mismatch');}
    }
    financeApply($db,$id,['status'=>'pending','paid'=>false]+$r);
    verifyFinance(financeOrder($db,$id)['state']==='pending');
    financeApply($db,$id,$r);
    financeApply($db,$id,$r);
    verifyFinance((float)$db->query('SELECT balance FROM users')->fetchColumn()===($test?100.0:150.0));
}
foreach(['payments','balance_history'] as $name) verifyFinance((int)$db->query("SELECT COUNT(*) FROM $name")->fetchColumn()===1);
$db->exec("CREATE TEMPORARY TABLE finance_journal (id BIGINT PRIMARY KEY,main_delta DECIMAL(20,6))");
$db->exec("INSERT INTO finance_journal VALUES (3,1.10),(7,-0.000005)");
$page=json_decode(financeExport($db,3),true);
verifyFinance($page['next']===7 && count($page['entries'])===1 && $page['entries'][0]['main_delta']==='-0.000005');
verifyFinance(json_decode(financeExport($db,7),true)['entries']===[]);
echo "OK\n";
