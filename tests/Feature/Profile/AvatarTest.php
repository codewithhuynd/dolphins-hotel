<?php

namespace Tests\Feature\Profile;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AvatarTest extends TestCase
{
    use RefreshDatabase;

    private User $guest;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->guest = User::factory()->create(['full_name' => 'Đức Huy']);
    }

    private function upload(UploadedFile $file)
    {
        return $this->actingAs($this->guest)
            ->from(route('profile.edit'))
            ->post(route('profile.avatar.update'), ['avatar' => $file]);
    }

    public function test_guest_uploads_avatar_and_it_is_shown_on_profile_and_navbar(): void
    {
        $this->upload(UploadedFile::fake()->image('anh-cua-toi.jpg', 300, 300))
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('success', 'Đã cập nhật ảnh đại diện.');

        $path = $this->guest->fresh()->avatar_path;
        $this->assertStringStartsWith('avatars/', $path);
        $this->assertStringNotContainsString('anh-cua-toi', $path);
        Storage::disk('public')->assertExists($path);

        $url = asset('storage/'.$path);
        $this->get(route('profile.edit'))->assertSee($url, false)->assertSee('Xoá ảnh');
        $this->get(route('rooms.index'))->assertSee($url, false);
        $this->get(route('home'))->assertSee($url, false);
    }

    public function test_replacing_avatar_deletes_old_file(): void
    {
        $this->upload(UploadedFile::fake()->image('cu.png', 200, 200));
        $oldPath = $this->guest->fresh()->avatar_path;

        $this->upload(UploadedFile::fake()->image('moi.webp', 200, 200));
        $newPath = $this->guest->fresh()->avatar_path;

        $this->assertNotSame($oldPath, $newPath);
        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($newPath);
    }

    public function test_guest_can_remove_avatar_and_initial_is_shown_again(): void
    {
        $this->upload(UploadedFile::fake()->image('anh.jpg', 200, 200));
        $path = $this->guest->fresh()->avatar_path;

        $this->delete(route('profile.avatar.destroy'))->assertSessionHas('success', 'Đã xoá ảnh đại diện.');

        $this->assertNull($this->guest->fresh()->avatar_path);
        Storage::disk('public')->assertMissing($path);

        $this->get(route('profile.edit'))->assertSee('Đ')->assertDontSee('Xoá ảnh');
    }

    public function test_invalid_files_are_rejected(): void
    {
        $cases = [
            [UploadedFile::fake()->create('tai-lieu.pdf', 100, 'application/pdf'), 'File tải lên phải là ảnh.'],
            [UploadedFile::fake()->image('to-qua.jpg', 300, 300)->size(3000), 'Ảnh đại diện không được lớn hơn 2MB.'],
            [UploadedFile::fake()->image('nho-qua.jpg', 20, 20), 'Ảnh đại diện phải có kích thước từ 64x64 đến 5000x5000 pixel.'],
            [UploadedFile::fake()->image('dong.gif', 200, 200), 'Ảnh đại diện chỉ nhận định dạng JPG, PNG hoặc WEBP.'],
        ];

        foreach ($cases as [$file, $message]) {
            $this->upload($file)->assertSessionHasErrors(['avatar' => $message]);
        }

        $this->assertNull($this->guest->fresh()->avatar_path);
        $this->assertSame([], Storage::disk('public')->allFiles('avatars'));
    }

    public function test_svg_is_rejected_because_it_can_contain_script(): void
    {
        $svg = UploadedFile::fake()->createWithContent(
            'anh.svg',
            '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'
        );

        $this->upload($svg)->assertSessionHasErrors('avatar');
        $this->assertNull($this->guest->fresh()->avatar_path);
    }

    public function test_upload_requires_login_and_guest_role(): void
    {
        $file = UploadedFile::fake()->image('anh.jpg', 200, 200);

        $this->post(route('profile.avatar.update'), ['avatar' => $file])->assertRedirect(route('login'));

        $staff = User::factory()->create(['role' => 'receptionist']);
        $this->actingAs($staff)->post(route('profile.avatar.update'), ['avatar' => $file])->assertForbidden();
    }

    public function test_deleting_account_also_deletes_avatar_file(): void
    {
        $this->upload(UploadedFile::fake()->image('anh.jpg', 200, 200));
        $path = $this->guest->fresh()->avatar_path;

        $this->guest->fresh()->delete();

        Storage::disk('public')->assertMissing($path);
    }
}
