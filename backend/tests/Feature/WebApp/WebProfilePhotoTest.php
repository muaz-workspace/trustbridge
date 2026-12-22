<?php

namespace Tests\Feature\WebApp;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// The profile photo on /app/profile is itself the button to change it.
class WebProfilePhotoTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_shows_the_photo_as_the_change_button(): void
    {
        $user = User::factory()->create(['name' => 'Siti Aminah']);

        $this->actingAs($user)->get('/app/profile')->assertOk()
            ->assertSee('data-avatar-form', false)
            ->assertSee('for="avatar"', false)
            ->assertSee('Add a profile photo')
            ->assertSee('SA') // initials while there is no photo
            ->assertDontSee('Remove photo');
    }

    public function test_picking_a_photo_uploads_it_and_it_can_be_removed(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $this->actingAs($user)->from('/app/profile')
            ->post('/app/profile/avatar', ['avatar' => UploadedFile::fake()->image('me.jpg', 300, 300)])
            ->assertRedirect('/app/profile');
        $this->assertNotNull($user->fresh()->avatar_path);

        $this->actingAs($user)->get('/app/profile')->assertSee('Change profile photo')->assertSee('Remove photo');

        $this->actingAs($user)->from('/app/profile')->delete('/app/profile/avatar')->assertRedirect('/app/profile');
        $this->assertNull($user->fresh()->avatar_path);
    }
}
