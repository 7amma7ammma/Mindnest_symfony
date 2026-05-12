<?php

namespace App\Service;

class BookService
{
    private const API_KEY = 'AIzaSyD6OUrtzfMkEuxpIqOD3xb3xNQDIzYQZVg';
    private const API_URL = 'https://www.googleapis.com/books/v1/volumes';
    private const MAX_RESULTS = 5;
    private const TIMEOUT = 5;

    /**
     * Get books by category/query from Google Books API
     * @param string $query The search query (category, topic, etc.)
     * @return list<array{title: string, authors: string, previewLink: string, publishedDate: string, description: string, imageLink: string}>
     */
    public function getBooksByCategory(string $query): array
    {
        $books = [];

        try {
            // Build API URL
            $encodedQuery = urlencode($query);
            $url = self::API_URL . '?q=' . $encodedQuery . 
                   '&maxResults=' . self::MAX_RESULTS . 
                   '&key=' . self::API_KEY;

            // Make API request
            $context = stream_context_create([
                'http' => [
                    'method' => 'GET',
                    'timeout' => self::TIMEOUT,
                    'ignore_errors' => true,
                    'header' => 'User-Agent: MindNest/1.0'
                ],
                'ssl' => [
                    'verify_peer' => false,
                    'verify_peer_name' => false,
                ]
            ]);

            $response = @file_get_contents($url, false, $context);

            if ($response === false) {
                error_log('Google Books API unavailable for query: ' . $query);
                return $this->getFallbackBooks($query);
            }

            $data = json_decode($response, true);

            if (!isset($data['items']) || empty($data['items'])) {
                return $this->getFallbackBooks($query);
            }

            // Parse results
            foreach ($data['items'] as $item) {
                if (!isset($item['volumeInfo'])) {
                    continue;
                }

                $volumeInfo = $item['volumeInfo'];
                $title = $volumeInfo['title'] ?? 'No title';
                
                // Get authors
                $authors = 'Unknown';
                if (isset($volumeInfo['authors']) && is_array($volumeInfo['authors'])) {
                    $authors = implode(', ', $volumeInfo['authors']);
                }

                $previewLink = $volumeInfo['previewLink'] ?? '';
                $publishedDate = $volumeInfo['publishedDate'] ?? 'Unknown';
                $description = $volumeInfo['description'] ?? '';
                $imageLink = $volumeInfo['imageLinks']['thumbnail'] ?? '';

                $books[] = [
                    'title' => $title,
                    'authors' => $authors,
                    'previewLink' => $previewLink,
                    'publishedDate' => $publishedDate,
                    'description' => substr($description, 0, 150) . (strlen($description) > 150 ? '...' : ''),
                    'imageLink' => $imageLink
                ];
            }

        } catch (\Exception $e) {
            error_log('Error fetching books: ' . $e->getMessage());
            return $this->getFallbackBooks($query);
        }

        return !empty($books) ? $books : $this->getFallbackBooks($query);
    }

    /**
     * Fallback books when API fails or no results
     *
     * @return list<array{title: string, authors: string, previewLink: string, publishedDate: string, description: string, imageLink: string}>
     */
    private function getFallbackBooks(string $category): array
    {
        return [
            [
                'title' => 'No books found for "' . htmlspecialchars($category) . '"',
                'authors' => 'N/A',
                'previewLink' => '',
                'publishedDate' => '',
                'description' => 'Try a different search term or category',
                'imageLink' => ''
            ]
        ];
    }
}
