<?php

namespace App\Policies;

use App\Models\Book;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class BookPolicy
{
    /** The catalogue is shared by every seller, so only admins can change or remove a book. */
    public function update(User $user, Book $book): Response
    {
        return $user->isAdmin()
            ? Response::allow()
            : Response::deny('Only admins can change or delete catalogue books.');
    }

    public function delete(User $user, Book $book): Response
    {
        return $this->update($user, $book);
    }
}
