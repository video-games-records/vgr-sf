<?php

use App\Kernel;
use Symfony\Bundle\FrameworkBundle\HttpCache\HttpCache;

// Created by the deploy workflow. Checked before anything else is loaded: vendor/ and the cache are being replaced.
// The IPs written in the file, if any, still get through: echo 203.0.113.7 > var/maintenance.lock
$maintenanceLock = dirname(__DIR__).'/var/maintenance.lock';
if (is_file($maintenanceLock)) {
    $clientIp = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '';
    $allowedIps = preg_split('/[\s,]+/', (string) @file_get_contents($maintenanceLock), -1, PREG_SPLIT_NO_EMPTY);

    if (!in_array($clientIp, $allowedIps, true)) {
        http_response_code(503);
        header('Retry-After: 60');
        header('Cache-Control: no-store');
        readfile(__DIR__.'/maintenance.html');

        exit;
    }
}

require_once dirname(__DIR__).'/vendor/autoload_runtime.php';

return function (array $context) {
    $kernel = new Kernel($context['APP_ENV'], (bool) $context['APP_DEBUG']);

    if (in_array($context['APP_ENV'], ['prod', 'staging'], true)) {
        $kernel = new HttpCache($kernel);
    }

    return $kernel;
};
