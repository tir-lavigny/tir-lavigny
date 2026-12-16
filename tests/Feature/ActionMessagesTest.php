<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Location;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ActionMessagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);
    }

    public function test_success_message_is_delivered_once_to_the_next_page(): void
    {
        $location = Location::factory()->create();

        $this->from(route('locations.index'))
            ->followingRedirects()
            ->delete(route('locations.destroy', $location))
            ->assertInertia(fn (Assert $page) => $page->hasFlash('success', 'Lieu supprimé avec succès')->missingFlash('error'));

        $this->get(route('locations.index'))
            ->assertInertia(fn (Assert $page) => $page->missingFlash('success'));
    }

    public function test_refused_action_delivers_only_the_reason(): void
    {
        $location = Location::factory()->create();
        Event::factory()->create(['location_id' => $location->id]);

        $this->from(route('locations.index'))
            ->followingRedirects()
            ->delete(route('locations.destroy', $location))
            ->assertInertia(fn (Assert $page) => $page
                ->hasFlash('error', 'Impossible de supprimer ce lieu car il est associé à des événements.')
                ->missingFlash('success')
            );
    }
}
