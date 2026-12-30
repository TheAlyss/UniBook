<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\BookRequest;
use App\Models\Book;
use Illuminate\Http\Request;

/**
 * Admin: the UniBook book catalogue (the `books` table searched first by every seller).
 * Used to fix wrong details or covers, e.g. a wrong picture served by Google Books.
 */
class BookController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));

        $books = Book::search($q)
            ->withCount('listings')
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.books.index', compact('books', 'q'));
    }

    public function edit(Book $book)
    {
        return view('admin.books.edit', compact('book'));
    }

    public function update(BookRequest $request, Book $book)
    {
        $book->update($request->bookData());

        return redirect()->route('admin.books.index')->with('success', "\"{$book->title}\" was updated.");
    }

    public function destroy(Book $book)
    {
        $book->delete(); // listings keep their own details; only the catalogue link is removed

        return back()->with('success', "\"{$book->title}\" was removed from the catalogue.");
    }
}
