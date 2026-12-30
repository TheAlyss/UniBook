<?php

namespace App\Support;

/** The meetup fields accepted by the REST API (POST /orders, POST /meetups, PUT /meetups/{id}). */
class MeetupInput
{
    /** @param string $time rule that says when "meetup_time" is needed */
    public static function rules(string $time = 'required'): array
    {
        return [
            'meetup_time' => [$time, 'date', 'after:now', 'before:+14 days'],
            'meetup_point' => ['nullable', 'in:' . implode(',', self::points())],
            'place' => ['nullable', 'string', 'min:2', 'max:100'],
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
        ];
    }

    public static function messages(): array
    {
        return [
            'meetup_point.in' => 'Unknown meetup point. Valid points: ' . implode(', ', self::points()) . '.',
            'meetup_time.required_with' => 'Send the meetup time together with the meetup point or starting place.',
            'meetup_time.after' => 'The meetup time must be in the future.',
            'meetup_time.before' => 'The meetup time must be within the next 14 days.',
        ];
    }

    /** Validated API fields -> the array OrderService::setMeetup() expects. */
    public static function forService(array $data): array
    {
        return [
            'meetup_time' => $data['meetup_time'],
            'meetup_point' => $data['meetup_point'] ?? null,
            'from_place' => $data['place'] ?? null,
            'from_lat' => $data['lat'] ?? null,
            'from_lng' => $data['lng'] ?? null,
        ];
    }

    private static function points(): array
    {
        return array_keys(config('unibook.meetup_points'));
    }
}
