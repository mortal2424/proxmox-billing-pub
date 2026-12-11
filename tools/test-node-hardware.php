<?php
require __DIR__.'/../includes/node_hardware.php';
$hardware=nodeHardwareSummary(['cpuinfo'=>['model'=>' Intel Xeon E5 ','cores'=>12,'cpus'=>24,'sockets'=>2],'memory'=>['total'=>128*1073741824]]);
if($hardware['cpu_model']!=='Intel Xeon E5'||$hardware['cpu_cores']!==12||$hardware['cpu_threads']!==24||$hardware['memory_total']!==128*1073741824)throw new RuntimeException('Hardware summary incorrect');
$missing=nodeHardwareSummary(['cpuinfo'=>['model'=>'unknown','cores'=>0,'cpus'=>null],'memory'=>['total'=>0]]);
if($missing['cpu_model']!==null||$missing['cpu_cores']!==null||$missing['cpu_threads']!==null||$missing['memory_total']!==null)throw new RuntimeException('Unavailable hardware presented as real values');
echo "PASS CPU model, physical cores, logical threads, memory byte units and missing hardware values\n";
