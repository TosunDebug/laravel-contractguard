<?php
declare(strict_types=1);
$own = dirname(__DIR__).'/vendor/autoload.php';
require is_file($own) ? $own : dirname(__DIR__, 3).'/autoload.php';
$container = new Illuminate\Container\Container();
$router = new Illuminate\Routing\Router(new Illuminate\Events\Dispatcher($container), $container);
$handler = static fn() => null;
$router->post('entries', $handler)->name('entries.store');
$router->get('entries', $handler)->name('entries.index');
$router->put('entries/{entry}', $handler)->name('entries.update');
echo TosunDebug\ContractGuard\RouteInventoryExporter::export($router->getRoutes(), true, gmdate('Y-m-d\TH:i:s\Z'));
