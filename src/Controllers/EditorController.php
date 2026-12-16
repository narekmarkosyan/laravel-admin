<?php

declare(strict_types=1);

namespace Encore\Admin\Controllers;

use Closure;
use Encore\Admin\Facades\Admin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Throwable;

class EditorController extends Controller
{
    public function upload(Request $request): JsonResponse
    {
        abort_if(Admin::guard()->guest(), 401);

        $validator = Validator::make($request->all(), [
            'files' => ['required', 'array', 'list', 'max:10'],
            'files.*' => [
                'bail', 'required', 'file', 'max:10240',
                'mimes:jpg,jpeg,png,gif,webp,pdf,doc,docx,xls,xlsx,ppt,pptx,txt',
                function (string $attribute, UploadedFile $file, Closure $fail): void {
                    $extension = $file->extension();
                    $allowed = $extension === 'jpg' ? ['jpg', 'jpeg'] : [$extension];

                    if (!in_array(strtolower($file->getClientOriginalExtension()), $allowed, true)) {
                        $fail('validation.extensions')->translate(['values' => implode(', ', $allowed)]);
                    }
                },
            ],
        ], [], ['files.*' => 'file']);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'data' => ['messages' => $validator->errors()->all()],
                'errors' => $validator->errors(),
            ], 422);
        }

        $disk = Storage::disk(config('admin.upload.disk'));
        $paths = [];
        $items = [];

        try {
            foreach ($validator->validated()['files'] as $file) {
                $isImage = str_starts_with($file->getMimeType(), 'image/');
                $directory = config($isImage ? 'admin.upload.directory.image' : 'admin.upload.directory.file');
                $path = $disk->putFile($directory, $file);
                abort_if($path === false, 500, 'The file could not be saved.');

                $paths[] = $path;
                $items[] = [
                    'file' => $disk->url($path),
                    'name' => $file->getClientOriginalName(),
                    'isImage' => $isImage,
                ];
            }

            return response()->json([
                'success' => true,
                'data' => ['baseurl' => '', 'items' => $items],
            ]);
        } catch (Throwable $exception) {
            $disk->delete($paths);
            throw $exception;
        }
    }
}
