<?php
require_once __DIR__.'/../includes/cli_only.php';
require_once __DIR__.'/../includes/account_ssh_keys.php';
function expectSshRejection(callable $try): void {
    try { $try(); } catch (DomainException $ok) { return; }
    throw new LogicException('Invalid key or selection accepted');
}
$line=static fn($hex)=>'ssh-ed25519 '.base64_encode(pack('N',11).'ssh-ed25519'.pack('N',32).hex2bin($hex));
$a=$line('d75a980182b10ab7d54bfed3c964073a0ee172f3daa62325af021a68f707511a');
$b=$line('3d4017c3e843895a92b70aa74d1b7ebc9c982ccf2ec4968cc0cd55f12af4660c');
if (accountPublicKey($a.' test')['key']!==$a) throw new LogicException('Comment not removed');
foreach (['','-----BEGIN OPENSSH PRIVATE KEY-----',$a."\n".$b,'ssh-rsa '.explode(' ',$a)[1],'ssh-ed25519 YWJj','command="x" '.$a] as $bad) {
    expectSshRejection(fn()=>accountPublicKey($bad));
}
echo "Public key validation OK\n";
if (($argv[1]??'')!=='--temporary-table') exit;
require_once __DIR__.'/../includes/db.php';
$db=(new Database())->getConnection();
$schema=$db->query('SHOW CREATE TABLE account_ssh_keys')->fetch(PDO::FETCH_NUM)[1];
if (!str_starts_with($schema,'CREATE TABLE ')) throw new RuntimeException('Unexpected schema');
$db->exec('CREATE TEMPORARY TABLE '.substr($schema,13));
foreach ([[1,$a],[1,$b],[2,$b]] as [$owner,$key]) {
    changeAccountSshKey($db,$owner,['ssh_action'=>'add','public_key'=>$key,'key_name'=>'Example']);
}
$keys=accountSshKeys($db,1);
$ids=array_map('strval',array_column($keys,'id'));
$selection=['access_method'=>'ssh','ssh_key_ids'=>$ids];
if (orderSshKeys($db,1,$selection,true)!==[$b,$a] || orderSshKeys($db,1,[],true)!==[]) throw new LogicException('Bad selection');
expectSshRejection(fn()=>orderSshKeys($db,2,$selection,true));
expectSshRejection(fn()=>orderSshKeys($db,1,$selection,false));
expectSshRejection(fn()=>orderSshKeys($db,1,['access_method'=>'ssh'],true));
expectSshRejection(fn()=>changeAccountSshKey($db,1,['ssh_action'=>'add','public_key'=>$a,'key_name'=>'Duplicate']));
$remove=['ssh_action'=>'remove','key_id'=>$ids[0]];
expectSshRejection(fn()=>changeAccountSshKey($db,2,$remove));
changeAccountSshKey($db,1,$remove);
expectSshRejection(fn()=>orderSshKeys($db,1,$selection,true));
echo "Temporary table: ownership, duplicate, multi-select, password fallback, removal OK\n";
