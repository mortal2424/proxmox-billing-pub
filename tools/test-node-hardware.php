<?php
require __DIR__.'/../includes/node_hardware.php';
$hardware=nodeHardwareSummary(['cpuinfo'=>['model'=>' Intel Xeon E5 ','cores'=>12,'cpus'=>24,'sockets'=>2],'memory'=>['total'=>128*1073741824]]);
if($hardware['cpu_model']!=='Intel Xeon E5'||$hardware['cpu_cores']!==12||$hardware['cpu_threads']!==24||$hardware['memory_total']!==128*1073741824)throw new RuntimeException('Hardware summary incorrect');
$missing=nodeHardwareSummary(['cpuinfo'=>['model'=>'unknown','cores'=>0,'cpus'=>null],'memory'=>['total'=>0]]);
if($missing['cpu_model']!==null||$missing['cpu_cores']!==null||$missing['cpu_threads']!==null||$missing['memory_total']!==null)throw new RuntimeException('Unavailable hardware presented as real values');
echo "PASS CPU model, physical cores, logical threads, memory byte units and missing hardware values\n";

$status=['cpuinfo'=>['model'=>'Test CPU','cores'=>4,'cpus'=>8],'memory'=>['total'=>16*1073741824,'free'=>6*1073741824]];
$calls=[];$request=static function($method,$path)use(&$calls){$calls[]=$path;if(str_ends_with($path,'/qemu'))return [['vmid'=>100,'status'=>'stopped']];if(str_ends_with($path,'/lxc'))return [['vmid'=>101,'status'=>'running']];return str_contains($path,'/qemu/')?['cores'=>3,'sockets'=>2,'memory'=>4096]:['cores'=>4,'memory'=>2048];};
$summary=nodeHardwareResourceSummary(['node_name'=>'node1','enforce_resource_capacity'=>0],$status,$request);
if($summary['capacity_check_enabled']!==false||$summary['capacity']['allocated_cpu']!==10||$summary['capacity']['available_cpu']!==0||$summary['capacity']['allocated_memory']!==6*1073741824||$summary['capacity']['available_memory']!==6*1073741824)throw new RuntimeException('Display differs from planner or opted-out node not calculated');
$summary=nodeHardwareResourceSummary(['node_name'=>'node1','enforce_resource_capacity'=>1],$status,$request);
if($summary['capacity_check_enabled']!==true||$summary['capacity_error']!==null)throw new RuntimeException('Enabled policy not reported');
$summary=nodeHardwareResourceSummary(['node_name'=>'node1','enforce_resource_capacity'=>1],$status,static function(){throw new RuntimeException('API unavailable');});
if($summary['capacity']!==null||!$summary['capacity_error']||$summary['cpu_model']!=='Test CPU'||$summary['capacity_check_enabled']!==true)throw new RuntimeException('Inventory failure discarded hardware/policy or became zero capacity');
$summary=nodeHardwareResourceSummary(['node_name'=>'node1'],$status,static fn()=>[]);
if($summary['capacity']['allocated_cpu']!==0||$summary['capacity']['available_cpu']!==8||$summary['capacity']['allocated_memory']!==0)throw new RuntimeException('Empty node misreported');
echo "PASS allocation summary matches placement, stopped guests, overcommit/zero values, free RAM, enabled/disabled policy and partial API failure\n";
