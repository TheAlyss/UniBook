# UniBook

A second-hand book marketplace for UiTM Perlis (Arau Campus) students, built for **ICT651 System Integration and Architecture**.

Students sell any used book (textbooks, references, novels, religious books, UiTM modules). A seller takes a photo of the book; UniBook reads the cover and finds the book details from book APIs. Buyers search by title, author, ISBN or course code, book a copy, and meet on campus to pay in cash.

## Team Members

| Name | Role | Module |
| --- | --- | --- |
| Muhamad Aiman Bin Zulmahjedi | Scan, Listing and Admin Developer | A: Scan & Listing, Admin |
| Muhammad Danial Haziq Bin Hermansyah | Catalogue and Search Developer | B: Catalogue |
| Muhammad Ammar Bin Saifuddin | Order Management Developer | C: Orders |
| Meor Zairulafzan Bin Zainal | Maps and Routes Developer | D: Maps & Routes |

## Features

- **Scan & Listing:** photo scan (OCR), book lookup, auto-filled listing form, cover selection.
- **Catalogue:** one search box (title, author, ISBN, course code) with category filter and price sort.
- **Orders:** booking, meetup point and time, order status, seller ratings.
- **Maps & Routes:** campus meetup points sorted by distance, with the route on a map.
- **Admin:** manage users, listings, orders and the book catalogue.
- **REST API** with token authentication for all four modules.

## Architecture

One Laravel application (modular monolith) with four modules behind one gateway (Sanctum tokens, rate limiting, one JSON response format `{success, message, data}`). Each external API is called by exactly one service class in `app/Services`.

| External API | Used for | Service class |
| --- | --- | --- |
| [OCR.space](https://ocr.space/ocrapi) | Reading text from the book photo | `OcrService` |
| [Google Books](https://developers.google.com/books) (fallback [Open Library](https://openlibrary.org/developers/api)) | Book details and covers | `BooksService`, `BookLookupService` |
| [OpenStreetMap](https://www.openstreetmap.org): Nominatim + OSRM | Meetup points, distance and route | `MapsService` |
| [OpenRouter](https://openrouter.ai) (free models) | Labelling the photo text (title, author, edition, publisher) only | `AiMatchService` |

Book lookup order: UniBook's own `books` catalogue → Google Books → Open Library → manual entry.

## Tech stack

Laravel 12 (PHP 8.2), MySQL, Blade + Bootstrap 5, Leaflet, Laravel Sanctum, PHPUnit, Postman.

## Main API endpoints

| Module | Endpoint | Purpose |
| --- | --- | --- |
| Gateway | `POST /api/login`, `POST /api/logout`, `GET /api/me` | Token login |
| A Scan & Listing | `POST /api/listings/scan`, `POST /api/listings`, `GET /api/listings/mine`, `PUT/DELETE /api/listings/{id}` | Photo to book suggestions; create, view, update and delete my own listings |
| B Catalogue | `GET /api/listings?q=&category=`, `GET /api/listings/{id}`, `GET/POST /api/books`, `PUT/DELETE /api/books/{id}` | Search listings; view and add catalogue books (update and delete are for admins only) |
| C Orders | `GET/POST /api/orders`, `GET/PUT/DELETE /api/orders/{id}` | Book (with an optional meetup), view, complete/rate, cancel |
| D Maps & Routes | `GET /api/meetups/suggest`, `GET /api/meetups/{id}/route`, `POST /api/meetups`, `PUT/DELETE /api/meetups/{id}` | Suggested meetup points and route; set, change and remove a meetup |

## User guide

### Seller
1. Register or log in to your account.
2. Go to **Sell a Book** and upload a photo of the book cover (OCR and book lookup will auto-fill the details, or enter them manually).
3. Set the price, condition, and course code (if applicable), then publish the listing.
4. Manage your listings under **My Listings** and mark an order as completed once you meet the buyer and receive cash.

### Buyer
1. Browse or search the catalogue by title, author, ISBN, or course code, and filter by category or sort by price.
2. Open a listing and click *Book* to place an order.
3. Choose a campus meetup point to view the distance and route on the map.
4. Meet on campus to pay in cash, then rate the seller once the order is completed.

### Admin
1. Open the *Admin* dashboard to view overall system activity.
2. Manage users, listings, orders, and the book catalogue from the admin navigation menu.

## Notes

- Payment is cash at the meetup; there is no payment gateway.
- This is a student prototype for coursework.
