<?php
function nodeHardwareSummary(array $status): array
{
    $positive=static function($value):?int{if(!is_int($value)&&!is_string($value))return null;$number=filter_var($value,FILTER_VALIDATE_INT);return $number!==false&&$number>0?$number:null;};
    $cpu=is_array($status['cpuinfo']??null)?$status['cpuinfo']:[];
    $model=is_string($cpu['model']??null)?trim($cpu['model']):'';
    if(in_array(strtolower($model),['','unknown','n/a'],true))$model=null;
    return ['cpu_model'=>$model,'cpu_cores'=>$positive($cpu['cores']??null),'cpu_threads'=>$positive($cpu['cpus']??null),
        'cpu_sockets'=>$positive($cpu['sockets']??null),'memory_total'=>$positive($status['memory']['total']??null)];
}
