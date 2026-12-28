<?php

declare(strict_types=1);

namespace ISBNLab\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use ISBNLab\Api\AuthorsApi;
use ISBNLab\Api\BooksApi;
use ISBNLab\Api\GenresApi;
use ISBNLab\Api\IsbnApi;
use ISBNLab\Api\PublishersApi;
use ISBNLab\Api\SubjectsApi;
use ISBNLab\ApiException;
use ISBNLab\Configuration;
use ISBNLab\Model;
use ISBNLab\PlanRestriction;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

/**
 * Each SDK method against a mocked HTTP client: the request it sends and the
 * typed result it returns. Fixtures are the example responses from the API
 * documentation, in plain JSON.
 */
final class ClientTest extends TestCase
{
    /** @var list<array{request: RequestInterface}> */
    private array $history = [];

    public function testGetBookByIsbn(): void
    {
        $book = (new BooksApi($this->client('book.json'), $this->config()))->getBookByIsbn('9780765302304');

        $this->assertRequest('/api/book/isbn/9780765302304');
        self::assertInstanceOf(Model\Book::class, $book);
        self::assertSame('The Gathering Storm', $book->getTitle());
        self::assertSame(15596406, $book->getId());
        self::assertSame('9780765302304', $book->getIsbn13());
        self::assertSame('Robert Jordan', $book->getAuthors()[0]->getName());
        self::assertInstanceOf(\DateTime::class, $book->getPublishDate());
        self::assertInstanceOf(Model\Series::class, $book->getSeries());
        self::assertSame(12, $book->getSeries()->getNumber());
        self::assertInstanceOf(Model\EditionRef::class, $book->getOtherEditions()[0]);
        self::assertInstanceOf(Model\IsbnDetails::class, $book->getIsbnModel());
    }

    public function testOtherSeriesCarryTheirPreviousAndNextBook(): void
    {
        $book = (new BooksApi($this->client('book.json'), $this->config()))->getBookByIsbn('9780765302304');
        [$story, $companion] = $book->getSeries()->getOtherSeries();

        self::assertInstanceOf(Model\SeriesBook::class, $story->getPreviousBook());
        self::assertSame('9780312873073', $story->getPreviousBook()->getIsbn13());
        self::assertSame(17, $story->getPreviousBook()->getNumber());
        self::assertNull($story->getNextBook());
        // Older records leave both out.
        self::assertNull($companion->getPreviousBook());
        self::assertNull($companion->getNextBook());
    }

    public function testTheEditionCountComesWithEveryBook(): void
    {
        $book = (new BooksApi($this->client('book.json'), $this->config()))->getBookByIsbn('9780765302304');

        self::assertSame(count($book->getOtherEditions()), $book->getOtherEditionsCount());
    }

    public function testAPlanWithoutEditionLinksGetsTheCountAndTheRestrictionHeaders(): void
    {
        $response = new Response(200, [
            'Content-Type' => 'application/json',
            // Lowercase, as they arrive over HTTP/2.
            'x-plan-restricted-fields' => 'otherEditions, previousEdition, nextEdition',
            'x-plan-upgrade' => 'https://www.isbnlab.com/pricing',
        ], (string) file_get_contents(__DIR__.'/fixtures/book-free.json'));

        [$book, $status, $headers] = (new BooksApi($this->client(null, $response), $this->config()))
            ->getBookByIsbnWithHttpInfo('9780765302304');

        self::assertSame(200, $status);
        self::assertNull($book->getOtherEditions());
        self::assertNull($book->getPreviousEdition());
        self::assertNull($book->getNextEdition());
        self::assertSame(2, $book->getOtherEditionsCount());
        self::assertSame(['otherEditions', 'previousEdition', 'nextEdition'], PlanRestriction::fields($headers));
        self::assertTrue(PlanRestriction::isRestricted($headers, 'otherEditions'));
        self::assertFalse(PlanRestriction::isRestricted($headers, 'title'));
        self::assertSame('https://www.isbnlab.com/pricing', PlanRestriction::upgradeUrl($headers));
    }

    public function testGetBooksByIsbnsPostsTheIsbnsAndReturnsTheBooksFound(): void
    {
        $books = (new BooksApi($this->client('books-batch.json'), $this->config()))->getBooksByIsbns(
            new Model\BookBatchRequest(['isbns' => ['9780765302304', '978-0-00-000000-2', '9781234567897']]),
        );

        $this->assertRequest('/api/batch/book', method: 'POST');
        $request = $this->history[0]['request'];
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        self::assertSame(['isbns' => ['9780765302304', '978-0-00-000000-2', '9781234567897']], json_decode((string) $request->getBody(), true));

        // Misses are left out, so match by ISBN, not by position.
        self::assertCount(2, $books);
        self::assertContainsOnlyInstancesOf(Model\Book::class, $books);
        self::assertSame('9780765302304', $books[0]->getIsbn13());
        self::assertSame('9780000000002', $books[1]->getIsbn13());
        self::assertNull($books[0]->getOtherEditions());
        self::assertSame(2, $books[0]->getOtherEditionsCount());
    }

    public function testGetBooksByIsbnsSendsInclude(): void
    {
        (new BooksApi($this->client('books-batch.json'), $this->config()))->getBooksByIsbns(
            new Model\BookBatchRequest(['isbns' => ['9780765302304'], 'include' => ['otherEditions']]),
        );

        self::assertSame(
            ['isbns' => ['9780765302304'], 'include' => ['otherEditions']],
            json_decode((string) $this->history[0]['request']->getBody(), true),
        );
    }

    public function testGetBooksByIsbnsAcceptsMoreIsbnsThanTheDocumentedMaximum(): void
    {
        // Internal tokens may send more than the public 500; the server does the limiting.
        $isbns = array_fill(0, 1000, '9780765302304');
        (new BooksApi($this->client(null, new Response(200, ['Content-Type' => 'application/json'], '[]')), $this->config()))
            ->getBooksByIsbns(new Model\BookBatchRequest(['isbns' => $isbns]));

        self::assertCount(1000, json_decode((string) $this->history[0]['request']->getBody(), true)['isbns']);
    }

    public function testAFullResponseHasNoRestrictedFields(): void
    {
        [, , $headers] = (new BooksApi($this->client('book.json'), $this->config()))->getBookByIsbnWithHttpInfo('9780765302304');

        self::assertSame([], PlanRestriction::fields($headers));
        self::assertNull(PlanRestriction::upgradeUrl($headers));
        self::assertSame(['nextEdition'], PlanRestriction::fields(['X-Plan-Restricted-Fields' => ['nextEdition']]));
    }

    public function testABookWithMostFieldsEmptyStillLoads(): void
    {
        $book = (new BooksApi($this->client('book-sparse.json'), $this->config()))->getBookByIsbn('9780000000002');

        self::assertSame('A Sparse Book', $book->getTitle());
        self::assertNull($book->getRatings());
        self::assertNull($book->getContributors());
        self::assertNull($book->getPublishDate());
        self::assertSame([], $book->getAuthors());
    }

    public function testSearchBooksSendsPagingParameters(): void
    {
        $books = (new BooksApi($this->client('book-search.json'), $this->config()))->searchBooks('gathering storm', 5, 2);

        $this->assertRequest('/api/search/book/gathering%20storm', 'limit=5&page=2&max_results=100');
        self::assertNotEmpty($books);
        self::assertContainsOnlyInstancesOf(Model\Book::class, $books);
    }

    public function testSearchBooksLeavesALargeLimitToTheServer(): void
    {
        // The API clamps limit to its public maximum; the client must not refuse a larger one.
        (new BooksApi($this->client('book-search.json'), $this->config()))->searchBooks('gathering storm', 50);

        $this->assertRequest('/api/search/book/gathering%20storm', 'limit=50&page=1&max_results=100');
    }

    public function testBookCoverAndEditions(): void
    {
        $cover = (new BooksApi($this->client('book-cover.json'), $this->config()))->getBookCoverByIsbn('9780765302304');
        $this->assertRequest('/api/book/cover/isbn/9780765302304');
        self::assertStringStartsWith('https://', $cover->getCovers()[0]);
        self::assertContainsOnlyInstancesOf(Model\CoverSize::class, $cover->getSizes());
        self::assertCount(count($cover->getCovers()), $cover->getSizes());
        self::assertSame($cover->getCovers()[0], $cover->getSizes()[0]->getUrl());
        self::assertStringStartsWith('https://', $cover->getSizes()[0]->getW200());
        self::assertSame('https://covers.isbnlab.com/w800/9780765302304-01.jpg', $cover->getSizes()[1]->getW800());

        $elsewhere = (new BooksApi($this->client('book-cover-elsewhere.json'), $this->config()))->getBookCoverByIsbn('9780765302304');
        self::assertSame('https://example.com/elsewhere.jpg', $elsewhere->getSizes()[1]->getUrl());
        self::assertNull($elsewhere->getSizes()[1]->getW200());
        self::assertNull($elsewhere->getSizes()[1]->getW400());
        self::assertNull($elsewhere->getSizes()[1]->getW800());

        $editions = (new BooksApi($this->client('book-editions.json'), $this->config()))->getEditionsByIsbn('9780765302304');
        $this->assertRequest('/api/editions/isbn/9780765302304');
        self::assertContainsOnlyInstancesOf(Model\EditionRef::class, $editions->getOtherEditions());
    }

    public function testAuthorPublisherSubjectGenre(): void
    {
        $author = (new AuthorsApi($this->client('author.json'), $this->config()))->findAuthor('Robert Jordan');
        $this->assertRequest('/api/author/search/Robert%20Jordan');
        self::assertSame('Robert Jordan', $author->getName());
        self::assertSame(3705408, $author->getId());
        self::assertInstanceOf(Model\AuthorPhoto::class, $author->getPhotos()[0]);
        self::assertSame(330, $author->getPhotos()[0]->getWidth());

        $publishers = (new PublishersApi($this->client('publishers-by-prefix.json'), $this->config()))->getPublishersByPrefix('978-0-7653');
        $this->assertRequest('/api/publisher/prefix/978-0-7653');
        self::assertContainsOnlyInstancesOf(Model\Publisher::class, $publishers);
        self::assertSame(5569, $publishers[0]->getId());
        self::assertSame('978-0-7653', $publishers[0]->getPrefix());

        $subject = (new SubjectsApi($this->client('subject.json'), $this->config()))->getSubject('1');
        $this->assertRequest('/api/subject/1');
        self::assertNotNull($subject->getName());
        self::assertSame(2604, $subject->getId());

        $genre = (new GenresApi($this->client('genre.json'), $this->config()))->findGenre('FIC009000');
        $this->assertRequest('/api/genre/search/FIC009000');
        self::assertNotNull($genre->getBisacCode());
        self::assertSame(1495, $genre->getId());
    }

    public function testIsbnConversion(): void
    {
        $details = (new IsbnApi($this->client('isbn-details.json'), $this->config()))->isbn10ToIsbn13('0765302306');

        $this->assertRequest('/api/isbn/isbn10-to-isbn13/0765302306');
        self::assertSame('9780765302304', $details->getIsbn13());
    }

    public function testAnErrorResponseThrowsApiExceptionWithTheStatus(): void
    {
        $client = $this->client(null, new Response(404, ['Content-Type' => 'application/problem+json'], '{"title":"An error occurred","detail":"Not Found","status":404}'));

        try {
            (new BooksApi($client, $this->config()))->getBookByIsbn('9780000000000');
            self::fail('Expected an ApiException.');
        } catch (ApiException $e) {
            self::assertSame(404, $e->getCode());
            self::assertStringContainsString('Not Found', (string) $e->getResponseBody());
        }
    }

    private function config(): Configuration
    {
        return Configuration::getDefaultConfiguration()->setAccessToken('test-token');
    }

    private function client(?string $fixture, ?Response $response = null): Client
    {
        $response ??= new Response(200, ['Content-Type' => 'application/json'], (string) file_get_contents(__DIR__.'/fixtures/'.$fixture));
        $stack = HandlerStack::create(new MockHandler([$response]));
        $this->history = [];
        $stack->push(Middleware::history($this->history));

        return new Client(['handler' => $stack]);
    }

    private function assertRequest(string $path, string $query = '', string $method = 'GET'): void
    {
        $request = $this->history[0]['request'];
        self::assertSame($method, $request->getMethod());
        self::assertSame('www.isbnlab.com', $request->getUri()->getHost());
        self::assertSame($path, $request->getUri()->getPath());
        if ('' !== $query) {
            self::assertSame($query, $request->getUri()->getQuery());
        }
        self::assertSame('Bearer test-token', $request->getHeaderLine('Authorization'));
        self::assertSame('application/json', $request->getHeaderLine('Accept'));
    }
}
