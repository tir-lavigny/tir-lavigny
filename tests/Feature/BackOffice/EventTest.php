<?php

namespace Tests\Feature\BackOffice;

use App\Models\Content;
use App\Models\Event;
use App\Models\EventChain;
use App\Models\Location;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EventTest extends TestCase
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

    public function test_can_create_event(): void
    {
        $data = [
            'title' => 'Test Event',
            'start_datetime' => now()->addDays(10)->format('Y-m-d H:i:s'),
            'end_datetime' => now()->addDays(10)->addHours(2)->format('Y-m-d H:i:s'),
            'location_id' => null,
            'template_id' => null,
            'body' => 'Test Event Body',
        ];

        $response = $this->post(route('bo.events.store'), $data);

        $response->assertStatus(302);
        $this->assertDatabaseHas('events', [
            'title' => $data['title'],
            'start_datetime' => $this->toUtc($data['start_datetime']),
            'end_datetime' => $this->toUtc($data['end_datetime']),
        ]);
        $this->assertDatabaseHas('event_contents', [
            'event_id' => Event::sole()->id,
            'body' => $data['body'],
        ]);
    }

    public function test_can_view_event_list(): void
    {
        $response = $this->get(route('events'));

        $response->assertStatus(200);
        $response->assertSee('Events'); // Vérifie que la vue contient "Events"
    }

    public function test_can_view_specific_event(): void
    {
        $event = Event::factory()->create();

        $response = $this->get(route('events.show', $event->id));

        $response->assertStatus(200);
        $response->assertSee($event->title); // Vérifie que le titre de l'événement est visible
    }

    public function test_view_nonexistent_event_returns_404(): void
    {
        $response = $this->get(route('events.show', 9999)); // ID inexistant

        $response->assertStatus(404);
    }

    public function test_guest_is_redirected_to_login_on_event_list(): void
    {
        $this->post('/logout');

        $response = $this->get(route('bo.events.index'));
        $response->assertRedirect('/login');
    }

    public function test_guest_is_redirected_to_login_on_event_show(): void
    {
        $this->post('/logout');

        $event = Event::factory()->create();

        $response = $this->get(route('bo.events.show', $event->id));
        $response->assertRedirect('/login');
    }

    public function test_guest_is_redirected_to_login_on_event_create(): void
    {
        $this->post('/logout');

        $response = $this->get(route('bo.events.create'));
        $response->assertRedirect('/login');
    }

    public function test_guest_is_redirected_to_login_on_event_edit(): void
    {
        $this->post('/logout');

        $event = Event::factory()->create();

        $response = $this->get(route('bo.events.edit', $event->id));
        $response->assertRedirect('/login');
    }

    public function test_guest_is_redirected_to_login_on_event_store(): void
    {
        $this->post('/logout');

        $data = [
            'title' => 'Test Event',
            'start_datetime' => now()->addDays(10)->format('Y-m-d H:i:s'),
            'end_datetime' => now()->addDays(10)->addHours(2)->format('Y-m-d H:i:s'),
            'location_id' => null,
            'template_id' => null,
            'body' => 'Test Event Body',
        ];

        $response = $this->post(route('bo.events.store'), $data);
        $response->assertRedirect('/login');
    }

    public function test_guest_is_redirected_to_login_on_event_update(): void
    {
        $this->post('/logout');

        $event = Event::factory()->create();

        $data = [
            'title' => 'Updated Event',
            'start_datetime' => now()->addDays(10)->format('Y-m-d H:i:s'),
            'end_datetime' => now()->addDays(10)->addHours(2)->format('Y-m-d H:i:s'),
            'location_id' => null,
            'template_id' => null,
            'body' => 'Updated Event Body',
        ];

        $response = $this->put(route('bo.events.update', $event->id), $data);
        $response->assertRedirect('/login');
    }

    public function test_can_update_event(): void
    {
        $event = Event::factory()->create();

        $data = [
            'title' => 'Updated Event',
            'start_datetime' => now()->addDays(10)->format('Y-m-d H:i:s'),
            'end_datetime' => now()->addDays(10)->addHours(2)->format('Y-m-d H:i:s'),
            'location_id' => null,
            'template_id' => null,
            'body' => 'Updated Event Body',
        ];

        $response = $this->put(route('bo.events.update', $event->id), $data);

        $response->assertStatus(302);
        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'title' => $data['title'],
            'start_datetime' => $this->toUtc($data['start_datetime']),
            'end_datetime' => $this->toUtc($data['end_datetime']),
        ]);
        $this->assertDatabaseHas('event_contents', [
            'event_id' => $event->id,
            'body' => $data['body'],
        ]);
    }

    public function test_can_delete_event(): void
    {
        $event = Event::factory()->create();

        $response = $this->delete(route('bo.events.destroy', $event->id));

        $response->assertStatus(302);
        $this->assertDatabaseMissing('events', [
            'id' => $event->id,
        ]);
    }

    public function test_cannot_delete_nonexistent_event(): void
    {
        $response = $this->delete(route('bo.events.destroy', 9999));

        $response->assertStatus(404);
    }

    public function test_title_is_required(): void
    {
        $data = [
            'title' => '',
            'start_datetime' => now()->addDays(10)->format('Y-m-d H:i:s'),
            'end_datetime' => now()->addDays(10)->addHours(2)->format('Y-m-d H:i:s'),
            'location_id' => null,
            'template_id' => null,
            'body' => 'Test Event Body',
        ];

        $response = $this->post(route('bo.events.store'), $data);

        $response->assertSessionHasErrors(['title']);
    }

    public function test_start_datetime_is_required(): void
    {
        $data = [
            'title' => 'Test Event',
            'start_datetime' => '',
            'end_datetime' => now()->addDays(10)->addHours(2)->format('Y-m-d H:i:s'),
            'location_id' => null,
            'template_id' => null,
            'body' => 'Test Event Body',
        ];

        $response = $this->post(route('bo.events.store'), $data);

        $response->assertSessionHasErrors(['start_datetime']);
    }

    public function test_end_datetime_is_after_start_datetime(): void
    {
        $data = [
            'title' => 'Test Event',
            'start_datetime' => now()->addDays(10)->format('Y-m-d H:i:s'),
            'end_datetime' => now()->addDays(9)->format('Y-m-d H:i:s'), // Before start
            'location_id' => null,
            'template_id' => null,
            'body' => 'Test Event Body',
        ];

        $response = $this->post(route('bo.events.store'), $data);

        $response->assertSessionHasErrors(['end_datetime']);
    }

    public function test_location_id_is_nullable(): void
    {
        $data = [
            'title' => 'Test Event',
            'start_datetime' => now()->addDays(10)->format('Y-m-d H:i:s'),
            'end_datetime' => now()->addDays(10)->addHours(2)->format('Y-m-d H:i:s'),
            'location_id' => null,
            'template_id' => null,
            'body' => 'Test Event Body',
        ];

        $response = $this->post(route('bo.events.store'), $data);

        $response->assertStatus(302);
    }

    public function test_template_id_is_nullable(): void
    {
        $data = [
            'title' => 'Test Event',
            'start_datetime' => now()->addDays(10)->format('Y-m-d H:i:s'),
            'end_datetime' => now()->addDays(10)->addHours(2)->format('Y-m-d H:i:s'),
            'location_id' => null,
            'template_id' => null,
            'body' => 'Test Event Body',
        ];

        $response = $this->post(route('bo.events.store'), $data);

        $response->assertStatus(302);
    }

    public function test_body_is_nullable(): void
    {
        $data = [
            'title' => 'Test Event',
            'start_datetime' => now()->addDays(10)->format('Y-m-d H:i:s'),
            'end_datetime' => now()->addDays(10)->addHours(2)->format('Y-m-d H:i:s'),
            'location_id' => null,
            'template_id' => null,
            'body' => null,
        ];

        $response = $this->post(route('bo.events.store'), $data);

        $response->assertStatus(302);
    }

    public function test_start_datetime_is_valid_datetime(): void
    {
        $data = [
            'title' => 'Test Event',
            'start_datetime' => 'invalid-datetime',
            'end_datetime' => now()->addDays(10)->addHours(2)->format('Y-m-d H:i:s'),
            'location_id' => null,
            'template_id' => null,
            'body' => 'Test Event Body',
        ];

        $response = $this->post(route('bo.events.store'), $data);

        $response->assertSessionHasErrors(['start_datetime']);
    }

    public function test_end_datetime_is_valid_datetime(): void
    {
        $data = [
            'title' => 'Test Event',
            'start_datetime' => now()->addDays(10)->format('Y-m-d H:i:s'),
            'end_datetime' => 'invalid-datetime',
            'location_id' => null,
            'template_id' => null,
            'body' => 'Test Event Body',
        ];

        $response = $this->post(route('bo.events.store'), $data);

        $response->assertSessionHasErrors(['end_datetime']);
    }

    public function test_event_title_is_not_unique(): void
    {
        $existingEvent = Event::factory()->create(['title' => 'Unique Event Title']);

        $data = [
            'title' => 'Unique Event Title',
            'start_datetime' => now()->addDays(10)->format('Y-m-d H:i:s'),
            'end_datetime' => now()->addDays(10)->addHours(2)->format('Y-m-d H:i:s'),
            'location_id' => null,
            'template_id' => null,
            'body' => 'Test Event Body',
        ];

        $response = $this->post(route('bo.events.store'), $data);

        $response->assertStatus(302);
        $this->assertDatabaseHas('events', [
            'title' => $data['title'],
        ]);
    }

    public function test_cannot_update_event_with_invalid_data(): void
    {
        $event = Event::factory()->create();

        $data = [
            'title' => '', // Invalid title
            'start_datetime' => 'invalid-datetime', // Invalid start_datetime
            'end_datetime' => 'invalid-datetime', // Invalid end_datetime
        ];

        $response = $this->put(route('bo.events.update', $event->id), $data);

        $response->assertSessionHasErrors(['title', 'start_datetime', 'end_datetime']);
    }

    public function test_index_filters_events_by_search(): void
    {
        Event::factory()->create(['title' => 'Only Matching Event']);
        Event::factory()->create(['title' => 'Non-Matching Event']);

        $response = $this->get(route('bo.events.index', ['search' => 'Only']));

        $response->assertStatus(200);
        $response->assertSee('Matching Event');
        $response->assertDontSee('Non-Matching Event');
    }

    public function test_index_searches_events_without_accents(): void
    {
        Event::factory()->create(['title' => 'Fête annuelle']);
        Event::factory()->create(['title' => 'Tir sportif']);

        $response = $this->get(route('bo.events.index', ['search' => 'fete']));

        $response->assertInertia(fn (Assert $page) => $page
            ->has('paginatedEvents.data', 1)
            ->where('paginatedEvents.data.0.title', 'Fête annuelle')
        );
    }

    public function test_index_filters_events_by_past(): void
    {
        Event::factory()->create(['start_datetime' => now()->subDays(5)]);
        Event::factory()->create(['start_datetime' => now()->addDays(5)]);

        $response = $this->get(route('bo.events.index', ['past' => true]));

        $response->assertStatus(200);
        $response->assertSee(now()->subDays(5)->format('Y-m-d'));
        $response->assertDontSee(now()->addDays(5)->format('Y-m-d'));
    }

    public function test_index_returns_most_recent_past_events_first(): void
    {
        $olderEvent = Event::factory()->create(['start_datetime' => now()->subDays(10)]);
        $newerEvent = Event::factory()->create(['start_datetime' => now()->subDays(2)]);

        $response = $this->get(route('bo.events.index', ['past' => true]));

        $response->assertInertia(fn (Assert $page) => $page
            ->where('paginatedEvents.data.0.id', $newerEvent->id)
            ->where('paginatedEvents.data.1.id', $olderEvent->id)
        );
    }

    public function test_index_filters_events_by_upcoming_by_default(): void
    {
        Event::factory()->create(['start_datetime' => now()->subDays(5)]);
        Event::factory()->create(['start_datetime' => now()->addDays(5)]);

        $response = $this->get(route('bo.events.index'));

        $response->assertStatus(200);
        $response->assertSee(now()->addDays(5)->format('Y-m-d'));
        $response->assertDontSee(now()->subDays(5)->format('Y-m-d'));
    }

    public function test_index_pagination_works(): void
    {
        Event::factory()->count(15)->create();

        $response = $this->get(route('bo.events.index', ['page' => 2]));

        $response->assertStatus(200);
        $response->assertSee('Events');
    }

    public function test_store_creates_event_with_valid_data(): void
    {
        $data = [
            'title' => 'New Event',
            'start_datetime' => now()->addDays(10)->format('Y-m-d H:i:s'),
            'end_datetime' => now()->addDays(10)->addHours(2)->format('Y-m-d H:i:s'),
            'location_id' => null,
            'template_id' => null,
            'body' => 'Event Body',
        ];

        $response = $this->post(route('bo.events.store'), $data);

        $response->assertStatus(302);
        $this->assertDatabaseHas('events', ['title' => 'New Event']);
    }

    public function test_show_displays_event_details(): void
    {
        $event = Event::factory()->create();

        $response = $this->get(route('bo.events.show', $event->id));

        $response->assertStatus(200);
        $response->assertSee($event->title);
    }

    public function test_update_modifies_event_with_valid_data(): void
    {
        $event = Event::factory()->create();

        $data = [
            'title' => 'Updated Event',
            'start_datetime' => now()->addDays(10)->format('Y-m-d H:i:s'),
            'end_datetime' => now()->addDays(10)->addHours(2)->format('Y-m-d H:i:s'),
            'location_id' => null,
            'template_id' => null,
            'body' => 'Updated Body',
        ];

        $response = $this->put(route('bo.events.update', $event->id), $data);

        $response->assertStatus(302);
        $this->assertDatabaseHas('events', ['id' => $event->id, 'title' => 'Updated Event']);
    }

    public function test_destroy_deletes_event(): void
    {
        $event = Event::factory()->create();

        $response = $this->delete(route('bo.events.destroy', $event->id));

        $response->assertStatus(302);
        $this->assertDatabaseMissing('events', ['id' => $event->id]);
    }

    public function test_destroy_fails_for_nonexistent_event(): void
    {
        $response = $this->delete(route('bo.events.destroy', 9999));

        $response->assertStatus(404);
    }

    public function test_store_fails_with_invalid_location_id(): void
    {
        $data = [
            'title' => 'Test Event',
            'start_datetime' => now()->addDays(10)->format('Y-m-d H:i:s'),
            'end_datetime' => now()->addDays(10)->addHours(2)->format('Y-m-d H:i:s'),
            'location_id' => 9999, // Invalid location_id
            'template_id' => null,
            'body' => 'Test Event Body',
        ];

        $response = $this->post(route('bo.events.store'), $data);

        $response->assertSessionHasErrors(['location_id']);
    }

    public function test_store_fails_with_invalid_template_id(): void
    {
        $data = [
            'title' => 'Test Event',
            'start_datetime' => now()->addDays(10)->format('Y-m-d H:i:s'),
            'end_datetime' => now()->addDays(10)->addHours(2)->format('Y-m-d H:i:s'),
            'location_id' => null,
            'template_id' => 9999, // Invalid template_id
            'body' => 'Test Event Body',
        ];

        $response = $this->post(route('bo.events.store'), $data);

        $response->assertSessionHasErrors(['template_id']);
    }

    public function test_store_creates_event_without_end_datetime(): void
    {
        $data = [
            'title' => 'Test Event',
            'start_datetime' => now()->addDays(10)->format('Y-m-d H:i:s'),
            'end_datetime' => null, // No end_datetime
            'location_id' => null,
            'template_id' => null,
            'body' => 'Test Event Body',
        ];

        $response = $this->post(route('bo.events.store'), $data);

        $response->assertStatus(302);
        $this->assertDatabaseHas('events', ['title' => 'Test Event']);
    }

    public function test_store_creates_event_with_valid_template_id(): void
    {
        $content = Content::factory()->create();

        $data = [
            'title' => 'Test Event',
            'start_datetime' => now()->addDays(10)->format('Y-m-d H:i:s'),
            'end_datetime' => now()->addDays(10)->addHours(2)->format('Y-m-d H:i:s'),
            'location_id' => null,
            'template_id' => $content->id,
            'body' => 'Test Event Body',
        ];

        $response = $this->post(route('bo.events.store'), $data);

        $response->assertStatus(302);
        $this->assertDatabaseHas('events', ['content_id' => $content->id]);
    }

    public function test_store_creates_event_with_valid_location_id(): void
    {
        $location = Location::factory()->create();

        $data = [
            'title' => 'Test Event',
            'start_datetime' => now()->addDays(10)->format('Y-m-d H:i:s'),
            'end_datetime' => now()->addDays(10)->addHours(2)->format('Y-m-d H:i:s'),
            'location_id' => $location->id,
            'template_id' => null,
            'body' => 'Test Event Body',
        ];

        $response = $this->post(route('bo.events.store'), $data);

        $response->assertStatus(302);
        $this->assertDatabaseHas('events', ['location_id' => $location->id]);
    }

    public function test_show_fails_for_invalid_event_id(): void
    {
        $response = $this->get(route('bo.events.show', 9999)); // Invalid ID

        $response->assertStatus(404);
    }

    public function test_edit_view_form(): void
    {
        $event = Event::factory()->create();

        $response = $this->get(route('bo.events.edit', $event->id));

        $response->assertStatus(200);
    }

    public function test_edit_fails_for_invalid_event_id(): void
    {
        $response = $this->get(route('bo.events.edit', 9999)); // Invalid ID

        $response->assertStatus(404);
    }

    public function test_update_fails_with_invalid_location_id(): void
    {
        $event = Event::factory()->create();

        $data = [
            'title' => 'Updated Event',
            'start_datetime' => now()->addDays(10)->format('Y-m-d H:i:s'),
            'end_datetime' => now()->addDays(10)->addHours(2)->format('Y-m-d H:i:s'),
            'location_id' => 9999, // Invalid location_id
            'template_id' => null,
            'body' => 'Updated Body',
        ];

        $response = $this->put(route('bo.events.update', $event->id), $data);

        $response->assertSessionHasErrors(['location_id']);
    }

    public function test_update_fails_with_invalid_template_id(): void
    {
        $event = Event::factory()->create();

        $data = [
            'title' => 'Updated Event',
            'start_datetime' => now()->addDays(10)->format('Y-m-d H:i:s'),
            'end_datetime' => now()->addDays(10)->addHours(2)->format('Y-m-d H:i:s'),
            'location_id' => null,
            'template_id' => 9999, // Invalid template_id
            'body' => 'Updated Body',
        ];

        $response = $this->put(route('bo.events.update', $event->id), $data);

        $response->assertSessionHasErrors(['template_id']);
    }

    public function test_update_modifies_event_without_end_datetime(): void
    {
        $event = Event::factory()->create();

        $data = [
            'title' => 'Updated Event',
            'start_datetime' => now()->addDays(10)->format('Y-m-d H:i:s'),
            'end_datetime' => null, // No end_datetime
            'location_id' => null,
            'template_id' => null,
            'body' => 'Updated Body',
        ];

        $response = $this->put(route('bo.events.update', $event->id), $data);

        $response->assertStatus(302);
        $this->assertDatabaseHas('events', ['id' => $event->id, 'title' => 'Updated Event']);
    }

    public function test_update_modifies_event_with_valid_content_id(): void
    {
        $content = Content::factory()->create();
        $event = Event::factory()->create();

        $data = [
            'title' => 'Updated Event',
            'start_datetime' => now()->addDays(10)->format('Y-m-d H:i:s'),
            'end_datetime' => now()->addDays(10)->addHours(2)->format('Y-m-d H:i:s'),
            'location_id' => null,
            'template_id' => $content->id,
            'body' => 'Updated Body',
        ];

        $response = $this->put(route('bo.events.update', $event->id), $data);

        $response->assertStatus(302);
        $this->assertDatabaseHas('events', ['id' => $event->id, 'content_id' => $content->id]);
    }

    public function test_update_modifies_event_with_valid_location_id(): void
    {
        $location = Location::factory()->create();
        $event = Event::factory()->create();

        $data = [
            'title' => 'Updated Event',
            'start_datetime' => now()->addDays(10)->format('Y-m-d H:i:s'),
            'end_datetime' => now()->addDays(10)->addHours(2)->format('Y-m-d H:i:s'),
            'location_id' => $location->id,
            'template_id' => null,
            'body' => 'Updated Body',
        ];

        $response = $this->put(route('bo.events.update', $event->id), $data);

        $response->assertStatus(302);
        $this->assertDatabaseHas('events', ['id' => $event->id, 'location_id' => $location->id]);
    }

    public function test_update_removes_custom_content_when_body_is_null(): void
    {
        $event = Event::factory()->create();
        $event->customContent()->create(['body' => 'Custom Content']);
        $event->save();

        $data = [
            'title' => 'Updated Event',
            'start_datetime' => now()->addDays(10)->format('Y-m-d H:i:s'),
            'end_datetime' => now()->addDays(10)->addHours(2)->format('Y-m-d H:i:s'),
            'location_id' => null,
            'template_id' => null,
            'body' => null, // Remove custom content
        ];

        $response = $this->put(route('bo.events.update', $event->id), $data);

        $response->assertStatus(302);
        $this->assertDatabaseMissing('event_contents', [
            'event_id' => $event->id,
            'body' => 'Custom Content',
        ]);
    }

    public function test_update_chained_event_marks_differing_fields_as_overridden(): void
    {
        $chain = EventChain::factory()->withoutEvents()->create(['title' => 'Chain Title']);
        $event = Event::factory()->create([
            'event_chain_id' => $chain->id,
            'title' => 'Original Event Title',
        ]);

        $data = [
            'title' => 'Manually Changed Title', // differs from chain
            'start_datetime' => now()->addDays(5)->setTime(10, 0)->format('Y-m-d H:i:s'),
            'end_datetime' => now()->addDays(5)->setTime(12, 0)->format('Y-m-d H:i:s'),
            'location_id' => null,
            'template_id' => null,
            'body' => null,
        ];

        $this->put(route('bo.events.update', $event->id), $data)->assertStatus(302);

        $event->refresh();
        $this->assertTrue($event->isFieldOverridden('title'), 'title should be marked as overridden');
    }

    public function test_update_chained_event_clears_override_when_value_matches_chain(): void
    {
        $chain = EventChain::factory()->withoutEvents()->create(['title' => 'Chain Title']);
        $event = Event::factory()->create([
            'event_chain_id' => $chain->id,
            'title' => 'Old Custom Title',
            'overridden_fields' => ['title'],
        ]);

        $data = [
            'title' => 'Chain Title', // now matches chain again
            'start_datetime' => now()->addDays(5)->setTime(10, 0)->format('Y-m-d H:i:s'),
            'end_datetime' => now()->addDays(5)->setTime(12, 0)->format('Y-m-d H:i:s'),
            'location_id' => null,
            'template_id' => null,
            'body' => null,
        ];

        $this->put(route('bo.events.update', $event->id), $data);

        $event->refresh();
        $this->assertFalse($event->isFieldOverridden('title'), 'title override should be cleared when value matches chain');
    }

    public function test_chain_update_does_not_overwrite_manually_edited_chained_event_field(): void
    {
        $chain = EventChain::factory()->withoutEvents()->create(['title' => 'Chain Title']);
        $event = Event::factory()->create([
            'event_chain_id' => $chain->id,
            'title' => 'Manual Title',
            'overridden_fields' => ['title'],
        ]);

        // Update the chain title — the event should NOT be overwritten because 'title' is overridden
        $this->put(route('bo.event-chains.update', $chain), [
            'title' => 'New Chain Title',
            'recurrence_type' => $chain->recurrence_type,
            'interval' => $chain->interval,
            'interval_unit' => $chain->interval_unit,
            'day_of_week' => $chain->day_of_week,
            'day_of_month' => $chain->day_of_month,
            'start_date' => $chain->start_date,
            'end_date' => $chain->end_date,
            'start_time' => $chain->start_time,
            'end_time' => $chain->end_time,
            'location_id' => $chain->location_id,
            'content_id' => $chain->content_id,
            'custom_body' => $chain->custom_body,
            'update_scope' => 'all',
            'from_date' => null,
        ]);

        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'title' => 'Manual Title',
        ]);
    }

    public function test_deleting_from_the_list_returns_to_the_same_page_and_filters(): void
    {
        $event = Event::factory()->create();
        $listUrl = route('bo.events.index', ['page' => 3, 'search' => 'tir', 'past' => 'true']);

        $this->from($listUrl)->delete(route('bo.events.destroy', $event))->assertRedirect($listUrl);
    }

    public function test_deleting_from_the_detail_page_returns_to_the_list(): void
    {
        $event = Event::factory()->create();

        $this->from(route('bo.events.show', $event))
            ->delete(route('bo.events.destroy', $event))
            ->assertRedirect(route('bo.events.index'));
    }

    public function test_index_shows_the_last_page_when_the_requested_one_no_longer_exists(): void
    {
        Event::factory()->count(5)->create([
            'start_datetime' => now()->addWeek(),
            'end_datetime' => now()->addWeek()->addHour(),
        ]);

        $this->get(route('bo.events.index', ['page' => 2]))->assertInertia(fn (Assert $page) => $page
            ->where('paginatedEvents.current_page', 1)
            ->has('paginatedEvents.data', 5)
        );
    }
}
