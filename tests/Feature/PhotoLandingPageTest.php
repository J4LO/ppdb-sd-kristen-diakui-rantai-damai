<?php

namespace Tests\Feature;

use App\Models\foto;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PhotoLandingPageTest extends TestCase
{
    protected ?User $admin = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::where('role', 'Admin')->first();
    }

    public function test_admin_can_access_landing_page_settings(): void
    {
        $response = $this->actingAs($this->admin)->get(route('photo.pengaturan'));
        $response->assertStatus(200);
        $response->assertSee('Pengaturan Foto Landing Page');
        $response->assertSee('Unggah Foto Baru');
        $response->assertSee('Foto Terkini');
    }

    public function test_admin_can_upload_new_photo(): void
    {
        Storage::fake('public');

        $gifContent = base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
        $file = UploadedFile::fake()->createWithContent('test_banner.gif', $gifContent);

        $response = $this->actingAs($this->admin)->post(route('photo.upload'), [
            'photo' => $file,
        ]);

        $response->assertSessionHas('success');

        $uploaded = foto::where('status', 'Mulai')->latest()->first();
        $this->assertNotNull($uploaded);

        // Clean up
        $uploaded->delete();
    }

    public function test_admin_upload_real_jpeg_converts_to_webp(): void
    {
        $source = public_path('images/original/hero/slide1.jpeg');
        $this->assertFileExists($source);

        $tmp = tempnam(sys_get_temp_dir(), 'ppdb_test_') . '.jpeg';
        copy($source, $tmp);

        $uploadedFile = new UploadedFile($tmp, 'banner.jpeg', 'image/jpeg', null, true);
        $uploaded = null;

        try {
            $response = $this->actingAs($this->admin)->post(route('photo.upload'), [
                'photo' => $uploadedFile,
            ]);

            $response->assertSessionHas('success');

            $uploaded = foto::where('status', 'Mulai')->latest()->first();
            $this->assertNotNull($uploaded);
            $this->assertStringEndsWith('.webp', $uploaded->foto);
            $this->assertTrue(Storage::disk('public')->exists('foto/' . $uploaded->foto));
        } finally {
            if (file_exists($tmp)) {
                @unlink($tmp);
            }
            if ($uploaded) {
                Storage::disk('public')->delete('foto/' . $uploaded->foto);
                $uploaded->delete();
            }
        }
    }
}
