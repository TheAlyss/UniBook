<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesListings;
use Tests\TestCase;

/**
 * REST API: the endpoints that give every module Create, Read, Update and Delete.
 * A: /listings/mine   B: /books   C: DELETE /orders/{id} and booking with a meetup
 * D: PUT and DELETE /meetups/{id}
 */
class ApiCrudTest extends TestCase
{
    use CreatesListings, RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create()->forceFill(['is_admin' => true]);
    }

    private function makeBook(array $overrides = []): Book
    {
        return Book::create($overrides + [
            'title' => 'RESTful Web APIs',
            'author' => 'Leonard Richardson',
            'isbn' => '9781449358068',
            'source' => 'google_books',
        ]);
    }

    private function fakeGoogleBook(): void
    {
        Http::fake(['www.googleapis.com/*' => Http::response(['items' => [['volumeInfo' => [
            'title' => 'RESTful Web APIs',
            'authors' => ['Leonard Richardson'],
            'publisher' => "O'Reilly Media",
            'industryIdentifiers' => [['type' => 'ISBN_13', 'identifier' => '9781449358068']],
        ]]]])]);
    }

    /** Nominatim answers with the position of the given campus meetup point; OSRM is down. */
    private function fakePlaceAt(string $point): void
    {
        $at = config("unibook.meetup_points.{$point}");
        Http::fake([
            'nominatim.openstreetmap.org/*' => Http::response([['lat' => (string) $at['lat'], 'lon' => (string) $at['lng'], 'display_name' => 'Near ' . $point]]),
            'router.project-osrm.org/*' => Http::response([], 500),
        ]);
    }

    // ---- Every new endpoint needs a token ----

    public function test_new_endpoints_need_a_token(): void
    {
        foreach ([
            ['GET', '/api/listings/mine'], ['GET', '/api/books'], ['POST', '/api/books'],
            ['PUT', '/api/books/1'], ['DELETE', '/api/books/1'], ['DELETE', '/api/orders/1'],
            ['PUT', '/api/meetups/1'], ['DELETE', '/api/meetups/1'],
        ] as [$method, $url]) {
            $this->json($method, $url)->assertUnauthorized()->assertJsonPath('success', false);
        }
    }

    // ---- Module A: GET /listings/mine ----

    public function test_my_listings_returns_only_my_listings_in_any_status(): void
    {
        $seller = User::factory()->create();
        $this->makeListing($seller, ['title' => 'Sold book', 'status' => 'sold']);
        $this->makeListing($seller, ['title' => 'Open book']);
        $this->makeListing(overrides: ['title' => 'Not mine']);
        Sanctum::actingAs($seller);

        $response = $this->getJson('/api/listings/mine')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('message', 'You have 2 listings.');

        $this->assertEqualsCanonicalizing(['Sold book', 'Open book'], array_column($response->json('data'), 'title'));
    }

    // ---- Module B: /books ----

    public function test_get_books_searches_title_author_and_isbn(): void
    {
        $this->makeBook();
        $this->makeBook(['title' => 'Calculus', 'author' => 'James Stewart', 'isbn' => '9781285740621']);
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/books')->assertOk()->assertJsonCount(2, 'data');
        foreach (['calculus', 'stewart', '978-1285740621'] as $q) {
            $this->getJson('/api/books?q=' . $q)
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.title', 'Calculus');
        }
    }

    public function test_post_books_with_isbn_fills_details_from_google_books(): void
    {
        $this->fakeGoogleBook();
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/books', ['isbn' => '978-1-4493-5806-8'])
            ->assertCreated()
            ->assertJsonPath('data.title', 'RESTful Web APIs')
            ->assertJsonPath('data.publisher', "O'Reilly Media")
            ->assertJsonPath('data.source', 'google_books');

        $this->assertDatabaseHas('books', ['isbn' => '9781449358068', 'author' => 'Leonard Richardson']);
    }

    public function test_post_books_does_not_add_the_same_book_twice(): void
    {
        $book = $this->makeBook();
        Http::fake();
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/books', ['isbn' => '9781449358068'])
            ->assertOk()
            ->assertJsonPath('data.id', $book->id)
            ->assertJsonPath('message', 'This book is already in the catalogue.');

        $this->assertSame(1, Book::count());
        Http::assertNothingSent();
    }

    public function test_post_books_without_isbn_is_saved_as_a_manual_book(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/books', ['title' => 'Modul Matematik UiTM'])
            ->assertCreated()
            ->assertJsonPath('data.source', 'manual')
            ->assertJsonPath('data.isbn', null);
    }

    public function test_post_books_validation_and_unknown_isbn(): void
    {
        Http::fake(['*' => Http::response([])]);
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/books', [])
            ->assertUnprocessable()->assertJsonValidationErrors(['title'], 'data.errors');
        $this->postJson('/api/books', ['isbn' => '123'])
            ->assertUnprocessable()->assertJsonValidationErrors(['isbn'], 'data.errors');
        $this->postJson('/api/books', ['isbn' => '9781449358068'])
            ->assertUnprocessable()->assertJsonPath('message', 'We could not find this ISBN. Please send the title.');

        $this->assertSame(0, Book::count());
    }

    public function test_admin_updates_only_the_fields_sent(): void
    {
        $book = $this->makeBook(['publisher' => 'Old publisher']);
        Sanctum::actingAs($this->admin());

        $this->putJson("/api/books/{$book->id}", ['publisher' => "O'Reilly Media"])
            ->assertOk()
            ->assertJsonPath('data.publisher', "O'Reilly Media")
            ->assertJsonPath('data.title', 'RESTful Web APIs')
            ->assertJsonPath('data.isbn', '9781449358068');
    }

    public function test_admin_cannot_give_two_books_the_same_isbn(): void
    {
        $this->makeBook();
        $other = $this->makeBook(['title' => 'Calculus', 'isbn' => null]);
        Sanctum::actingAs($this->admin());

        $this->putJson("/api/books/{$other->id}", ['isbn' => '9781449358068'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['isbn'], 'data.errors');
    }

    public function test_admin_deletes_a_book_and_the_listing_keeps_its_details(): void
    {
        $book = $this->makeBook();
        $listing = $this->makeListing(overrides: ['book_id' => $book->id]);
        Sanctum::actingAs($this->admin());

        $this->deleteJson("/api/books/{$book->id}")->assertOk()->assertJsonPath('data', null);

        $this->assertModelMissing($book);
        $this->assertNull($listing->fresh()->book_id);
        $this->assertSame('RESTful Web APIs', $listing->fresh()->title);
        $this->deleteJson("/api/books/{$book->id}")->assertNotFound();
    }

    public function test_students_cannot_change_or_delete_catalogue_books(): void
    {
        $book = $this->makeBook();
        Sanctum::actingAs(User::factory()->create());

        foreach (['PUT', 'DELETE'] as $method) {
            $this->json($method, "/api/books/{$book->id}", ['title' => 'Hacked'])
                ->assertForbidden()
                ->assertJsonPath('message', 'Only admins can change or delete catalogue books.');
        }
        $this->assertSame('RESTful Web APIs', $book->fresh()->title);
    }

    // ---- Module C: booking with a meetup, and DELETE /orders/{id} ----

    public function test_post_orders_with_a_place_also_sets_the_nearest_meetup(): void
    {
        $listing = $this->makeListing();
        $this->fakePlaceAt('mosque');
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/orders', [
            'listing_id' => $listing->id,
            'meetup_time' => now()->addDay()->toIso8601String(),
            'place' => 'Masjid UiTM Arau',
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.meetup.point', 'mosque')
            ->assertJsonPath('data.meetup.from.place', 'Near mosque');

        Http::assertSent(fn ($r) => str_contains($r->url(), 'nominatim') && $r['q'] === 'Masjid UiTM Arau');
    }

    public function test_post_orders_books_nothing_when_the_place_is_unknown(): void
    {
        $listing = $this->makeListing();
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response([])]);
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/orders', [
            'listing_id' => $listing->id,
            'meetup_time' => now()->addDay()->toIso8601String(),
            'place' => 'Atlantis',
        ])->assertNotFound();

        $this->assertSame(0, Order::count());
        $this->assertSame('available', $listing->fresh()->status);
    }

    public function test_post_orders_needs_a_time_when_a_place_is_sent(): void
    {
        $listing = $this->makeListing();
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/orders', ['listing_id' => $listing->id, 'place' => 'Arau'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['meetup_time'], 'data.errors');
    }

    public function test_delete_orders_cancels_the_booking_and_keeps_the_record(): void
    {
        $order = $this->makeOrder();
        Sanctum::actingAs($order->buyer);

        $this->deleteJson("/api/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('message', 'Order cancelled. The book is available again.');

        $this->assertModelExists($order);
        $this->assertSame('available', $order->listing->fresh()->status);

        $this->deleteJson("/api/orders/{$order->id}")
            ->assertStatus(409)
            ->assertJsonPath('message', 'Only booked orders can be cancelled.');
    }

    public function test_strangers_cannot_delete_an_order(): void
    {
        $order = $this->makeOrder();
        Sanctum::actingAs(User::factory()->create());

        $this->deleteJson("/api/orders/{$order->id}")->assertForbidden();
        $this->assertSame('pending', $order->fresh()->status);
    }

    // ---- Module D: PUT and DELETE /meetups/{id} ----

    public function test_put_meetups_changes_only_the_time(): void
    {
        $order = $this->makeOrder(withMeetup: true);
        Http::fake(['router.project-osrm.org/*' => Http::response([], 500)]);
        Sanctum::actingAs($order->buyer);
        $time = now()->addDays(3)->startOfHour();

        $this->putJson("/api/meetups/{$order->meetup->id}", ['meetup_time' => $time->toIso8601String()])
            ->assertOk()
            ->assertJsonPath('data.id', $order->meetup->id)
            ->assertJsonPath('data.point', 'library')
            ->assertJsonPath('data.from.lat', 6.44);

        $this->assertTrue($time->equalTo($order->meetup->fresh()->meetup_time));
    }

    public function test_put_meetups_with_a_new_place_picks_the_nearest_point(): void
    {
        $order = $this->makeOrder(withMeetup: true);
        $time = $order->meetup->meetup_time;
        $this->fakePlaceAt('mosque');
        Sanctum::actingAs($order->seller);

        $this->putJson("/api/meetups/{$order->meetup->id}", ['place' => 'Masjid UiTM Arau'])
            ->assertOk()
            ->assertJsonPath('data.point', 'mosque')
            ->assertJsonPath('data.from.place', 'Near mosque');

        $this->assertTrue($time->equalTo($order->meetup->fresh()->meetup_time));
    }

    public function test_put_meetups_errors(): void
    {
        $order = $this->makeOrder(withMeetup: true);
        $url = "/api/meetups/{$order->meetup->id}";
        Sanctum::actingAs($order->buyer);

        $this->putJson($url, [])->assertUnprocessable();
        $this->putJson($url, ['meetup_time' => now()->subDay()->toIso8601String()])
            ->assertUnprocessable()->assertJsonValidationErrors(['meetup_time'], 'data.errors');
        $this->putJson($url, ['meetup_point' => 'moon'])
            ->assertUnprocessable()->assertJsonValidationErrors(['meetup_point'], 'data.errors');

        Sanctum::actingAs(User::factory()->create());
        $this->putJson($url, ['meetup_point' => 'mosque'])->assertForbidden();
    }

    public function test_delete_meetups_keeps_the_booking(): void
    {
        $order = $this->makeOrder(withMeetup: true);
        Sanctum::actingAs($order->buyer);

        $this->deleteJson("/api/meetups/{$order->meetup->id}")->assertOk()->assertJsonPath('data', null);

        $this->assertNull($order->fresh()->meetup);
        $this->assertSame('pending', $order->fresh()->status);
        $this->assertSame('reserved', $order->listing->fresh()->status);
        $this->actingAs($order->buyer)->get(route('orders.show', $order))->assertOk(); // the website still opens the order
    }

    public function test_meetup_of_a_finished_order_cannot_be_changed_or_deleted(): void
    {
        $order = $this->makeOrder(status: 'completed', withMeetup: true);
        Http::fake(['router.project-osrm.org/*' => Http::response([], 500)]);
        Sanctum::actingAs($order->buyer);

        $this->putJson("/api/meetups/{$order->meetup->id}", ['meetup_point' => 'mosque'])->assertStatus(409);
        $this->deleteJson("/api/meetups/{$order->meetup->id}")->assertStatus(409);
        $this->assertNotNull($order->fresh()->meetup);
    }

    public function test_strangers_cannot_delete_a_meetup(): void
    {
        $order = $this->makeOrder(withMeetup: true);
        Sanctum::actingAs(User::factory()->create());

        $this->deleteJson("/api/meetups/{$order->meetup->id}")->assertForbidden();
    }
}
