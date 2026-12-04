<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/bootstrap.php';
$qs = !empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '';
redirect('index.php' . $qs);
