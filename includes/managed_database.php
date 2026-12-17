<?php
declare(strict_types=1);
require_once __DIR__.'/managed_services.php';
require_once __DIR__.'/service_images.php';
require_once __DIR__.'/private_networks.php';

final class ManagedDatabase implements ManagedServiceProvider
{
    public const ENGINES=['pgsql'=>['PostgreSQL 16',5432],'mysql'=>['MySQL 8.0',3306]];
    public function kind(): string { return 'database'; }

    public static function settings(array $input): array
    {
        $engine=$input['engine']??'';
        if (!is_string($engine) || !isset(self::ENGINES[$engine])) throw new DomainException('Выберите СУБД.');
        $settings=['engine'=>$engine];
        foreach (['database','login'] as $key) {
            $name=$input[$key]??'';
            if (!is_string($name) || !preg_match('/^[a-z][a-z0-9_]{0,31}$/D',$name) ||
                preg_match('/^(pg_|mysql|sys$|root$|postgres$|public$|template[01]$|information_schema$|performance_schema$|admin$|current_user$|session_user$)/',$name))
                throw new DomainException('Используйте несистемное имя до 32 символов из строчных латинских букв, цифр и _. Начните с буквы.');
            $settings[$key]=$name;
        }
        return $settings;
    }

    public function normalize(PDO $db,array $scope,array $input): array
    {
        $id=filter_var($input['network']??0,FILTER_VALIDATE_INT);
        $net=serviceNetworks($db,$scope,$this->kind())[$id]??throw new DomainException('Выберите локальную приватную сеть проекта.');
        if(!in_array($input['engine']??'',nodeFamilies($net),true)) throw new DomainException('Эта СУБД выключена на выбранной ноде.');
        return self::settings($input)+['network'=>$id,'node'=>(int)$net['node_id']];
    }

    public static function checkTemplate(array $config,string $engine,string $version='v1'): void
    {
        $hash=imageVersions($engine)[$version]??throw new DomainException('Версия не опубликована.');
        $desc="HomeVlad DB $engine $version".($version==='v1'?'':' sha256='.$hash);
        if (!isset(self::ENGINES[$engine]) || empty($config['template']) || ($config['name']??'')!=="hv-db-$engine-$version" ||
            trim($config['description']??'')!==$desc || empty($config['scsi0']) || empty($config['agent']) ||
            preg_grep('/^net[0-9]+$/',array_keys($config))) throw new DomainException('Проверьте шаблон СУБД на ноде.');
    }

    public function prepare(PDO $db,array $scope,array $spec,array $plan): array
    {
        $validated=$this->normalize($db,$scope,$spec);
        if ($spec!==$validated) throw new DomainException('Изменились параметры сети.');
        $node=privateNetworkNode($db,$spec['node'],(int)$scope['owner_id']);
        $api=new ProxmoxApiClient($node,8);
        $base='/nodes/'.rawurlencode($node['node_name']);
        $net=serviceRows($db,"SELECT * FROM private_networks WHERE id=? AND user_id=? AND project_id=? AND node_id=? AND state='ready' AND transport_port IS NULL",
            [$spec['network'],$scope['owner_id'],$scope['id'],$spec['node']])[0]??throw new DomainException('Сеть недоступна.');
        privateNetworkBridgeSafe(privateNetworkInterfaces($api,$base)[$net['bridge']]??[],$net);
        $vm=serviceVmPlan($db,(int)$scope['owner_id'],$node,$plan,[$api,'request']);
        $tpl=serviceRows($db,'SELECT template_vmid,version FROM managed_database_templates WHERE node_id=? AND engine=?',[$spec['node'],$spec['engine']])[0]??null;
        if ($tpl) self::checkTemplate($api->request('GET',$base.'/qemu/'.(int)$tpl['template_vmid'].'/config'),$spec['engine'],$tpl['version']);
        else $vm['warnings'][]='На этой ноде ещё нет шаблона выбранной СУБД.';
        return ['instance'=>$vm,'port'=>self::ENGINES[$spec['engine']][1],'subnet'=>$net['subnet'],'node'=>$node['node_name'],'checked_at'=>time()];
    }
}
