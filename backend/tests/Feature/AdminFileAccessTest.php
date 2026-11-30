<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\PrivateFileController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Private files in the admin panel follow the staff roles (least privilege):
 * police / chat material for the people who decide disputes (super, finance), a stage-2 details request
 * police report for super only, user-report photos for report handling (super, reviewer), the rest for all staff.
 * The role check runs before the record is looked up, so an id that does not exist gives
 * 403 when the role may not open that type and 404 when it may.
 */
class AdminFileAccessTest extends TestCase
{
    use RefreshDatabase;

    /** type => roles that may open it */
    private const EXPECTED = [
        'deal-photos' => ['super', 'reviewer', 'finance'],
        'shipments' => ['super', 'reviewer', 'finance'],
        'unboxing-videos' => ['super', 'reviewer', 'finance'],
        'dispute-evidence' => ['super', 'reviewer', 'finance'],
        'return-proofs' => ['super', 'finance'],
        'police-reports' => ['super', 'finance'],
        'chat-photos' => ['super', 'finance'],
        'detail-police' => ['super'],
        'report-photos' => ['super', 'reviewer'],
    ];

    public function test_every_file_type_has_an_expected_rule(): void
    {
        $this->assertEqualsCanonicalizing(array_keys(PrivateFileController::DEAL_FILES), array_keys(self::EXPECTED));
    }

    public function test_each_role_opens_only_its_file_types(): void
    {
        foreach (['super' => User::ADMIN_SUPER, 'reviewer' => User::ADMIN_REVIEWER, 'finance' => User::ADMIN_FINANCE] as $name => $role) {
            $this->actingAs(User::factory()->admin($role)->create(), 'web');

            foreach (self::EXPECTED as $type => $allowed) {
                $this->get("/admin/private/{$type}/999999")
                    ->assertStatus(in_array($name, $allowed, true) ? 404 : 403);
            }
        }
    }

    public function test_finance_cannot_open_a_stage_two_police_report(): void
    {
        $this->actingAs(User::factory()->admin(User::ADMIN_FINANCE)->create(), 'web')
            ->get('/admin/private/detail-police/1')
            ->assertForbidden();
    }

    public function test_a_normal_user_opens_nothing(): void
    {
        $this->actingAs(User::factory()->create(), 'web');

        foreach (array_keys(self::EXPECTED) as $type) {
            $this->get("/admin/private/{$type}/1")->assertForbidden();
        }
    }

    public function test_links_are_hidden_from_roles_that_cannot_open_them(): void
    {
        $this->actingAs(User::factory()->admin(User::ADMIN_REVIEWER)->create(), 'web');

        $this->assertNull(\App\Filament\Resources\Deals\DealResource::fileUrl('chat-photos', 1));
        $this->assertNotNull(\App\Filament\Resources\Deals\DealResource::fileUrl('unboxing-videos', 1));
    }
}
