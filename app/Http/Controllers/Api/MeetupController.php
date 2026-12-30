<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\OrderException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\MeetupController as WebMeetupController;
use App\Http\Resources\MeetupResource;
use App\Models\Meetup;
use App\Models\Order;
use App\Services\MapsService;
use App\Services\OrderService;
use App\Support\MeetupInput;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Module D (Maps & Routes, member D): meetups. Uses OpenStreetMap through MapsService.
 */
class MeetupController extends Controller
{
    use ApiResponse;

    public function __construct(private OrderService $orders)
    {
    }

    /** GET /api/meetups/suggest?place=Arau  or  ?lat=..&lng=..  (D: Read) all points sorted by distance */
    public function suggest(Request $request, MapsService $maps)
    {
        $result = WebMeetupController::suggestions($request, $maps);
        $body = $result['body'];
        $message = $body['message'];
        unset($body['message']);

        return $result['status'] === 200 ? $this->ok($body, $message) : $this->fail($message, $result['status']);
    }

    /**
     * POST /api/meetups  (D: Create, Nominatim)
     * Sets (or changes) the meetup for an order. Give "place" (looked up with Nominatim) or lat/lng.
     * Leave out "meetup_point" to get the nearest campus meetup point automatically.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'order_id' => ['required', 'integer', 'exists:orders,id'],
        ] + MeetupInput::rules(), [
            'order_id.exists' => 'This order does not exist.',
        ] + MeetupInput::messages());

        $order = Order::findOrFail($data['order_id']);
        Gate::authorize('view', $order);

        try {
            [$meetup, $created] = $this->orders->setMeetup($order, $request->user(), MeetupInput::forService($data));
        } catch (OrderException $e) {
            return $this->fail($e->getMessage(), $e->status());
        }

        return $this->ok(
            new MeetupResource($meetup),
            ($created ? 'Meetup set at ' : 'Meetup changed to ') . $meetup->name . '.',
            $created ? 201 : 200
        );
    }

    /**
     * PUT /api/meetups/{id}  (D: Update, Nominatim + OSRM)
     * Send only what changes. A new starting place without a "meetup_point" picks the nearest point again.
     */
    public function update(Request $request, Meetup $meetup)
    {
        Gate::authorize('view', $meetup->order);

        $data = $request->validate(MeetupInput::rules('sometimes'), MeetupInput::messages());
        if ($data === []) {
            return $this->fail('Send a new meetup_time, meetup_point, place or lat/lng.', 422);
        }

        $newStart = isset($data['place']) || isset($data['lat']);
        $changes = MeetupInput::forService($data + ['meetup_time' => $meetup->meetup_time]);
        if (! $newStart) {
            $changes['meetup_point'] ??= $meetup->point;
            $changes = ['from_place' => $meetup->from_place, 'from_lat' => $meetup->from_lat, 'from_lng' => $meetup->from_lng] + $changes;
        }

        try {
            [$meetup] = $this->orders->setMeetup($meetup->order, $request->user(), $changes);
        } catch (OrderException $e) {
            return $this->fail($e->getMessage(), $e->status());
        }

        return $this->ok(new MeetupResource($meetup), "Meetup updated: {$meetup->name}.");
    }

    /** DELETE /api/meetups/{id}  (D: Delete) The book stays booked; a new meetup can be set with POST. */
    public function destroy(Request $request, Meetup $meetup)
    {
        Gate::authorize('view', $meetup->order);

        try {
            $this->orders->removeMeetup($meetup, $request->user());
        } catch (OrderException $e) {
            return $this->fail($e->getMessage(), $e->status());
        }

        return $this->ok(null, 'Meetup removed. The book is still booked, so please set a new meetup.');
    }

    /**
     * GET /api/meetups/{id}/route  (D: Read, OSRM)
     * Road distance, travel time and route line from the buyer's starting point
     * (or from ?lat=..&lng=..) to the meetup point.
     */
    public function route(Request $request, Meetup $meetup)
    {
        Gate::authorize('view', $meetup->order);

        $data = $request->validate([
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
        ]);

        try {
            $route = $this->orders->route(
                $meetup,
                isset($data['lat']) ? (float) $data['lat'] : null,
                isset($data['lng']) ? (float) $data['lng'] : null,
            );
        } catch (OrderException $e) {
            return $this->fail($e->getMessage(), $e->status());
        }

        return $this->ok($route, $route['method'] === 'road'
            ? 'Route calculated with OSRM.'
            : 'Route service unavailable: showing straight-line distance.');
    }
}
