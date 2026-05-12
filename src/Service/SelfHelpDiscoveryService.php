<?php

namespace App\Service;

use Symfony\Contracts\HttpClient\HttpClientInterface;

class SelfHelpDiscoveryService
{
    private const TARGET_DISCOVERY_LINKS = 12;
    private const DEFAULT_QUERIES = [
        'mindfulness',
        'anxiety management',
        'stress management',
        'sleep hygiene',
        'self compassion',
        'resilience',
        'burnout recovery',
        'cognitive behavioral therapy',
    ];

    private const SEARCH_ENDPOINT = 'https://duckduckgo.com/html/';
    private const BRAVE_SEARCH_ENDPOINT = 'https://search.brave.com/search';
    private const BING_RSS_ENDPOINT = 'https://www.bing.com/search';
    private const READER_PROXY_PREFIX = 'https://r.jina.ai/http://';

    /**
     * @var list<array{title:string,description:string,sourceUrl:string,imageUrl:?string,type:string,category:string,keywords:list<string>}>
     */
    private const CURATED_FALLBACKS = [
        [
            'title' => 'Breathing exercises for stress',
            'description' => 'A practical self-help resource with simple breathing techniques for calming the body during stress.',
            'sourceUrl' => 'https://www.nhs.uk/mental-health/self-help/guides-tools-and-activities/breathing-exercises-for-stress/',
            'imageUrl' => null,
            'type' => 'Article',
            'category' => 'Stress',
            'keywords' => ['stress', 'anxiety', 'breathing', 'panic', 'mindfulness'],
        ],
        [
            'title' => 'Mindfulness for your mental wellbeing',
            'description' => 'An accessible guide to mindfulness and how paying attention to the present moment can support mental wellbeing.',
            'sourceUrl' => 'https://www.nhs.uk/mental-health/self-help/tips-and-support/mindfulness/',
            'imageUrl' => null,
            'type' => 'Article',
            'category' => 'Mindfulness',
            'keywords' => ['mindfulness', 'wellbeing', 'stress', 'anxiety', 'self help'],
        ],
        [
            'title' => 'Tips to reduce stress',
            'description' => 'A gentle collection of practical habits for noticing stress, creating space, and getting support.',
            'sourceUrl' => 'https://www.mentalhealth.org.uk/explore-mental-health/publications/how-manage-and-reduce-stress',
            'imageUrl' => null,
            'type' => 'Article',
            'category' => 'Stress',
            'keywords' => ['stress', 'burnout', 'resilience', 'coping'],
        ],
        [
            'title' => 'How to sleep better',
            'description' => 'Simple sleep hygiene guidance for building a calmer evening routine and improving rest.',
            'sourceUrl' => 'https://www.mentalhealth.org.uk/explore-mental-health/publications/how-sleep-better',
            'imageUrl' => null,
            'type' => 'Article',
            'category' => 'Sleep',
            'keywords' => ['sleep', 'sleep hygiene', 'stress', 'wellbeing'],
        ],
        [
            'title' => 'Managing panic attacks',
            'description' => 'Clear self-help guidance for recognizing panic symptoms and using grounding steps during intense anxiety.',
            'sourceUrl' => 'https://www.nhs.uk/mental-health/conditions/panic-disorder/',
            'imageUrl' => null,
            'type' => 'Article',
            'category' => 'Anxiety',
            'keywords' => ['panic', 'anxiety', 'breathing', 'grounding'],
        ],
        [
            'title' => 'Self-compassion exercises',
            'description' => 'Short practices that help soften self-criticism and build a kinder inner response during difficult moments.',
            'sourceUrl' => 'https://self-compassion.org/category/exercises/',
            'imageUrl' => null,
            'type' => 'Article',
            'category' => 'Self-compassion',
            'keywords' => ['self compassion', 'self-care', 'emotional', 'resilience'],
        ],
    ];

    /** @var array<string, array{title:string,description:string}> */
    private array $candidateHints = [];

    /** @var list<string> */
    private const MENTAL_HEALTH_KEYWORDS = [
        'mental health',
        'wellbeing',
        'well-being',
        'mindfulness',
        'meditation',
        'anxiety',
        'stress',
        'burnout',
        'depression',
        'emotional regulation',
        'coping',
        'therapy',
        'counseling',
        'counselling',
        'cbt',
        'self help',
        'self-help',
        'self care',
        'self-care',
        'sleep hygiene',
        'panic',
        'trauma',
        'resilience',
        'emotional',
    ];

    /** @var list<string> */
    private const IRRELEVANT_KEYWORDS = [
        'tor browser',
        'anonymity',
        'encryption',
        'cybersecurity',
        'vpn',
        'casino',
        'betting',
        'gambling',
        'smartwatch',
        'smartphone',
        'android app',
        'iphone app',
        'crypto',
        'blockchain',
        'forex',
        'stock tips',
        'coupon',
        'discount',
        'deal',
        'shopping',
        'ecommerce',
        'car review',
        'gaming',
        'laptop',
    ];

    public function __construct(private readonly HttpClientInterface $httpClient)
    {
    }

    /**
     * @param list<string> $queries
     * @return array{
     *     title:string,
     *     description:string,
     *     sourceUrl:string,
     *     imageUrl:?string,
     *     type:string,
     *     category:string,
        *     query:string,
        *     discoveryMode:string
     * }
     */
    /**
     * @param list<string> $queries
     * @param list<string> $recentDomains
     * @return array{
     *     title:string,
     *     description:string,
     *     sourceUrl:string,
     *     imageUrl:?string,
     *     type:string,
     *     category:string,
     *     query:string,
     *     discoveryMode:string
     * }
     */
    public function fetchRandomSuggestion(array $queries = [], array $recentDomains = []): array
    {
        $pool = array_values(array_filter(array_map(
            static fn (string $query): string => trim($query),
            $queries !== [] ? $queries : self::DEFAULT_QUERIES
        ), static fn (string $query): bool => $query !== ''));

        if ($pool === []) {
            $pool = self::DEFAULT_QUERIES;
        }

        $recentDomains = array_values(array_filter(array_map(
            static fn (string $domain): string => mb_strtolower(trim($domain)),
            $recentDomains
        ), static fn (string $domain): bool => $domain !== ''));

        $query = mb_strtolower($pool[random_int(0, count($pool) - 1)]);

        $discovery = $this->discoverUrlsForQuery($query);
        $discoveredUrls = $this->prioritizeUrlsByFreshDomain($discovery['urls'], $recentDomains);
        if ($discoveredUrls === []) {
            return $this->pickCuratedFallback($query, $recentDomains);
        }

        shuffle($discoveredUrls);
        foreach ($discoveredUrls as $url) {
            $page = $this->extractPageMetadata($url, $query);
            if ($page === null) {
                continue;
            }

            return [
                'title' => $page['title'],
                'description' => mb_substr($page['description'], 0, 255),
                'sourceUrl' => $url,
                'imageUrl' => $page['imageUrl'],
                'type' => 'Article',
                'category' => $this->deriveCategory($query),
                'query' => $query,
                'discoveryMode' => $discovery['mode'],
            ];
        }

        // Fallback: use only discovered URLs whose search-result hints still pass the mental-health gate.
        foreach ($discoveredUrls as $fallbackUrl) {
            if ($fallbackUrl === '') {
                continue;
            }

            $hintTitle = trim((string) ($this->candidateHints[$fallbackUrl]['title'] ?? ''));
            $hintDescription = trim((string) ($this->candidateHints[$fallbackUrl]['description'] ?? ''));
            $fallbackTitle = $hintTitle !== '' ? $hintTitle : $this->extractTitleFromUrl($fallbackUrl);
            $fallbackDescription = $hintDescription !== '' ? $hintDescription : 'Source discovered, but detailed page extraction is unavailable right now.';

            if (!$this->passesMentalHealthGate($query, $fallbackTitle, $fallbackDescription, $fallbackUrl)) {
                continue;
            }

            if ($fallbackTitle === '') {
                $fallbackTitle = 'Self-help resource';
            }

            return [
                'title' => mb_substr($fallbackTitle, 0, 200),
                'description' => mb_substr($fallbackDescription, 0, 255),
                'sourceUrl' => $fallbackUrl,
                'imageUrl' => null,
                'type' => 'Article',
                'category' => $this->deriveCategory($query),
                'query' => $query,
                'discoveryMode' => $discovery['mode'] . '_url_only',
            ];
        }

        return $this->pickCuratedFallback($query, $recentDomains);
    }

    /**
     * @param list<string> $recentDomains
     * @return array{
     *     title:string,
     *     description:string,
     *     sourceUrl:string,
     *     imageUrl:?string,
     *     type:string,
     *     category:string,
     *     query:string,
     *     discoveryMode:string
     * }
     */
    private function pickCuratedFallback(string $query, array $recentDomains = []): array
    {
        $normalizedQuery = mb_strtolower(trim($query));
        $ranked = [];

        foreach (self::CURATED_FALLBACKS as $fallback) {
            $score = 0;
            foreach ($fallback['keywords'] as $keyword) {
                if ($normalizedQuery !== '' && str_contains($normalizedQuery, $keyword)) {
                    $score += 3;
                }
            }

            if ($fallback['category'] === $this->deriveCategory($normalizedQuery)) {
                $score += 2;
            }

            $domain = $this->extractUrlDomain($fallback['sourceUrl']);
            if ($domain !== '' && in_array($domain, $recentDomains, true)) {
                $score -= 2;
            }

            $ranked[] = ['score' => $score, 'fallback' => $fallback];
        }

        usort($ranked, static fn (array $left, array $right): int => $right['score'] <=> $left['score']);
        $bestScore = $ranked[0]['score'];
        $bestMatches = array_filter($ranked, static fn (array $item): bool => $item['score'] === $bestScore);
        $selected = $bestMatches[random_int(0, max(0, count($bestMatches) - 1))]['fallback'] ?? self::CURATED_FALLBACKS[0];

        return [
            'title' => $selected['title'],
            'description' => $selected['description'],
            'sourceUrl' => $selected['sourceUrl'],
            'imageUrl' => $selected['imageUrl'],
            'type' => $selected['type'],
            'category' => $selected['category'],
            'query' => $normalizedQuery !== '' ? $normalizedQuery : 'self-help',
            'discoveryMode' => 'curated_fallback',
        ];
    }

    /**
     * @param list<string> $urls
     * @param list<string> $recentDomains
     * @return list<string>
     */
    private function prioritizeUrlsByFreshDomain(array $urls, array $recentDomains): array
    {
        if ($urls === [] || $recentDomains === []) {
            return $urls;
        }

        $fresh = [];
        $recent = [];

        foreach ($urls as $url) {
            $domain = $this->extractUrlDomain($url);
            if ($domain !== '' && in_array($domain, $recentDomains, true)) {
                $recent[] = $url;
                continue;
            }

            $fresh[] = $url;
        }

        return $fresh !== [] ? array_merge($fresh, $recent) : $urls;
    }

    private function extractUrlDomain(string $url): string
    {
        $host = mb_strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($host === '') {
            return '';
        }

        return preg_replace('~^www\.~', '', $host) ?? $host;
    }

    /**
     * @return array{urls:list<string>,mode:string}
     */
    private function discoverUrlsForQuery(string $query): array
    {
        $this->candidateHints = [];
        $urls = [];
        $searchQueries = $this->buildSearchQueries($query);

        foreach ($searchQueries as $searchQuery) {
            foreach ($this->discoverUrlsFromDuckDuckGo($searchQuery) as $url) {
                if ($this->isAllowedExternalUrl($url)) {
                    $urls[$url] = $url;
                }
                if (count($urls) >= self::TARGET_DISCOVERY_LINKS) {
                    break 2;
                }
            }

            foreach ($this->discoverUrlsFromBraveSearch($searchQuery) as $url) {
                if ($this->isAllowedExternalUrl($url)) {
                    $urls[$url] = $url;
                }
                if (count($urls) >= self::TARGET_DISCOVERY_LINKS) {
                    break 2;
                }
            }

            foreach ($this->discoverUrlsFromBingRss($searchQuery) as $url) {
                if ($this->isAllowedExternalUrl($url)) {
                    $urls[$url] = $url;
                }
                if (count($urls) >= self::TARGET_DISCOVERY_LINKS) {
                    break 2;
                }
            }
        }

        return [
            'urls' => array_values($urls),
            'mode' => 'search_crawl',
        ];
    }

    /**
     * @return list<string>
     */
    private function buildSearchQueries(string $query): array
    {
        $base = trim($query);

        return [
            sprintf('%s mental health mindfulness anxiety therapy self help article', $base),
            sprintf('%s mental health coping wellbeing article', $base),
            sprintf('%s anxiety stress management cbt self help', $base),
        ];
    }

    /**
     * @return list<string>
     */
    private function discoverUrlsFromDuckDuckGo(string $searchQuery): array
    {
        try {
            $response = $this->httpClient->request('GET', self::SEARCH_ENDPOINT, [
                'query' => [
                    'q' => $searchQuery,
                ],
                'headers' => [
                    'User-Agent' => 'MindNestCrawler/1.0 (+https://mindnest.local)',
                    'Accept' => 'text/html,application/xhtml+xml',
                ],
                'timeout' => 9.0,
                'max_duration' => 9.0,
            ]);

            $html = (string) $response->getContent(false);
        } catch (\Throwable) {
            return [];
        }

        if ($html === '') {
            return [];
        }

        preg_match_all('~<a[^>]+href=["\']([^"\']+)["\'][^>]*>(.*?)</a>~is', $html, $matches, PREG_SET_ORDER);
        if ($matches === []) {
            return [];
        }

        $urls = [];
        foreach ($matches as $match) {
            $rawLink = (string) $match[1];
            $anchorText = trim(html_entity_decode(strip_tags($match[2]), ENT_QUOTES | ENT_HTML5));

            $url = $this->normalizeSearchResultUrl($rawLink);
            if ($url === null || !$this->isAllowedExternalUrl($url)) {
                continue;
            }

            if ($anchorText !== '') {
                $this->candidateHints[$url] = [
                    'title' => mb_substr($anchorText, 0, 200),
                    'description' => $this->candidateHints[$url]['description'] ?? '',
                ];
            }

            $urls[$url] = $url;
            if (count($urls) >= 25) {
                break;
            }
        }

        return array_values($urls);
    }

    /**
     * @return list<string>
     */
    private function discoverUrlsFromBraveSearch(string $searchQuery): array
    {
        try {
            $response = $this->httpClient->request('GET', self::BRAVE_SEARCH_ENDPOINT, [
                'query' => [
                    'q' => $searchQuery,
                    'source' => 'web',
                ],
                'headers' => [
                    'User-Agent' => 'MindNestCrawler/1.0 (+https://mindnest.local)',
                    'Accept' => 'text/html,application/xhtml+xml',
                ],
                'timeout' => 9.0,
                'max_duration' => 9.0,
            ]);
            $html = (string) $response->getContent(false);
        } catch (\Throwable) {
            return [];
        }

        if ($html === '') {
            return [];
        }

        preg_match_all('~<a[^>]+href=["\'](https?://[^"\']+)["\'][^>]*>(.*?)</a>~is', $html, $matches, PREG_SET_ORDER);
        if ($matches === []) {
            return [];
        }

        $urls = [];
        foreach ($matches as $match) {
            $rawLink = (string) $match[1];
            $anchorText = trim(html_entity_decode(strip_tags($match[2]), ENT_QUOTES | ENT_HTML5));

            $url = trim(html_entity_decode($rawLink, ENT_QUOTES | ENT_HTML5));
            if ($url === '' || !$this->isAllowedExternalUrl($url)) {
                continue;
            }

            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            if ($host === 'search.brave.com' || $host === 'cdn.search.brave.com' || $host === 'imgs.search.brave.com' || $host === 'tiles.search.brave.com') {
                continue;
            }

            if ($anchorText !== '') {
                $this->candidateHints[$url] = [
                    'title' => mb_substr($anchorText, 0, 200),
                    'description' => $this->candidateHints[$url]['description'] ?? '',
                ];
            }

            $urls[$url] = $url;
            if (count($urls) >= 25) {
                break;
            }
        }

        return array_values($urls);
    }

    /**
     * @return list<string>
     */
    private function discoverUrlsFromBingRss(string $searchQuery): array
    {
        try {
            $response = $this->httpClient->request('GET', self::BING_RSS_ENDPOINT, [
                'query' => [
                    'format' => 'rss',
                    'q' => $searchQuery,
                ],
                'headers' => [
                    'User-Agent' => 'MindNestCrawler/1.0 (+https://mindnest.local)',
                    'Accept' => 'application/rss+xml,application/xml,text/xml',
                ],
                'timeout' => 9.0,
                'max_duration' => 9.0,
            ]);
            $xml = (string) $response->getContent(false);
        } catch (\Throwable) {
            return [];
        }

        if ($xml === '') {
            return [];
        }

        preg_match_all(
            '~<item>[\s\S]*?<title>(.*?)</title>[\s\S]*?<link>(.*?)</link>[\s\S]*?<description>(.*?)</description>[\s\S]*?</item>~i',
            $xml,
            $items,
            PREG_SET_ORDER
        );

        if ($items === []) {
            return [];
        }

        $urls = [];
        foreach ($items as $item) {
            $rawTitle = (string) $item[1];
            $rawLink = (string) $item[2];
            $rawDescription = (string) $item[3];

            $url = trim(html_entity_decode($rawLink, ENT_QUOTES | ENT_HTML5));
            if ($url === '' || !$this->isAllowedExternalUrl($url)) {
                continue;
            }

            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            if ($host === 'www.bing.com' || $host === 'bing.com') {
                continue;
            }

            $title = trim(html_entity_decode(strip_tags($rawTitle), ENT_QUOTES | ENT_HTML5));
            $description = trim(html_entity_decode(strip_tags($rawDescription), ENT_QUOTES | ENT_HTML5));
            if ($title !== '' || $description !== '') {
                $this->candidateHints[$url] = [
                    'title' => mb_substr($title, 0, 200),
                    'description' => mb_substr($description, 0, 500),
                ];
            }

            $urls[$url] = $url;
            if (count($urls) >= 25) {
                break;
            }
        }

        return array_values($urls);
    }

    private function normalizeSearchResultUrl(string $rawUrl): ?string
    {
        $trimmed = trim(html_entity_decode($rawUrl, ENT_QUOTES | ENT_HTML5));
        if ($trimmed === '') {
            return null;
        }

        if (str_starts_with($trimmed, '//')) {
            $trimmed = 'https:' . $trimmed;
        }

        if (str_starts_with($trimmed, '/')) {
            $trimmed = 'https://duckduckgo.com' . $trimmed;
        }

        if (!str_starts_with($trimmed, 'http://') && !str_starts_with($trimmed, 'https://')) {
            return null;
        }

        $host = strtolower((string) parse_url($trimmed, PHP_URL_HOST));
        if ($host === 'duckduckgo.com') {
            if (!str_contains($trimmed, '/l/?')) {
                return null;
            }

            $queryValue = parse_url($trimmed, PHP_URL_QUERY);
            $query = is_scalar($queryValue) ? (string) $queryValue : '';
            parse_str($query, $params);
            $targetValue = $params['uddg'] ?? '';
            $target = is_scalar($targetValue) ? trim((string) $targetValue) : '';
            if ($target !== '' && (str_starts_with($target, 'http://') || str_starts_with($target, 'https://'))) {
                return $target;
            }

            return null;
        }

        return $trimmed;
    }

    private function isAllowedExternalUrl(string $url): bool
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if ($scheme !== 'http' && $scheme !== 'https') {
            return false;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        return $host !== '';
    }

    /**
     * @return array{title:string,description:string,imageUrl:?string}|null
     */
    private function extractPageMetadata(string $url, string $query): ?array
    {
        $html = '';

        try {
            $response = $this->httpClient->request('GET', $url, [
                'headers' => [
                    'User-Agent' => 'MindNestCrawler/1.0 (+https://mindnest.local)',
                    'Accept' => 'text/html,application/xhtml+xml',
                    'Accept-Language' => 'en-US,en;q=0.9',
                ],
                'timeout' => 8.0,
                'max_duration' => 8.0,
            ]);
            $html = (string) $response->getContent(false);
        } catch (\Throwable) {
            // Continue to AI-assisted extraction fallback below.
        }

        if ($html !== '' && !$this->looksLikeVerificationWall($html)) {
            $title = $this->extractTagText($html, 'title');
            if ($title === '') {
                $title = $this->extractMetaContent($html, 'og:title');
            }
            if ($title === '') {
                $title = $this->extractTitleFromUrl($url);
            }

            $description = $this->extractMetaContent($html, 'description');
            if ($description === '') {
                $description = $this->extractMetaContent($html, 'og:description');
            }

            if ($description === '') {
                $description = $this->extractParagraphSnippet($html);
            }

            if ($description === '') {
                $description = $title;
            }

            if ($title === '') {
                $title = $description;
            }

            if ($title !== '' && $description !== '') {
                if (!$this->passesMentalHealthGate($query, $title, $description, $url)) {
                    return null;
                }

                $imageUrl = $this->extractMetaContent($html, 'og:image');

                return [
                    'title' => mb_substr($title, 0, 200),
                    'description' => mb_substr($description, 0, 500),
                    'imageUrl' => $imageUrl !== '' ? $imageUrl : null,
                ];
            }
        }

        return $this->extractPageMetadataWithAiAssist($url, $query, $html);
    }

    /**
     * @return array{title:string,description:string,imageUrl:?string}|null
     */
    private function extractPageMetadataWithAiAssist(string $url, string $query, string $html): ?array
    {
        $readerText = $this->fetchReaderSnapshot($url);
        $fallbackText = trim(preg_replace('~\s+~u', ' ', strip_tags($html)) ?? '');
        $sourceText = $readerText !== '' ? $readerText : $fallbackText;

        $hintTitle = trim((string) ($this->candidateHints[$url]['title'] ?? ''));
        $hintDescription = trim((string) ($this->candidateHints[$url]['description'] ?? ''));
        $hintText = trim($hintTitle . ' ' . $hintDescription);

        if ($hintText !== '') {
            $sourceText = trim($sourceText . "\n\nSearch hint:\n" . $hintText);
        }

        if ($sourceText === '') {
            $sourceText = $this->extractTitleFromUrl($url);
        }

        $title = '';
        $description = '';
        $imageUrl = null;

        $aiExtracted = $this->extractMetadataFromTextWithOpenAi($url, $query, $sourceText);
        if ($aiExtracted !== null) {
            $title = $aiExtracted['title'];
            $description = $aiExtracted['description'];
            $imageUrl = $aiExtracted['imageUrl'];
        }

        if ($title === '' && $hintTitle !== '') {
            $title = $hintTitle;
        }

        if ($description === '' && $hintDescription !== '') {
            $description = $hintDescription;
        }

        if ($title === '') {
            $title = $this->extractTitleFromPlainText($sourceText);
        }

        if ($description === '') {
            $description = $this->extractDescriptionFromPlainText($sourceText);
        }

        if ($title === '') {
            $title = $this->extractTitleFromUrl($url);
        }

        if ($description === '') {
            $description = $title;
        }

        if ($title === '' || $description === '') {
            return null;
        }

        if (!$this->passesMentalHealthGate($query, $title, $description, $url)) {
            return null;
        }

        return [
            'title' => mb_substr($title, 0, 200),
            'description' => mb_substr($description, 0, 500),
            'imageUrl' => $imageUrl,
        ];
    }

    private function fetchReaderSnapshot(string $url): string
    {
        $normalizedUrl = preg_replace('~^https?://~i', '', trim($url));
        if (!is_string($normalizedUrl) || $normalizedUrl === '') {
            return '';
        }

        try {
            $response = $this->httpClient->request('GET', self::READER_PROXY_PREFIX . $normalizedUrl, [
                'headers' => [
                    'User-Agent' => 'MindNestCrawler/1.0 (+https://mindnest.local)',
                    'Accept' => 'text/plain,text/markdown;q=0.9,*/*;q=0.1',
                ],
                'timeout' => 10.0,
                'max_duration' => 10.0,
            ]);

            $text = trim((string) $response->getContent(false));
            if ($text === '') {
                return '';
            }

            // Some reader outputs start with markdown/metadata prefixes; keep body-focused slice.
            return mb_substr($text, 0, 12000);
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * @return array{title:string,description:string,imageUrl:?string}|null
     */
    private function extractMetadataFromTextWithOpenAi(string $url, string $query, string $text): ?array
    {
        $apiKey = trim((string) ($_ENV['OPENAI_API_KEY'] ?? $_SERVER['OPENAI_API_KEY'] ?? getenv('OPENAI_API_KEY') ?: ''));
        if ($apiKey === '') {
            return null;
        }

        try {
            $response = $this->httpClient->request('POST', 'https://api.openai.com/v1/chat/completions', [
                'headers' => [
                    'Authorization' => 'Bearer ' . $apiKey,
                    'Content-Type' => 'application/json',
                ],
                'timeout' => 7.0,
                'max_duration' => 7.0,
                'json' => [
                    'model' => trim((string) ($_ENV['OPENAI_CONTENT_SUMMARY_MODEL'] ?? $_SERVER['OPENAI_CONTENT_SUMMARY_MODEL'] ?? getenv('OPENAI_CONTENT_SUMMARY_MODEL') ?: 'gpt-4o-mini')),
                    'temperature' => 0,
                    'response_format' => ['type' => 'json_object'],
                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => 'Extract webpage metadata from noisy page text. Return strict JSON: {"title": string, "description": string, "imageUrl": string|null}. Keep title concise and description under 500 chars. If unknown, use null for imageUrl.',
                        ],
                        [
                            'role' => 'user',
                            'content' => sprintf("Query: %s\nURL: %s\nPage text:\n%s", $query, $url, mb_substr($text, 0, 7000)),
                        ],
                    ],
                ],
            ]);

            $payload = $response->toArray(false);
            $content = (string) ($payload['choices'][0]['message']['content'] ?? '');
            $decoded = json_decode($content, true);
            if (!is_array($decoded)) {
                return null;
            }

            $title = trim((string) ($decoded['title'] ?? ''));
            $description = trim((string) ($decoded['description'] ?? ''));
            $imageUrlRaw = $decoded['imageUrl'] ?? null;
            $imageUrl = is_string($imageUrlRaw) && trim($imageUrlRaw) !== '' ? trim($imageUrlRaw) : null;

            if ($title === '' && $description === '') {
                return null;
            }

            return [
                'title' => $title,
                'description' => $description,
                'imageUrl' => $imageUrl,
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    private function extractTitleFromPlainText(string $text): string
    {
        $lines = preg_split('~\R+~u', $text) ?: [];
        foreach ($lines as $line) {
            $clean = trim((string) preg_replace('~\s+~u', ' ', strip_tags((string) $line)));
            if ($clean === '') {
                continue;
            }

            if (mb_strlen($clean) < 8 || mb_strlen($clean) > 180) {
                continue;
            }

            if (str_starts_with($clean, 'http://') || str_starts_with($clean, 'https://')) {
                continue;
            }

            return $clean;
        }

        return '';
    }

    private function extractDescriptionFromPlainText(string $text): string
    {
        $normalized = trim((string) preg_replace('~\s+~u', ' ', strip_tags($text)));
        if ($normalized === '') {
            return '';
        }

        return mb_substr($normalized, 0, 500);
    }

    private function looksLikeVerificationWall(string $html): bool
    {
        $haystack = mb_strtolower($html);

        return str_contains($haystack, 'verify you are human')
            || str_contains($haystack, 'captcha')
            || str_contains($haystack, 'cloudflare')
            || str_contains($haystack, 'access denied')
            || str_contains($haystack, 'attention required');
    }

    private function extractTagText(string $html, string $tag): string
    {
        $pattern = sprintf('~<%1$s[^>]*>(.*?)</%1$s>~is', preg_quote($tag, '~'));
        if (preg_match($pattern, $html, $matches) !== 1) {
            return '';
        }

        return trim(preg_replace('~\s+~u', ' ', strip_tags((string) ($matches[1] ?? ''))) ?? '');
    }

    private function extractMetaContent(string $html, string $property): string
    {
        $pattern = sprintf(
            '~<meta[^>]+(?:name|property)=["\']%s["\'][^>]*content=["\']([^"\']+)["\']~i',
            preg_quote($property, '~')
        );

        if (preg_match($pattern, $html, $matches) !== 1) {
            return '';
        }

        return trim(html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5));
    }

    private function extractParagraphSnippet(string $html): string
    {
        if (preg_match('~<p[^>]*>(.*?)</p>~is', $html, $matches) !== 1) {
            return '';
        }

        $text = strip_tags($matches[1]);

        return trim(preg_replace('~\s+~u', ' ', $text) ?? '');
    }

    private function extractTitleFromUrl(string $url): string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        if ($path === '' || $path === '/') {
            return '';
        }

        $segments = array_values(array_filter(explode('/', trim($path, '/')), static fn (string $segment): bool => $segment !== ''));
        if ($segments === []) {
            return '';
        }

        $last = (string) end($segments);
        $last = preg_replace('~\.[a-z0-9]{2,6}$~i', '', $last) ?? $last;
        $last = str_replace(['-', '_'], ' ', $last);

        return trim(ucwords(preg_replace('~\s+~u', ' ', $last) ?? ''));
    }

    private function passesMentalHealthGate(string $query, string $title, string $description, string $url): bool
    {
        $haystack = mb_strtolower(trim($title . ' ' . $description . ' ' . $url));

        $positiveHits = 0;
        foreach (self::MENTAL_HEALTH_KEYWORDS as $keyword) {
            if (str_contains($haystack, $keyword)) {
                ++$positiveHits;
            }
        }

        $negativeHits = 0;
        foreach (self::IRRELEVANT_KEYWORDS as $keyword) {
            if (str_contains($haystack, $keyword)) {
                ++$negativeHits;
            }
        }

        // Fast-pass clear mental-health pages.
        if ($positiveHits >= 2 && $negativeHits === 0) {
            return true;
        }

        // Hard reject obviously off-topic pages with no mental-health signal.
        if ($positiveHits === 0 && $negativeHits > 0) {
            return false;
        }

        // Require at least one intrinsic mental-health signal before any AI approval.
        if ($positiveHits === 0) {
            return false;
        }

        // Accept when there's at least one mental-health signal and no strong off-topic signal.
        if ($negativeHits === 0) {
            return true;
        }

        if ($positiveHits >= 2 && $negativeHits <= 1) {
            return true;
        }

        // Borderline cases are delegated to AI classifier when available.
        return $this->aiApprovesMentalHealthPage($query, $title, $description, $url);
    }

    private function aiApprovesMentalHealthPage(string $query, string $title, string $description, string $url): bool
    {
        $apiKey = trim((string) ($_ENV['OPENAI_API_KEY'] ?? $_SERVER['OPENAI_API_KEY'] ?? getenv('OPENAI_API_KEY') ?: ''));
        if ($apiKey === '') {
            // If no key is configured, require at least one positive topical signal.
            $haystack = mb_strtolower(trim($title . ' ' . $description . ' ' . $url));
            foreach (self::MENTAL_HEALTH_KEYWORDS as $keyword) {
                if (str_contains($haystack, $keyword)) {
                    return true;
                }
            }

            return false;
        }

        try {
            $response = $this->httpClient->request('POST', 'https://api.openai.com/v1/chat/completions', [
                'headers' => [
                    'Authorization' => 'Bearer ' . $apiKey,
                    'Content-Type' => 'application/json',
                ],
                'timeout' => 5.0,
                'max_duration' => 5.0,
                'json' => [
                    'model' => trim((string) ($_ENV['OPENAI_CONTENT_SUMMARY_MODEL'] ?? $_SERVER['OPENAI_CONTENT_SUMMARY_MODEL'] ?? getenv('OPENAI_CONTENT_SUMMARY_MODEL') ?: 'gpt-4o-mini')),
                    'temperature' => 0,
                    'response_format' => ['type' => 'json_object'],
                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => 'Classify whether page content itself is primarily about mental health, emotional wellbeing, mindfulness, stress/anxiety coping, therapy, or related self-help. Ignore the search query as evidence. Return strict JSON: {"isMentalHealth": boolean, "confidence": number}.',
                        ],
                        [
                            'role' => 'user',
                            'content' => sprintf("Query: %s\nTitle: %s\nDescription: %s\nURL: %s", $query, $title, mb_substr($description, 0, 500), $url),
                        ],
                    ],
                ],
            ]);

            $payload = $response->toArray(false);
            $content = (string) ($payload['choices'][0]['message']['content'] ?? '');
            $decoded = json_decode($content, true);
            if (!is_array($decoded)) {
                return true;
            }

            $isMentalHealth = (bool) ($decoded['isMentalHealth'] ?? false);
            $confidence = is_numeric($decoded['confidence'] ?? null) ? (float) $decoded['confidence'] : 0.0;

            return $isMentalHealth && $confidence >= 0.55;
        } catch (\Throwable) {
            // Fall back to deterministic keyword signal on classifier errors.
            $haystack = mb_strtolower(trim($title . ' ' . $description . ' ' . $url));
            foreach (self::MENTAL_HEALTH_KEYWORDS as $keyword) {
                if (str_contains($haystack, $keyword)) {
                    return true;
                }
            }

            return false;
        }
    }

    private function deriveCategory(string $query): string
    {
        $normalized = mb_strtolower(trim($query));

        return match (true) {
            str_contains($normalized, 'sleep') => 'Sleep',
            str_contains($normalized, 'anxiety') => 'Anxiety',
            str_contains($normalized, 'stress') => 'Stress',
            str_contains($normalized, 'burnout') => 'Burnout',
            str_contains($normalized, 'mindful') => 'Mindfulness',
            str_contains($normalized, 'compassion') => 'Self-compassion',
            str_contains($normalized, 'resilience') => 'Resilience',
            str_contains($normalized, 'cognitive') || str_contains($normalized, 'cbt') => 'CBT',
            default => 'Self-help',
        };
    }
}
