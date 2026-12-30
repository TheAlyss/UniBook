<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** UniBook catalogue book schema used by the API. */
class BookResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'author' => $this->author,
            'edition' => $this->edition,
            'publisher' => $this->publisher,
            'published_year' => $this->published_year,
            'isbn' => $this->isbn,
            'cover_url' => $this->coverImageUrl(),
            'cover_source' => $this->cover_source,
            'source' => $this->source,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
