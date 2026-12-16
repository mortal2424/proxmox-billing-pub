<?php
require __DIR__.'/../includes/cli_only.php';
require __DIR__.'/../includes/password_login.php';
require __DIR__.'/../includes/web_totp.php';
require __DIR__.'/../includes/web_login_challenge.php';
session_start();
$db=new PDO('sqlite::memory:');
$db->sqliteCreateFunction('IF',static fn($test,$a,$b)=>$test?$a:$b,3);
$db->exec('CREATE TABLE users(id INTEGER,email TEXT,is_admin INTEGER,is_active INTEGER,auth_generation INTEGER,password_hash TEXT);
CREATE TABLE account_totp(user_id INTEGER,secret_box TEXT,attempts INTEGER DEFAULT 0,attempt_window INTEGER DEFAULT 0,last_step INTEGER DEFAULT 0)');
putenv('BILLING_TOTP_KEY='.base64_encode(random_bytes(32)));
$password=bin2hex(random_bytes(16));
$db->prepare("INSERT INTO users VALUES(1,'test@example.invalid',0,1,1,?)")->execute([password_hash($password,PASSWORD_DEFAULT)]);
function mustFail(callable $check): void {
    try {$check();} catch (PDOException $e) {throw $e;} catch (RuntimeException $e) {return;}
    throw new LogicException('Expected refusal');
}
mustFail(fn()=>verifyPasswordAccount($db,'test@example.invalid','wrong'));
$user=verifyPasswordAccount($db,'test@example.invalid',$password);
if (startWebTotp($db,$user)) throw new LogicException('Unexpected challenge');
$secret=random_bytes(20);
$db->prepare('INSERT INTO account_totp(user_id,secret_box) VALUES(1,?)')->execute([accountTotpCrypt($secret,true)]);
if (!startWebTotp($db,$user) || isset($_SESSION['user'])) throw new LogicException('Unexpected login');
$csrf=$_SESSION['web_totp']['csrf'];
$code=accountTotpCode($secret,intdiv(time(),30));
mustFail(fn()=>finishWebTotp($db,'wrong',$code));
mustFail(fn()=>finishWebTotp($db,$csrf,'invalid'));
if (isset($_SESSION['user'])) throw new LogicException('Early login');
finishWebTotp($db,$csrf,$code);
if (($_SESSION['user']['id']??null)!==1 || isset($_SESSION['web_totp'])) throw new LogicException('Login failed');
mustFail(fn()=>finishWebTotp($db,$csrf,$code));
startWebTotp($db,$user);
mustFail(fn()=>finishWebTotp($db,$_SESSION['web_totp']['csrf'],$code));
$_SESSION['web_totp']['expires']=time()-1;
mustFail(fn()=>finishWebTotp($db,$_SESSION['web_totp']['csrf'],$code));
startWebTotp($db,$user);
$db->exec('UPDATE users SET auth_generation=2');
mustFail(fn()=>finishWebTotp($db,$_SESSION['web_totp']['csrf'],$code));
if (isset($_SESSION['user']) || isset($_SESSION['web_totp'])) throw new LogicException('Stale challenge');
session_destroy();
echo "PASS password, optional TOTP, CSRF, expiry, replay and account changes\n";
