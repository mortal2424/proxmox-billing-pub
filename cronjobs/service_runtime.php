<?php
require_once __DIR__.'/../includes/cli_only.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/haproxy_runtime.php';
lbRun((new Database())->getConnection());
