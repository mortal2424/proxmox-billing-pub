<?php
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__.'/../includes/yandex_vault.php';
foreach (['/'=>'','/upload'=>'/upload','/download'=>'/download'] as $endpoint=>$suffix) {
    foreach ([''=>'','part/a b'=>'%2Fpart%2Fa%20b'] as $file=>$encoded) {
        $url=yvApiUrl($endpoint,$file,['limit'=>1]);
        if ($url!=="https://cloud-api.yandex.net/v1/disk/resources$suffix?path=app%3A%2FHomeVlad$encoded&limit=1")
            throw new RuntimeException('Unexpected URL for '.$endpoint);
    }
}
echo "OK\n";
