# Changelog

Releases of `isbnlab/isbnlab-php` (Packagist). Each version supports the ISBNLab API version given; the API's own changes are listed in its [documentation](https://www.isbnlab.com/api-information).

## 0.8.0 (2026-12-29, API 2.3.0)

Generated with OpenAPI Generator 7.29.0 (before: 7.14.0).

- An asynchronous call that fails without a response (no connection, a timeout) now rejects with an `ApiException` instead of a PHP error.
- `Configuration` has `setCertFile()` and `setKeyFile()`, for a client certificate.
- Nothing renamed or removed.

## 0.7.0 (2026-12-28, API 2.3.0)

Additions only, nothing renamed or removed.

- Each entry in a book's `getOtherSeries()` has `previousBook` and `nextBook` (`getPreviousBook()`, `getNextBook()`): the `SeriesBook` before and after this one in that series, null when there is none.

## 0.6.0 (2026-12-08, API 2.2.0)

Additions only, nothing renamed or removed.

- `Author`, `Publisher`, `Subject` and `Genre` have an integer `id`, so a `find...()` result can be followed to the `get...()` method of its type.
- `getPublishersByPrefix()` takes a registrant prefix with or without hyphens (`978-0-7653`, `97807653`) or a whole ISBN; each publisher in the result carries the prefix that matched.

## 0.5.0 (2026-12-07, API 2.1.0)

- `searchBooks()` returns up to 10 books a page as short records (id, ISBNs, work ID, title, authors, covers, link; other fields null); get full books with `getBookByIsbn()` or `getBooksByIsbns()`.
- The client no longer refuses a `limit` above 10 locally: the server applies the plan's cap.

## 0.4.0 (2026-11-25)

- `getBooksByIsbns()`: several books by ISBN in one request (up to 25 ISBNs on Standard, 100 on Pro, 500 on Business).

## 0.3.0 (2026-11-16)

- Books carry `otherEditionsCount`, and covers carry `sizes`.
- Helpers for the plan headers that name fields left out on a lower plan: `ISBNLab\PlanRestriction`.

## 0.2.1 (2026-11-11)

- First release (the same code as 0.2.0, republished after a history rewrite).
