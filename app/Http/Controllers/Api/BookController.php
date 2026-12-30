<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\BookRequest;
use App\Http\Resources\BookResource;
use App\Models\Book;
use App\Services\BookLookupService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;

/**
 * Module B (Catalogue, member B): the book catalogue that every scan searches first.
 * Any student can read it and add a book. Only admins can change or delete a book.
 */
class BookController extends Controller
{
    use ApiResponse;

    private const MAX_RESULTS = 50;

    /** GET /api/books?q=...  (B: Read) "q" matches title, author or ISBN. Newest first. */
    public function index(Request $request)
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $q = trim((string) ($data['q'] ?? ''));

        $books = Book::search($q)->latest()->limit(self::MAX_RESULTS)->get();

        return $this->ok(
            BookResource::collection($books),
            $books->count() . ' ' . str('book')->plural($books->count()) . ($q !== '' ? " matching \"{$q}\"" : '') . '.'
        );
    }

    /**
     * POST /api/books  (B: Create, Google Books -> Open Library)
     * With an ISBN, the details come from the book lookup, because the book is saved under that
     * source's name. The student's own values are used only for what the source does not know.
     * A book that is already in the catalogue is returned with 200 instead of being added twice.
     */
    public function store(BookRequest $request, BookLookupService $lookup)
    {
        $data = $request->bookData();
        $source = 'manual';
        $bookId = null;

        if (! empty($data['isbn'])) {
            $match = $lookup->lookup($data['isbn'])['matches'][0] ?? null;
            if ($match) {
                $source = $match['source_key'];
                $bookId = $match['book_id'] ?? null;
                $found = array_filter(Arr::only($match, ['title', 'author', 'edition', 'publisher', 'published_year']), 'filled');
                // A cover and its source always go together: the student's own cover, or the one found.
                $cover = filled($data['cover_url'] ?? null)
                    ? ['cover_url' => $data['cover_url'], 'cover_source' => $data['cover_source'] ?? null]
                    : ['cover_url' => $match['cover_path'] ?? $match['cover_url'] ?? null, 'cover_source' => $match['cover_source'] ?? null];
                $data = $found + $cover + $data;
            }
        }
        if (empty($data['title'])) {
            return $this->fail('We could not find this ISBN. Please send the title.', 422, [
                'errors' => ['title' => ['The title field is required.']],
            ]);
        }

        $book = $lookup->remember($data, $source, $bookId);

        return $book->wasRecentlyCreated
            ? $this->ok(new BookResource($book), 'Book added to the catalogue.', 201)
            : $this->ok(new BookResource($book), 'This book is already in the catalogue.');
    }

    /** PUT /api/books/{id}  (B: Update, admin only) Only the fields that are sent are changed. */
    public function update(BookRequest $request, Book $book)
    {
        $book->update($request->bookData());

        return $this->ok(new BookResource($book), 'Book updated.');
    }

    /** DELETE /api/books/{id}  (B: Delete, admin only) Listings keep their own copy of the details. */
    public function destroy(Book $book)
    {
        Gate::authorize('delete', $book);
        $book->delete();

        return $this->ok(null, 'Book removed from the catalogue.');
    }
}
