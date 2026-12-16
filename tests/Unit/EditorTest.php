<?php

declare(strict_types=1);

use Encore\Admin\AdminServiceProvider;
use Encore\Admin\Auth\Database\Administrator;
use Encore\Admin\Auth\Database\Permission;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Form;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ViewErrorBag;
use Orchestra\Testbench\TestCase;
use Symfony\Component\DomCrawler\Crawler;

class EditorTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [AdminServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.key' => str_repeat('a', 32),
            'admin.bootstrap' => __DIR__.'/../../src/Console/stubs/bootstrap.stub',
            'admin.route.prefix' => 'staff',
            'admin.operation_log.enable' => false,
            'admin.upload.disk' => 'editor',
            'admin.upload.directory.image' => 'photos',
            'admin.upload.directory.file' => 'documents',
        ]);

        Admin::routes();
        Storage::fake('editor', ['url' => 'https://files.example.test/uploads']);
        $this->withHeaders(['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']);
    }

    public function testEditorRendersStoredHtmlAndClassChoicesWithTheConfiguredUploadUrl(): void
    {
        Admin::bootstrap();
        view()->share('errors', new ViewErrorBag());

        $content = '<p class="marker">News &lt;em&gt;</p></textarea><div>More</div>';
        $form = new Form(new Administrator());
        $field = $form->editor('body')->classes(['btn', 'marker'])->value($content);
        $page = new Crawler($field->render());
        $textarea = $page->filter('la-editor textarea[name="body"]');

        $this->assertSame($content, $textarea->text());
        $this->assertSame(url('/staff/editor/upload'), $textarea->attr('data-editor-upload'));
        $this->assertJsonStringEqualsJsonString('["btn","marker"]', $textarea->attr('data-editor-classes'));
        $this->assertContains('vendor/laravel-admin/editor.js', Form::collectFieldAssets()['js']);
    }

    public function testNestedEditorsHaveDistinctIdsAndRestoreInputByRow(): void
    {
        view()->share('errors', new ViewErrorBag());
        request()->setLaravelSession(session()->driver());
        session()->flashInput(['sections' => [['body' => 'First'], ['body' => 'Second']]]);

        $ids = [];
        foreach (['First', 'Second'] as $key => $content) {
            $row = (new Form\NestedForm('sections'))->setKey($key);
            $page = new Crawler($row->editor('body')->render());
            $textarea = $page->filter('textarea');
            $this->assertSame($content, $textarea->text());
            $this->assertSame("sections[$key][body]", $textarea->attr('name'));
            $ids[] = $textarea->attr('id');
        }

        $this->assertNotSame($ids[0], $ids[1]);
    }

    public function testEditorUploadsRequireAdminAuthentication(): void
    {
        $files = [UploadedFile::fake()->create('guide.pdf')];
        $this->post('/staff/editor/upload', ['files' => $files])->assertRedirect('/staff/auth/login');

        config(['admin.auth.excepts' => ['editor/upload']]);
        $this->post('/staff/editor/upload', ['files' => $files])->assertUnauthorized();

        $this->assertSame([], Storage::disk('editor')->allFiles());
    }

    public function testAnAdminWithoutUploadPermissionCannotStoreFiles(): void
    {
        // Skip the database-backed menu on the error page.
        Admin::partialMock()->shouldReceive('content->withError')->andReturn('Access denied');
        $admin = $this->createStub(Administrator::class);
        $admin->method('allPermissions')->willReturn(collect());
        $this->actingAs($admin, 'admin');

        $this->post('/staff/editor/upload', [
            'files' => [UploadedFile::fake()->create('guide.pdf')],
        ])->assertForbidden();

        $this->assertSame([], Storage::disk('editor')->allFiles());
    }

    public function testEditorUploadsImagesAndDocumentsInOrderToTheConfiguredDisk(): void
    {
        $this->signInForUploads();
        $image = new UploadedFile(__DIR__.'/../assets/test.jpg', 'Photo.jpg', 'image/jpeg', null, true);
        $pdf = UploadedFile::fake()->createWithContent('User guide.pdf', "%PDF-1.4\n%%EOF");

        $response = $this->post('/staff/editor/upload', ['files' => [$image, $pdf]])->assertOk();

        $disk = Storage::disk('editor');
        $response->assertJsonPath('success', true)
            ->assertJsonPath('data.baseurl', '')
            ->assertJsonCount(2, 'data.items');

        foreach ([['photos', $image, true], ['documents', $pdf, false]] as $index => [$directory, $file, $isImage]) {
            $paths = $disk->files($directory);
            $this->assertCount(1, $paths);
            $this->assertNotSame($file->getClientOriginalName(), basename($paths[0]));
            $this->assertSame($file->get(), $disk->get($paths[0]));
            $response->assertJsonPath("data.items.$index.file", $disk->url($paths[0]))
                ->assertJsonPath("data.items.$index.name", $file->getClientOriginalName())
                ->assertJsonPath("data.items.$index.isImage", $isImage);
        }
    }

    public function testInvalidEditorUploadsAreRejectedBeforeSavingAnyFiles(): void
    {
        $this->signInForUploads();
        $this->post('/staff/editor/upload')->assertUnprocessable()->assertJsonValidationErrors('files');
        $this->post('/staff/editor/upload', ['files' => array_fill(0, 11, UploadedFile::fake()->create('guide.pdf'))])
            ->assertUnprocessable()->assertJsonValidationErrors('files');
        $this->post('/staff/editor/upload', ['files' => [
            UploadedFile::fake()->create('guide.pdf', 10),
            UploadedFile::fake()->create('page.html', 10, 'application/pdf'),
            UploadedFile::fake()->create('photo.jpg', 10, 'text/html'),
            UploadedFile::fake()->create('large.pdf', 10241),
        ]])->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonCount(3, 'data.messages')
            ->assertJsonValidationErrors(['files.1', 'files.2', 'files.3']);

        $this->assertSame([], Storage::disk('editor')->allFiles());
    }

    public function testStorageFailureRemovesEarlierFilesFromTheSameBatch(): void
    {
        $this->signInForUploads();
        $disk = Storage::disk('editor');
        $disk->put('documents', 'This file prevents the document directory from being created.');

        $this->post('/staff/editor/upload', ['files' => [
            UploadedFile::fake()->create('first.jpg', 10),
            UploadedFile::fake()->create('second.pdf', 10),
        ]])->assertStatus(500);

        $this->assertSame(['documents'], $disk->allFiles());
    }

    private function signInForUploads(): void
    {
        $admin = $this->createStub(Administrator::class);
        $admin->method('allPermissions')->willReturn(collect([
            new Permission(['http_path' => '/editor/upload', 'http_method' => ['POST']]),
        ]));
        $this->actingAs($admin, 'admin');
    }
}
