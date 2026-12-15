<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Tmonier\SyliusPunchoutCxmlPlugin\Health\RefusedRequestsCheck;
use Tmonier\SyliusPunchoutCxmlPlugin\Log\DbalRefusedRequestCounter;

/*
 * The probe of the plugin, apart from its other services: the extension loads this file only when the health plugin
 * is installed. The autoconfiguration of the health plugin gives it its tag, never tag it by hand.
 */
return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('tmonier_punchout.log.refused_request_counter', DbalRefusedRequestCounter::class)->args([service('database_connection')]);
    $services
        ->set('tmonier_punchout.health.refused_requests', RefusedRequestsCheck::class)
        ->args([service('tmonier_punchout.log.refused_request_counter'), service('clock')])
        ->autoconfigure()
    ;
};
