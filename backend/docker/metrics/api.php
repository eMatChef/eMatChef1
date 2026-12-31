<?php

declare(strict_types=1);

// Messwerte der API für Prometheus. Nur über den Port 8091 von backend-web erreichbar (docker/nginx/backend.conf),
// darum ausserhalb von public/ und ohne Symfony-Kernel.

use App\Service\Monitoring\ApcuMetricsCounters;
use App\Service\Monitoring\ApiMetricsStore;

require dirname(__DIR__, 2).'/vendor/autoload.php';

header('Content-Type: text/plain; version=0.0.4; charset=utf-8');

echo (new ApiMetricsStore(new ApcuMetricsCounters()))->render();
echo "# HELP ematchef_php_fpm_max_children Höchstzahl gleichzeitiger PHP-Prozesse.\n";
echo "# TYPE ematchef_php_fpm_max_children gauge\n";
echo 'ematchef_php_fpm_max_children '.(int) getenv('EMATCHEF_FPM_MAX_CHILDREN')."\n";
