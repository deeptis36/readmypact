<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class BackendStructureTest extends TestCase
{
    public function test_application_classes_are_grouped_in_folders(): void
    {
        $this->assertSame([], glob(app_path('*.php')));
    }

    public function test_controllers_match_their_route_and_host(): void
    {
        $adminHost = parse_url(config('app.url'), PHP_URL_HOST);
        foreach (Route::getRoutes() as $route) {
            $controller = $route->getControllerClass();
            if (! $controller || ! str_starts_with($controller, 'App\\')) {
                continue;
            }

            $folder = match (true) {
                ! str_starts_with($route->uri(), 'api/') => 'App\\Http\\Controllers',
                $route->getDomain() === $adminHost => 'App\\Http\\Controllers\\Api\\Admin',
                default => 'App\\Http\\Controllers\\Api',
            };

            $this->assertSame($folder.'\\'.class_basename($controller), $controller, $route->uri());
        }
    }
}
