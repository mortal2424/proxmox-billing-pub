<?php
declare(strict_types=1);

function imageStore(bool $create=false,string $family='haproxy'): string
{
    $base=getenv('HOMEVLAD_IMAGE_DIR') ?: (@is_dir('/var/lib/homevlad-private') ? '/var/lib/homevlad-private/service-images' : (@is_dir(dirname(__DIR__,2).'/private/runtime') ? dirname(__DIR__,2).'/private/runtime/service-images' : dirname(__DIR__,2).'/.service-images'));
    if ($create && !is_dir($base) && !@mkdir($base,0700) && !is_dir($base)) throw new RuntimeException('Private storage');
    if (!str_starts_with($base,'/') && DIRECTORY_SEPARATOR==='/') throw new RuntimeException('Absolute path required');
    if (is_link($base) || (is_dir($base) && ((fileperms($base)&0077) || str_starts_with(realpath($base).'/',realpath(dirname(__DIR__)).'/')))) throw new RuntimeException('Unsafe storage');
    if ($family==='haproxy') return $base;
    if (!in_array($family,['pgsql','mysql','storage'],true)) throw new DomainException('Неизвестный каталог.');
    $path=$base.'/'.$family;
    if (is_link($path) || ($create && !is_dir($path) && !@mkdir($path,0700) && !is_dir($path))) throw new RuntimeException('Database image storage');
    return $path;
}

function imageVersionId(string $v): string
{
    if (!preg_match('/^v[1-9][0-9]{0,6}$/D',$v)) throw new DomainException('Нужна версия от v1 до v9999999.');
    return $v;
}

function checkServiceDisk(string $file,string $family='haproxy'): string
{
    $limit=in_array($family,['storage','haproxy'],true)?3221225472:3758096384;
    $sha=hash_file('sha256',$file);
    $p=proc_open(['/usr/bin/timeout','90','/usr/bin/zstd','-q','-d','-c','-M128MB',$file],
        [['pipe','r'],['pipe','w'],['redirect',1]],$pipes);
    if (!is_resource($p)) throw new RuntimeException('zstd');
    fclose($pipes[0]);
    $header=fread($pipes[1],1024);
    while (strlen($header)<1024 && !feof($pipes[1])) $header.=fread($pipes[1],1024-strlen($header));
    $bytes=strlen($header);
    while (!feof($pipes[1]) && $bytes<=$limit) {
        $block=fread($pipes[1],1048576);
        if ($block===false) break;
        $bytes+=strlen($block);
    }
    fclose($pipes[1]);
    if (proc_close($p)!==0 || $bytes!==$limit || substr($header,510,2)!=="\x55\xaa" || substr($header,512,8)!=='EFI PART')
        throw new DomainException('Нужен исправный архив Zstandard с диском RAW нужного размера и таблицей GPT.');
    return $sha;
}

function imageUploadLock(string $dir)
{
    $lock=fopen($dir.'/catalog.lock','c');
    if (!$lock || !flock($lock,LOCK_EX|LOCK_NB)) throw new DomainException('Каталог занят. Повторите через минуту.');
    return $lock;
}

function imageUploadChunk(string $version,string $token,int $offset,int $total,string $chunk,string $expected,string $family='haproxy'): array
{
    $version=imageVersionId($version);
    $dir=imageStore(true,$family);
    $lock=imageUploadLock($dir);
    if (isset(imageVersions($family)[$version]) || is_file("$dir/$version.draft") || glob("$dir/$version.*.pending")) throw new DomainException('Версия уже существует.');
    $size=filesize($chunk);
    if (!preg_match('/^[a-f0-9]{32}$/D',$token) || $offset<0 || $total<1 || $total>2147483648 || !$size || $size>1048576 || $offset+$size>$total ||
        ($expected!=='' && !preg_match('/^[a-f0-9]{64}$/D',$expected))) throw new DomainException('Проверьте файл и SHA-256.');
    $part="$dir/$token.part";
    if ($offset>0 && (!is_file($part)||filesize($part)!==$offset)) throw new DomainException('Нарушен порядок частей. Загрузите файл заново.');
    if (!$offset) {
        if (is_file($part) && !unlink($part)) throw new RuntimeException('Cannot restart upload');
        foreach (glob("$dir/*.part") as $old) if (filemtime($old)<time()-86400) unlink($old);
        if (disk_free_space($dir)<$total+1073741824) throw new DomainException('Недостаточно места для загрузки.');
    }
    if (file_put_contents($part,file_get_contents($chunk),FILE_APPEND)!==$size) throw new RuntimeException('Write failed');
    if ($offset+$size<$total) return ['offset'=>$offset+$size];
    try {
        $sha=hash_file('sha256',$part);
        if ($expected!=='' && !hash_equals($expected,$sha)) throw new DomainException('SHA-256 не совпадает.');
        if (in_array($sha,imageVersions($family),true)) throw new DomainException('Этот диск уже опубликован.');
        if (is_file("$dir/$version.failed")) unlink("$dir/$version.failed");
        if (!rename($part,"$dir/$version.$sha.pending")) throw new RuntimeException('Draft write failed');
        return ['offset'=>$total,'sha'=>$sha];
    } finally {
        if (is_file($part)) unlink($part);
    }
}

function verifyImageUploads(string $family='haproxy'): void
{
    $dir=imageStore(false,$family);
    foreach (glob("$dir/*.pending") ?: [] as $file) {
        if (!preg_match('/^(v[1-9][0-9]{0,6})\\.([a-f0-9]{64})\\.pending$/D',basename($file),$m) || is_link($file)) continue;
        $version=$m[1];
        try {
            if (!hash_equals($m[2],checkServiceDisk($file,$family))) throw new DomainException('SHA-256 не совпадает.');
            if (isset(imageVersions($family)[$version]) || is_file("$dir/$version.draft")) throw new DomainException('Версия занята.');
            if (!rename($file,"$dir/$version.draft")) throw new RuntimeException('Draft move');
        } catch (DomainException $e) {
            file_put_contents("$dir/$version.failed",$e->getMessage());
            unlink($file);
        } catch (Throwable $e) {
            error_log('Image validation failed for '.$version.' '.get_class($e));
        }
    }
}

function changeImageDraft(string $version,string $sha,bool $publish,string $family='haproxy'): void
{
    $version=imageVersionId($version);
    $dir=imageStore(true,$family);
    $lock=imageUploadLock($dir);
    $file="$dir/$version.draft";
    if (!is_file($file) || is_link($file) || !hash_equals(hash_file('sha256',$file),$sha)) throw new DomainException('Черновик изменился. Обновите страницу.');
    if (!$publish) {
        if (!unlink($file)) throw new RuntimeException('Delete draft failed');
        return;
    }
    $catalog=imageVersions($family);
    if (isset($catalog[$version]) || in_array($sha,$catalog,true)) throw new DomainException('Версия или образ уже опубликованы.');
    $dest="$dir/$family-$version.raw.zst";
    if (file_exists($dest) || !link($file,$dest)) throw new RuntimeException('Publish failed');
    try {
        if (file_put_contents("$dir/$version.tmp",$sha)!==64 || !rename("$dir/$version.tmp","$dir/$version.sha256")) throw new RuntimeException('Catalog write failed');
    } catch(Throwable $e) {
        unlink($dest);
        throw $e;
    }
    unlink($file);
}
