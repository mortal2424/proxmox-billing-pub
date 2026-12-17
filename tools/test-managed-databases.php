<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli') exit(1);
require_once __DIR__.'/../includes/managed_database.php';
function expectDatabaseRejection(callable $check): void
{
    try { $check(); } catch (DomainException $e) { return; }
    throw new RuntimeException('Invalid database parameters accepted');
}
foreach (ManagedDatabase::ENGINES as $engine=>[$name,$port]) {
    $valid=['engine'=>$engine,'database'=>'app_db','login'=>'app_user'];
    if (ManagedDatabase::settings($valid+['password'=>'ignored'])!==$valid) throw new RuntimeException('Unexpected fields');
    foreach (['root','postgres','pg_admin','mysql','information_schema','UPPER','a b','1bad','',str_repeat('a',33)] as $bad)
        foreach (['login','database'] as $key) expectDatabaseRejection(fn()=>ManagedDatabase::settings([$key=>$bad]+$valid));
    $cfg=['template'=>1,'agent'=>1,'scsi0'=>'disk','name'=>"hv-db-$engine-v1",'description'=>"HomeVlad DB $engine v1"];
    ManagedDatabase::checkTemplate($cfg,$engine);
    foreach (['template'=>0,'agent'=>0,'net0'=>'vmbr0','name'=>'hv-haproxy-template-v1'] as $key=>$value)
        expectDatabaseRejection(fn()=>ManagedDatabase::checkTemplate([$key=>$value]+$cfg,$engine));
}
expectDatabaseRejection(fn()=>ManagedDatabase::settings(['engine'=>'other']+$valid));
echo "PASS engines, identifiers, credential exclusion and template boundaries\n";
