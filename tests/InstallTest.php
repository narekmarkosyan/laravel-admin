<?php

use Encore\Admin\AdminServiceProvider;

class InstallTest extends TestCase
{
    public function testInstalledDirectories(): void
    {
        $this->assertSame(0, $this->artisan('vendor:publish', ['--provider' => AdminServiceProvider::class]));

        $this->assertDirectoryExists(admin_path());
        $this->assertDirectoryExists(admin_path('Controllers'));

        $this->assertFileExists(admin_path('routes.php'));
        $this->assertFileExists(admin_path('bootstrap.php'));
        $this->assertFileExists(admin_path('Controllers/HomeController.php'));
        $this->assertFileExists(admin_path('Controllers/AuthController.php'));
        $this->assertFileExists(admin_path('Controllers/ExampleController.php'));

        $this->assertFileExists(config_path('admin.php'));
        $this->assertFileExists(database_path('migrations/2016_01_04_173148_create_admin_tables.php'));
        $this->assertFileExists(public_path('vendor/laravel-admin/editor.js'));
        $this->assertFileExists(public_path('vendor/laravel-admin/jodit/jodit.min.js'));
        $this->assertFileExists(public_path('vendor/laravel-admin/jodit/jodit.min.css'));
    }
}
