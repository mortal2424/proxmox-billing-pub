<?php
require __DIR__.'/../includes/telegram_message_display.php';
$legacy="? Управление виртуальной машиной #115\n\n? ID: 44\n? Имя: server-prod-61\n? Тариф: Свой\n? Нода: node2\n? IP: 192.168.10.230\n? CPU: 2 ядер\n? RAM: 2048 MB\n? Диск: 20 GB\n? Статус: ? running\n";
$fixed=telegramLegacyMessageDisplay($legacy,'bot');
if(!str_starts_with($fixed,'🖥 Управление') || !str_contains($fixed,'🔹 ID: 44') || !str_contains($fixed,'🔹 Статус: 🟢 running'))throw new RuntimeException('Known VM management template not restored');
if(telegramLegacyMessageDisplay($legacy,'user')!==$legacy)throw new RuntimeException('User text changed');
foreach(['Почему сервер не отвечает?','? Как подключить сервер?','Привет 👋 👨‍💻',"? ID: 44\n? CPU: 2"] as $text){if(telegramLegacyMessageDisplay($text,'bot')!==$text)throw new RuntimeException('Unrecognized text changed');}
if(telegramLegacyMessageDisplay($fixed,'bot')!==$fixed)throw new RuntimeException('Display repair not idempotent');
$list="? Ваши виртуальные машины (стр. 1 из 1):\n\n? server-test\n? Тариф: Basic\n? VMID: 115\n? IP: 192.168.1.1\n⚙️ CPU: 2 ядер\n? RAM: 2048 MB\n? SSD: 20 GB\n? Статус: running\n\n";
$display=telegramLegacyMessageDisplay($list,'bot');
if(!str_contains($display,'🧠 RAM:')||!str_contains($display,'💾 SSD:')||!str_contains($display,'🟢 server-test'))throw new RuntimeException('VM list template not restored');
$batch=telegramConversationDisplayMessages([['id'=>1,'message_type'=>'bot','message_text'=>$legacy],['id'=>2,'message_type'=>'user','message_text'=>$legacy]]);
if($batch[0]['message_text']!==$fixed||$batch[1]['message_text']!==$legacy)throw new RuntimeException('Message type scoping failed');
echo "PASS known legacy bot decorations, status markers, unchanged user/unknown/healthy text, idempotence and message batch scoping\n";
