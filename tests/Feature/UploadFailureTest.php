<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use League\Flysystem\FilesystemException;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Tests\TestCase;

/**
 * On the live server a photo that couldn't be written was accepted as uploaded, and "Save" then
 * failed with "Unable to retrieve the file_size for file at location: livewire-tmp/...".
 * Uploads now wait on a disk that throws, so a failed write shows as a failed upload instead.
 */
class UploadFailureTest extends TestCase
{
    public function test_uploads_wait_on_a_disk_that_reports_failed_writes(): void
    {
        $this->assertSame('uploads-tmp', config('livewire.temporary_file_upload.disk'));
        $this->assertTrue(config('filesystems.disks.uploads-tmp.throw'));
        $this->assertSame(storage_path('app/private'), config('filesystems.disks.uploads-tmp.root'));
        $this->assertSame('livewire-tmp', FileUploadConfiguration::directory());
    }

    public function test_a_failed_write_throws_instead_of_returning_an_empty_path(): void
    {
        $disk = Storage::build([...config('filesystems.disks.uploads-tmp'), 'root' => storage_path('framework/testing/uploads-tmp-check')]);
        $disk->put('blocked', 'a file where a folder should be');

        try {
            $this->expectException(FilesystemException::class);
            $disk->put('blocked/photo.jpg', 'jpeg bytes');
        } finally {
            $disk->delete('blocked');
        }
    }

    public function test_the_upload_error_message_is_readable(): void
    {
        $this->assertStringStartsWith('The file could not be uploaded.', __('validation.uploaded'));
        $this->assertSame('The title field is required.', __('validation.required', ['attribute' => 'title']));
    }
}
