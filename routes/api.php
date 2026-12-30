<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BookController;
use App\Http\Controllers\Api\ListingController;
use App\Http\Controllers\Api\MeetupController;
use App\Http\Controllers\Api\OrderController;
use Illuminate\Support\Facades\Route;

/*
| UniBook REST API (prefix /api).
| Gateway: ForceJsonResponse -> Sanctum token check -> throttle -> controller.
| Every response: { "success": bool, "message": string, "data": ... }
| All integrations are request-response: UniBook calls the external APIs, nothing calls UniBook.
*/

// Public
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('api.login');

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Module A: Scan & Listing (member A)
    Route::post('/listings/scan', [ListingController::class, 'scan'])->middleware('throttle:10,1');
    Route::post('/listings', [ListingController::class, 'store']);
    Route::get('/listings/mine', [ListingController::class, 'mine']); // before /listings/{listing}
    Route::put('/listings/{listing}', [ListingController::class, 'update']);
    Route::delete('/listings/{listing}', [ListingController::class, 'destroy']);

    // Module B: Catalogue (member B)
    Route::get('/listings', [ListingController::class, 'index']);
    Route::get('/listings/{listing}', [ListingController::class, 'show']);
    Route::get('/books', [BookController::class, 'index']);
    Route::post('/books', [BookController::class, 'store'])->middleware('throttle:20,1');
    Route::put('/books/{book}', [BookController::class, 'update']);
    Route::delete('/books/{book}', [BookController::class, 'destroy']);

    // Module C: Orders (member C). Payment is cash at the meetup.
    Route::post('/orders', [OrderController::class, 'store'])->middleware('throttle:20,1');
    Route::get('/orders', [OrderController::class, 'index']);
    Route::get('/orders/{order}', [OrderController::class, 'show']);
    Route::put('/orders/{order}', [OrderController::class, 'update']);
    Route::delete('/orders/{order}', [OrderController::class, 'destroy']);

    // Module D: Maps & Routes (member D)
    Route::get('/meetups/suggest', [MeetupController::class, 'suggest'])->middleware('throttle:20,1');
    Route::get('/meetups/{meetup}/route', [MeetupController::class, 'route'])->middleware('throttle:30,1');
    Route::post('/meetups', [MeetupController::class, 'store'])->middleware('throttle:20,1');
    Route::put('/meetups/{meetup}', [MeetupController::class, 'update'])->middleware('throttle:20,1');
    Route::delete('/meetups/{meetup}', [MeetupController::class, 'destroy']);
});
