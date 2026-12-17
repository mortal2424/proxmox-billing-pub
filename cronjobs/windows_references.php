<?php
require_once __DIR__.'/../includes/cli_only.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/node_setup.php';
require_once __DIR__.'/../includes/cloud_image_import.php';
$db=(new Database())->getConnection();
$db->exec('SET SESSION wait_timeout=21600');
if (!$db->query("SELECT GET_LOCK('homevlad.windows.references',0)")->fetchColumn()) exit;
$job=$db->query("SELECT * FROM windows_reference_jobs WHERE state IN ('queued','running') ORDER BY changed,node_id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
if (!$job) exit;
$id=(int)$job['node_id'];
$key=$job['image_key'];
$store=$job['storage'];
$update=$db->prepare('UPDATE windows_reference_jobs SET state=? WHERE node_id=? AND image_key=? AND storage=?');
try {
    $update->execute(['running',$id,$key,$store]);
    if (!preg_match('/^windows-server-(2022|2025)$/D',$key,$m) || !preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.-]{0,63}$/D',$store)) throw new RuntimeException('Invalid request');
    $year=$m[1];
    $meta=json_decode(file_get_contents(__DIR__.'/../install/cloud-init/windows-references.json'),true,8,JSON_THROW_ON_ERROR)[$year];
    $hash=$meta['sha256'];
    $q=$db->prepare('SELECT * FROM proxmox_nodes WHERE id=? AND is_active=1');
    $q->execute([$id]);
    $node=$q->fetch(PDO::FETCH_ASSOC);
    $dir=dirname(imageRepository()).'/windows';
    $folder=$dir.'/win'.$year.'-base-v1';
    $file=$folder.'/'.$key.'.qcow2';
    if (is_link($dir)||is_link($folder)||is_link($file)||!is_file($file)||filesize($file)!==$meta['bytes']||!hash_equals($hash,hash_file('sha256',$file)))
        throw new RuntimeException('Reference not verified');
    $cmd=nodeSetupCommand($node,nodeSetupPaths());
    $cmd[count($cmd)-1]='homevlad-reference '.$node['node_name'].' '.$year.':'.$store.':'.$hash;
    $p=proc_open(array_merge(['/usr/bin/timeout','14400'],$cmd),[['file',$file,'r'],['pipe','w'],['file','/dev/null','a']],$pipes);
    if (!is_resource($p)) throw new RuntimeException('Transport');
    $name=trim(stream_get_contents($pipes[1],256));
    fclose($pipes[1]);
    if (proc_close($p)!==0 || $name!=='hv-reference-'.$key.'-'.substr($hash,0,12).'.qcow2') throw new RuntimeException('Transfer not confirmed');
    $api=new ProxmoxApiClient(panelNodeApiCredentials($node));
    $files=$api->request('GET','/nodes/'.rawurlencode($node['node_name']).'/storage/'.rawurlencode($store).'/content',['content'=>'import']);
    if (!in_array($store.':import/'.$name,array_column($files,'volid'),true)) throw new RuntimeException('Inventory');
    $update->execute(['ready',$id,$key,$store]);
} catch(Throwable $e) {
    $update->execute(['error',$id,$key,$store]);
    error_log('Windows reference '.$id.' '.get_class($e).' line '.$e->getLine());
}
