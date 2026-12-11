<?php
require __DIR__ . '/../includes/telegram_unicode_schema.php';
$dsn=getenv('HOMEVLAD_TEST_MYSQL_DSN');
if (!$dsn || str_contains($dsn,'dbname=')) { fwrite(STDERR, "Set HOMEVLAD_TEST_MYSQL_DSN without dbname\n"); exit(2); }
$p=new PDO($dsn,getenv('HOMEVLAD_TEST_MYSQL_USER'),getenv('HOMEVLAD_TEST_MYSQL_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$p->exec('SET NAMES utf8mb4');
$name='test_telegram_unicode_'.bin2hex(random_bytes(4));
$p->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb3");
try {
 $p->exec("USE `$name`");
 $p->exec("CREATE TABLE telegram_conversations(id INT PRIMARY KEY,message_id VARCHAR(100),message_text TEXT,message_type ENUM('user','bot'),INDEX(message_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3");
 $p->exec("INSERT INTO telegram_conversations VALUES(1,'1','Русский текст','bot')");
 if(telegramConversationUnicodeSchema($p)['ready']) throw new Exception('Legacy schema incorrectly accepted');
 if(!telegramConversationUnicodeSchema($p,true)['changed']) throw new Exception('Migration not applied');
 if(telegramConversationUnicodeSchema($p,true)['changed']) throw new Exception('Migration not idempotent');
 if($p->query('SELECT message_text FROM telegram_conversations WHERE id=1')->fetchColumn()!=='Русский текст') throw new Exception('Existing text changed');
 $text='Привет 👋 🚀 🖥️ 👨‍💻 🇷🇺 👍🏽 <b>Баланс</b>';
 $s=$p->prepare('INSERT INTO telegram_conversations VALUES(2,?,?,?)');$s->execute(['2',$text,'bot']);
 $read=$p->query('SELECT message_text FROM telegram_conversations WHERE id=2')->fetchColumn();
 if($read!==$text || json_decode(json_encode(['text'=>$read],JSON_THROW_ON_ERROR),true)['text']!==$text) throw new Exception('Emoji round trip failed');
 echo "PASS legacy schema detection, utf8mb4 conversion, idempotence, existing text preservation, emoji/ZWJ/flags/skin tone database+JSON round trip\n";
} finally { $p->exec("DROP DATABASE `$name`"); }
