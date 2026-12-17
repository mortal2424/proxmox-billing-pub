<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(1);
require_once __DIR__.'/../includes/service_images.php';
$dir=sys_get_temp_dir().'/hv-images-'.bin2hex(random_bytes(10));
if (!mkdir($dir,0700)) throw new RuntimeException('tmp');
putenv('HOMEVLAD_IMAGE_DIR='.$dir);
function imageExpect(bool $ok): void { if (!$ok) throw new RuntimeException('Image assertion failed'); }
function imageReject(callable $fn): void {
    try { $fn(); } catch (DomainException $e) { return; }
    throw new RuntimeException('Invalid image input accepted');
}
try {
    $v='v9999999';
    $token=bin2hex(random_bytes(16));
    $raw=fopen("$dir/disk",'xb');
    fwrite($raw,str_repeat("\0",510)."\x55\xaaEFI PART".random_bytes(1100000));
    ftruncate($raw,3221225472);
    fclose($raw);
    $p=proc_open(['zstd','-q','-1',"$dir/disk",'-o',"$dir/image.zst"],[], $pipes);
    imageExpect(proc_close($p)===0);
    $file="$dir/image.zst";
    $sha=hash_file('sha256',$file);
    $size=filesize($file);
    $first="$dir/first";
    $last="$dir/last";
    file_put_contents($first,file_get_contents($file,false,null,0,1048576));
    file_put_contents($last,file_get_contents($file,false,null,1048576));
    imageReject(fn()=>imageVersionId('../v2'));
    imageReject(fn()=>imageUploadChunk($v,$token,1048576,$size,$last,$sha));
    imageUploadChunk($v,$token,0,$size,$first,$sha);
    imageReject(fn()=>imageUploadChunk($v,$token,1048576,$size,$last,str_repeat('0',64)));
    imageUploadChunk($v,$token,0,$size,$first,$sha);
    imageUploadChunk($v,$token,1048576,$size,$last,$sha);
    imageExpect(!isset(imageVersions()[$v]));
    verifyImageUploads();
    imageExpect(is_file("$dir/$v.draft") && !isset(imageVersions()[$v]));
    changeImageDraft($v,$sha,true);
    imageExpect(imageVersions()[$v]===$sha);
    $policy=imagePolicy(imageVersions());
    imageExpect($policy['default']==='v1' && $policy['states'][$v]==='testing');
    $revision=hash('sha256',json_encode($policy));
    imageReject(fn()=>saveImagePolicy($policy['states'],$v,$revision));
    $states=$policy['states'];
    $states[$v]='stable';
    $states['v1']='deprecated';
    saveImagePolicy($states,$v,$revision);
    imageExpect(imagePolicy(imageVersions())['default']===$v);
    imageReject(fn()=>saveImagePolicy($states,$v,$revision));
    echo "PASS default version, stable selection and stale form rejection\n";
    imageReject(fn()=>imageUploadChunk($v,$token,0,$size,$first,$sha));
    echo "PASS chunk ordering, digest, background verification, publication and immutability\n";
    $raw=fopen("$dir/disk",'r+b');
    ftruncate($raw,3758096384);
    fclose($raw);
    $p=proc_open(['zstd','-q','-1',"$dir/disk",'-o',"$dir/database.zst"],[], $pipes);
    imageExpect(proc_close($p)===0);
    $disk="$dir/database.zst";
    imageReject(fn()=>checkServiceDisk($disk));
    imageReject(fn()=>checkServiceDisk($file,'mysql'));
    imageReject(fn()=>imageStore(true,'../private'));
    foreach (['pgsql','mysql'] as $engine) {
        $sha=hash_file('sha256',$disk);
        $size=filesize($disk);
        for ($i=0;$i<$size;$i+=1048576) {
            file_put_contents($first,file_get_contents($disk,false,null,$i,1048576));
            clearstatcache();
            imageUploadChunk($v,$token,$i,$size,$first,$sha,$engine);
        }
        verifyImageUploads($engine);
        changeImageDraft($v,$sha,true,$engine);
        $versions=imageVersions($engine);
        imageExpect($versions[$v]===$sha);
        $policy=imagePolicy($versions,$engine);
        imageExpect($policy['states'][$v]==='testing' && $policy['default']==='v1');
        if ($engine==='pgsql') {
            imageExpect(!isset(imageVersions('mysql')[$v]));
            $states=$policy['states'];
            $states[$v]='stable';
            saveImagePolicy($states,$v,hash('sha256',json_encode($policy)),$engine);
        }
    }
    imageExpect(imagePolicy(imageVersions('pgsql'),'pgsql')['default']===$v);
    imageExpect(imagePolicy(imageVersions('mysql'),'mysql')['default']==='v1');
    echo "PASS isolated PostgreSQL and MySQL uploads, validation and version policies\n";
} finally {
    foreach (['pgsql','mysql'] as $engine) {
        if (!is_dir("$dir/$engine")) continue;
        foreach (glob("$dir/$engine/*") as $file) unlink($file);
        rmdir("$dir/$engine");
    }
    foreach (glob("$dir/*") as $file) unlink($file);
    rmdir($dir);
}
