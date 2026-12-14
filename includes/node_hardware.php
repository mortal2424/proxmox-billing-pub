<?php
require_once __DIR__.'/node_resource_capacity.php';
function nodeHardwareSummary(array $status): array
{
    $positive=static function($value):?int{if(!is_int($value)&&!is_string($value))return null;$number=filter_var($value,FILTER_VALIDATE_INT);return $number!==false&&$number>0?$number:null;};
    $cpu=is_array($status['cpuinfo']??null)?$status['cpuinfo']:[];
    $model=is_string($cpu['model']??null)?trim($cpu['model']):'';
    if(in_array(strtolower($model),['','unknown','n/a'],true))$model=null;
    return ['cpu_model'=>$model,'cpu_cores'=>$positive($cpu['cores']??null),'cpu_threads'=>$positive($cpu['cpus']??null),
        'cpu_sockets'=>$positive($cpu['sockets']??null),'memory_total'=>$positive($status['memory']['total']??null)];
}

/** Same budget as placement, even when enforcement is disabled; failures are unknown, never zero. */
function nodeHardwareResourceSummary(array $node, array $status, callable $request): array
{
    $result=nodeHardwareSummary($status)+['capacity_check_enabled'=>!empty($node['enforce_resource_capacity']),'capacity'=>null,'capacity_error'=>null];
    try {
        $base='/nodes/'.rawurlencode($node['node_name']);
        $inventory=['qemu'=>$request('GET',$base.'/qemu'),'lxc'=>$request('GET',$base.'/lxc')];
        $result['capacity']=nodeResourceCapacityBudget($status,$inventory,static fn($type,$id)=>$request('GET',$base.'/'.$type.'/'.$id.'/config'));
    } catch(Throwable $error) {
        $result['capacity_error']='Не удалось рассчитать выделенные ресурсы. Повторите обновление.';
    }
    return $result;
}
