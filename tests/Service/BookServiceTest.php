<?php

namespace App\Service {
    class BookServiceTestHooks
    {
        public static mixed $fileGetContentsResponse = false;
        public static array $errorLogs = [];

        public static function reset(): void
        {
            self::$fileGetContentsResponse = false;
            self::$errorLogs = [];
        }
    }

    function file_get_contents(string $filename, bool $use_include_path = false, mixed $context = null): string|false
    {
        return BookServiceTestHooks::$fileGetContentsResponse;
    }

    function error_log(string $message, int $message_type = 0, ?string $destination = null, ?string $additional_headers = null): bool
    {
        BookServiceTestHooks::$errorLogs[] = $message;

        return true;
    }
}

namespace App\Tests\Service {
    use App\Service\BookService;
    use App\Service\BookServiceTestHooks;
    use PHPUnit\Framework\TestCase;

    class BookServiceTest extends TestCase
    {
        protected function setUp(): void
        {
            BookServiceTestHooks::reset();
        }

        public function testGetBooksByCategoryReturnsParsedGoogleBooksResults(): void
        {
            $longDescription = str_repeat('A', 160);

            BookServiceTestHooks::$fileGetContentsResponse = json_encode([
                'items' => [
                    [
                        'volumeInfo' => [
                            'title' => 'The Mindful Path',
                            'authors' => ['Author One', 'Author Two'],
                            'previewLink' => 'https://example.com/preview',
                            'publishedDate' => '2024',
                            'description' => $longDescription,
                            'imageLinks' => [
                                'thumbnail' => 'https://example.com/image.jpg',
                            ],
                        ],
                    ],
                    [
                        'volumeInfo' => [
                            'title' => 'Stress Relief Guide',
                            'authors' => ['Jane Doe'],
                            'previewLink' => 'https://example.com/stress',
                            'publishedDate' => '2023',
                            'description' => 'Short description',
                            'imageLinks' => [
                                'thumbnail' => 'https://example.com/stress.jpg',
                            ],
                        ],
                    ],
                ],
            ]);

            $service = new BookService();

            $books = $service->getBooksByCategory('stress management');

            $this->assertCount(2, $books);

            $this->assertSame('The Mindful Path', $books[0]['title']);
            $this->assertSame('Author One, Author Two', $books[0]['authors']);
            $this->assertSame('https://example.com/preview', $books[0]['previewLink']);
            $this->assertSame('2024', $books[0]['publishedDate']);
            $this->assertSame('https://example.com/image.jpg', $books[0]['imageLink']);

            $this->assertSame(153, strlen($books[0]['description']));
            $this->assertStringEndsWith('...', $books[0]['description']);

            $this->assertSame('Stress Relief Guide', $books[1]['title']);
            $this->assertSame('Jane Doe', $books[1]['authors']);
            $this->assertSame('Short description', $books[1]['description']);
        }

        public function testGetBooksByCategoryUsesDefaultValuesWhenFieldsAreMissing(): void
        {
            BookServiceTestHooks::$fileGetContentsResponse = json_encode([
                'items' => [
                    [
                        'volumeInfo' => [
                            'title' => 'Book With Missing Fields',
                        ],
                    ],
                ],
            ]);

            $service = new BookService();

            $books = $service->getBooksByCategory('wellness');

            $this->assertCount(1, $books);

            $this->assertSame('Book With Missing Fields', $books[0]['title']);
            $this->assertSame('Unknown', $books[0]['authors']);
            $this->assertSame('', $books[0]['previewLink']);
            $this->assertSame('Unknown', $books[0]['publishedDate']);
            $this->assertSame('', $books[0]['description']);
            $this->assertSame('', $books[0]['imageLink']);
        }

        public function testGetBooksByCategorySkipsItemsWithoutVolumeInfo(): void
        {
            BookServiceTestHooks::$fileGetContentsResponse = json_encode([
                'items' => [
                    [
                        'id' => 'invalid-item-without-volume-info',
                    ],
                    [
                        'volumeInfo' => [
                            'title' => 'Valid Book',
                            'authors' => ['Valid Author'],
                            'description' => 'Valid description',
                        ],
                    ],
                ],
            ]);

            $service = new BookService();

            $books = $service->getBooksByCategory('mindfulness');

            $this->assertCount(1, $books);
            $this->assertSame('Valid Book', $books[0]['title']);
            $this->assertSame('Valid Author', $books[0]['authors']);
        }

        public function testGetBooksByCategoryReturnsFallbackWhenApiRequestFails(): void
        {
            BookServiceTestHooks::$fileGetContentsResponse = false;

            $service = new BookService();

            $books = $service->getBooksByCategory('stress & calm');

            $this->assertCount(1, $books);
            $this->assertSame('No books found for "stress &amp; calm"', $books[0]['title']);
            $this->assertSame('N/A', $books[0]['authors']);
            $this->assertSame('', $books[0]['previewLink']);
            $this->assertSame('', $books[0]['publishedDate']);
            $this->assertSame('Try a different search term or category', $books[0]['description']);
            $this->assertSame('', $books[0]['imageLink']);

            $this->assertNotEmpty(BookServiceTestHooks::$errorLogs);
            $this->assertStringContainsString('Google Books API unavailable for query: stress & calm', BookServiceTestHooks::$errorLogs[0]);
        }

        public function testGetBooksByCategoryReturnsFallbackWhenApiReturnsNoItems(): void
        {
            BookServiceTestHooks::$fileGetContentsResponse = json_encode([
                'items' => [],
            ]);

            $service = new BookService();

            $books = $service->getBooksByCategory('unknown category');

            $this->assertCount(1, $books);
            $this->assertSame('No books found for "unknown category"', $books[0]['title']);
            $this->assertSame('N/A', $books[0]['authors']);
        }

        public function testGetBooksByCategoryReturnsFallbackWhenJsonHasNoItemsKey(): void
        {
            BookServiceTestHooks::$fileGetContentsResponse = json_encode([
                'kind' => 'books#volumes',
            ]);

            $service = new BookService();

            $books = $service->getBooksByCategory('empty response');

            $this->assertCount(1, $books);
            $this->assertSame('No books found for "empty response"', $books[0]['title']);
        }
    }
}