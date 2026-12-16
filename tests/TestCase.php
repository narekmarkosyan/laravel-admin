<?php

declare(strict_types=1);

use Encore\Admin\Admin;
use Encore\Admin\AdminServiceProvider;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\AliasLoader;
use Illuminate\Foundation\Application;
use Illuminate\Routing\Controller;
use Laravel\BrowserKitTesting\TestCase as BaseTestCase;
use Orchestra\Testbench\Foundation\Application as Testbench;

abstract class TestCase extends BaseTestCase
{
    protected $baseUrl = 'http://localhost';

    public function createApplication(): Application
    {
        $base = sys_get_temp_dir().'/laravel-admin-'.bin2hex(random_bytes(8));
        $files = new Filesystem();
        foreach (['bootstrap/cache', 'lang', 'storage/framework/views'] as $directory) {
            $files->ensureDirectoryExists($base.'/'.$directory, 0700);
        }
        // The dashboard lists dependencies from the application's Composer file.
        $files->copy(__DIR__.'/../composer.json', $base.'/composer.json');

        $app = Testbench::create($base, options: ['extra' => ['dont-discover' => ['*']]]);
        $this->beforeApplicationDestroyed(fn () => $files->deleteDirectory($base));

        config([
            'app.key' => str_repeat('a', 32),
            'app.url' => $this->baseUrl,
            'database.default' => 'sqlite',
            'database.connections.sqlite' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'hashing.bcrypt.rounds' => 4,
            'session.driver' => 'array',
            'cache.default' => 'array',
        ]);

        AliasLoader::getInstance()->alias('Admin', AdminFacade::class);
        AliasLoader::getInstance()->alias('App\Http\Controllers\Controller', Controller::class);
        $app->register(AdminServiceProvider::class);

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('vendor:publish', ['--tag' => 'laravel-admin-lang']);
        $this->app['migrator']->path(__DIR__.'/../database/migrations');
        $this->app['migrator']->path(__DIR__.'/migrations');
        $this->assertSame(0, $this->artisan('admin:install'));

        // The generated controllers share their class names across test applications.
        foreach (['AuthController', 'HomeController'] as $controller) {
            if (!class_exists(config('admin.route.namespace').'\\'.$controller)) {
                require admin_path("Controllers/{$controller}.php");
            }
        }

        require admin_path('routes.php');
        require __DIR__.'/routes.php';
    }

    protected function tearDown(): void
    {
        Admin::$css = Admin::$js = Admin::$script = Admin::$html = [];
        Admin::$style = Admin::$deferredScript = Admin::$headerJs = [];
        parent::tearDown();
    }
}
