<?php
declare(strict_types=1);

// Only CLI workers access the mount. The web process keeps small manifests and pending uploads.
function imageRepositoryConfigured(): bool
{
    return is_file(imageStore().'/repository.source');
}

function imageRepository(): string
{
    $dir='/mnt/hv-img';
    $source=trim(file_get_contents(imageStore().'/repository.source'));
    if (PHP_SAPI!=='cli' || $source==='' || is_link($dir)) throw new RuntimeException('Invalid image repository');
    $proc=proc_open(['/usr/bin/findmnt','-rn','-M',$dir,'-t','nfs,nfs4','-o','SOURCE'],
        [['file','/dev/null','r'],['pipe','w'],['file','/dev/null','a']],$pipes);
    if (!is_resource($proc)) throw new RuntimeException('Cannot check image repository');
    $mounted=trim(stream_get_contents($pipes[1]));
    fclose($pipes[1]);
    if (proc_close($proc)!==0 || !hash_equals($source,$mounted)) throw new RuntimeException('Image share not mounted');
    $storage=$dir.'/services';
    if (!is_dir($storage) || is_link($storage) || (fileperms($storage)&0077)!==0)
        throw new RuntimeException('Missing private services directory');
    return $storage;
}

function localImageArchive(string $family,string $version): string
{
    imageVersionId($version);
    $dir=imageStore(false,$family);
    if ($family==='haproxy' && !is_file($dir.'/'.$version.'.sha256')) {
        $dir=dirname(nodeSetupPaths()[0]).'/images';
    }
    return "$dir/$family-$version.raw.zst";
}

function repositoryArchive(string $family,string $version): string
{
    imageVersionId($version);
    if (!in_array($family,['haproxy','pgsql','mysql','storage'],true)) throw new DomainException('Invalid image family');
    return imageRepository()."/$family-$version.raw.zst";
}

function syncImageRepository(): void
{
    if (!imageRepositoryConfigured()) return;
    $repo=imageRepository();
    foreach (['haproxy','pgsql','mysql','storage'] as $family) {
        foreach (imageVersions($family) as $version=>$hash) {
            $local=localImageArchive($family,$version);
            if (!is_file($local)) continue;
            $target=repositoryArchive($family,$version);
            if (is_link($local) || is_link($target) || !hash_equals($hash,hash_file('sha256',$local)))
                throw new RuntimeException('Invalid local image');
            if (!file_exists($target)) {
                $tmp=$repo.'/.stage-'.bin2hex(random_bytes(16));
                $stream=fopen($tmp,'xb');
                if (!$stream) throw new RuntimeException('Cannot stage image');
                try {
                    $src=fopen($local,'rb');
                    if (!$src || stream_copy_to_stream($src,$stream)!==filesize($local) || !fflush($stream) || !fsync($stream))
                        throw new RuntimeException('Image copy failed');
                    fclose($src);
                    fclose($stream);
                    if (!hash_equals($hash,hash_file('sha256',$tmp)) || !link($tmp,$target))
                        throw new RuntimeException('Repository checksum or publish failed');
                } finally {
                    if (is_resource($stream)) fclose($stream);
                    if (is_file($tmp)) unlink($tmp);
                }
            }
            clearstatcache();
            if (!is_file($target) || is_link($target) || !hash_equals($hash,hash_file('sha256',$target)))
                throw new RuntimeException('Stored image checksum failed');
            imageRepository();
            if (is_writable(dirname($local)) && !unlink($local)) throw new RuntimeException('Image staging cleanup failed');
        }
    }
}
