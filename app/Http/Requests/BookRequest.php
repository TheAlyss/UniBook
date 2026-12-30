<?php

namespace App\Http\Requests;

use App\Models\Book;
use App\Services\BooksService;
use App\Support\Covers;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Validation for the book catalogue (admin page and API).
 *
 * - API create: title may be left out when an ISBN is given (filled from Google Books).
 * - API update (PUT): only the fields that are sent are validated and changed.
 * - Admin page: the title is always required.
 */
class BookRequest extends FormRequest
{
    /** Any student may add a book. Only admins may change one (BookPolicy). */
    public function authorize(): bool|Response
    {
        $book = $this->route('book');

        return $book instanceof Book ? Gate::inspect('update', $book) : true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('isbn')) {
            $this->merge(['isbn' => BooksService::normaliseIsbn((string) $this->input('isbn')) ?? ($this->filled('isbn') ? 'invalid' : null)]);
        }
    }

    public function rules(): array
    {
        $isUpdate = $this->route('book') instanceof Book;
        $title = match (true) {
            ! $isUpdate => 'required_without:isbn',
            $this->is('api/*') => 'sometimes',
            default => 'required',
        };

        $rules = [
            'title' => [$title, 'filled', 'string', 'max:255'],
            'author' => ['nullable', 'string', 'max:255'],
            'edition' => ['nullable', 'string', 'max:50'],
            'publisher' => ['nullable', 'string', 'max:255'],
            'published_year' => ['nullable', 'digits:4'],
            'isbn' => ['nullable', 'regex:/^(97[89]\d{10}|\d{9}[\dX])$/'],
            'cover_url' => ['nullable', 'string', 'max:255', function ($attribute, $value, $fail) {
                $isHttps = filter_var($value, FILTER_VALIDATE_URL) && str_starts_with($value, 'https://');
                if (! $isHttps && ! Covers::isStoredPhoto($value)) {
                    $fail('The cover must be an https image link or a photo uploaded to UniBook.');
                }
            }],
            'cover_source' => ['nullable', Rule::in(Covers::SOURCES)],
        ];

        if ($isUpdate) {
            $rules['isbn'][] = Rule::unique('books', 'isbn')->ignore($this->route('book')->id);
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'title.required_without' => 'The title field is required when no ISBN is given.',
            'isbn.regex' => 'The ISBN must be a valid ISBN-10 or ISBN-13.',
            'isbn.unique' => 'Another catalogue book already has this ISBN.',
        ];
    }

    /** Validated data mapped to the books table columns. */
    public function bookData(): array
    {
        $data = $this->validated();

        if (array_key_exists('cover_url', $data) && blank($data['cover_url'])) {
            $data['cover_source'] = null; // no cover -> placeholder
        }

        return $data;
    }
}
