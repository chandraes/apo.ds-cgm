<?php

namespace Tests\Feature;

use App\Services\PrivateDocument;
use App\Support\Upload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class DocumentAccessTest extends TestCase
{
    public function test_links_are_signed_for_one_file_and_expire_after_ten_minutes(): void
    {
        $this->freezeSecond();
        Storage::fake('local');
        $file = UploadedFile::fake()->createWithContent('nota.pdf', '%PDF-1.4 test');
        $path = PrivateDocument::store($file, 'files/legalitas');
        $other = PrivateDocument::store(UploadedFile::fake()->createWithContent('nota.pdf', '%PDF-1.4 other'), 'files/legalitas');
        $this->assertNotSame($path, $other);
        $url = PrivateDocument::url($path);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(str_replace(basename($path), basename($other), $url))->assertForbidden();
        $this->get(strtok($url, '?'))->assertForbidden();
        $this->get(URL::temporarySignedRoute('documents.open', now()->addMinute(), ['path' => 'public/other.pdf']))->assertNotFound();
        $this->get(URL::signedRoute('documents.open', ['path' => $path]))->assertForbidden();
        $this->travel(599)->seconds();
        $this->get($url)->assertOk();
        $this->travel(1)->seconds();
        $this->get($url)->assertForbidden();
    }

    public function test_file_limits_and_type(): void
    {
        foreach (['logo' => 2048, 'favicon' => 512, 'image' => 5120, 'payment' => 5120, 'pdf' => 10240] as $type => $limit) {
            foreach ([$limit, $limit + 1] as $size) {
                $file = in_array($type, ['pdf', 'payment'])
                    ? UploadedFile::fake()->create('a.pdf', $size, 'application/pdf')
                    : UploadedFile::fake()->image('a.png')->size($size);
                $this->assertSame($size === $limit, Validator::make(['file' => $file], ['file' => Upload::rule($type)])->passes(), $type);
            }
        }
        $bad = UploadedFile::fake()->create('nota.pdf', 1, 'text/plain');
        $this->assertFalse(Validator::make(['file' => $bad], ['file' => Upload::rule('pdf')])->passes());
    }
}
