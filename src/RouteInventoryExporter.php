<?php
declare(strict_types=1);
namespace TosunDebug\ContractGuard;

use Composer\InstalledVersions;
use Illuminate\Routing\RouteCollectionInterface;

/** Accepts an already-created trusted collection; never loads an application. */
final class RouteInventoryExporter
{
    public static function export(RouteCollectionInterface $collection, bool $complete, string $capturedAt): string
    {
        $routes = [];
        foreach ($collection->getRoutes() as $route) {
            $methods = $route->methods(); sort($methods, SORT_STRING);
            $routes[] = ['name'=>$route->getName(),'methods'=>$methods,'uri'=>$route->uri(),'domain'=>$route->getDomain()];
        }
        usort($routes, static fn(array $a, array $b): int => strcmp(
            json_encode([$a['name'],$a['domain'],$a['uri'],$a['methods']], JSON_THROW_ON_ERROR),
            json_encode([$b['name'],$b['domain'],$b['uri'],$b['methods']], JSON_THROW_ON_ERROR)
        ));
        $version = ltrim(InstalledVersions::getPrettyVersion('laravel/framework') ?? '', 'v');
        $json = json_encode(['schema_version'=>1,'complete'=>$complete,'metadata'=>[
            'framework_version'=>$version,'generated_by'=>'laravel_route_collection','captured_at'=>$capturedAt
        ],'routes'=>$routes], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
        Inventory::fromJson($json);
        return $json;
    }
}
