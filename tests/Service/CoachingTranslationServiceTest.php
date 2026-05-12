<?php

namespace App\Tests\Service;

use App\Service\CoachingTranslationService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

class CoachingTranslationServiceTest extends TestCase
{
    private function createService(
        SessionInterface $session,
        ?HttpClientInterface $httpClient = null,
        ?CacheInterface $cache = null
    ): CoachingTranslationService {
        $requestStack = $this->createMock(RequestStack::class);
        $requestStack
            ->method('getSession')
            ->willReturn($session);

        return new CoachingTranslationService(
            $requestStack,
            $httpClient ?? $this->createMock(HttpClientInterface::class),
            $cache ?? $this->createPassthroughCache()
        );
    }

    private function createSessionWithLanguage(string $language): SessionInterface
    {
        $session = $this->createMock(SessionInterface::class);

        $session
            ->method('get')
            ->with('coaching_lang', 'en')
            ->willReturn($language);

        return $session;
    }

    private function createPassthroughCache(): CacheInterface
    {
        $cache = $this->createMock(CacheInterface::class);

        $cache
            ->method('get')
            ->willReturnCallback(function (string $key, callable $callback): mixed {
                $item = $this->createMock(ItemInterface::class);
                $item
                    ->method('expiresAfter')
                    ->willReturnSelf();

                return $callback($item);
            });

        return $cache;
    }

    public function testGetCurrentLanguageReturnsEnglishByDefault(): void
    {
        $session = $this->createMock(SessionInterface::class);

        $session
            ->method('get')
            ->with('coaching_lang', 'en')
            ->willReturn('en');

        $service = $this->createService($session);

        $this->assertSame('en', $service->getCurrentLanguage());
    }

    public function testGetCurrentLanguageReturnsFrenchWhenStoredInSession(): void
    {
        $session = $this->createSessionWithLanguage('fr');

        $service = $this->createService($session);

        $this->assertSame('fr', $service->getCurrentLanguage());
    }

    public function testGetCurrentLanguageFallsBackToEnglishForInvalidLanguage(): void
    {
        $session = $this->createSessionWithLanguage('de');

        $service = $this->createService($session);

        $this->assertSame('en', $service->getCurrentLanguage());
    }

    public function testSetCurrentLanguageStoresFrench(): void
    {
        $session = $this->createMock(SessionInterface::class);

        $session
            ->expects($this->once())
            ->method('set')
            ->with('coaching_lang', 'fr');

        $service = $this->createService($session);

        $service->setCurrentLanguage('fr');
    }

    public function testSetCurrentLanguageFallsBackToEnglishForInvalidLanguage(): void
    {
        $session = $this->createMock(SessionInterface::class);

        $session
            ->expects($this->once())
            ->method('set')
            ->with('coaching_lang', 'en');

        $service = $this->createService($session);

        $service->setCurrentLanguage('invalid');
    }

    public function testUiReturnsEnglishTextWhenLanguageIsEnglish(): void
    {
        $session = $this->createSessionWithLanguage('en');

        $service = $this->createService($session);

        $this->assertSame('Search', $service->ui('search.button'));
        $this->assertSame('Create plan', $service->ui('button.create_plan'));
    }

    public function testUiReturnsFrenchTextWhenLanguageIsFrench(): void
    {
        $session = $this->createSessionWithLanguage('fr');

        $service = $this->createService($session);

        $this->assertSame('Rechercher', $service->ui('search.button'));
        $this->assertSame('Créer un plan', $service->ui('button.create_plan'));
    }

    public function testUiReturnsKeyWhenTranslationDoesNotExist(): void
    {
        $session = $this->createSessionWithLanguage('fr');

        $service = $this->createService($session);

        $this->assertSame('unknown.key', $service->ui('unknown.key'));
    }

    public function testTranslateReturnsOriginalTextWhenLanguageIsEnglish(): void
    {
        $session = $this->createSessionWithLanguage('en');

        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient
            ->expects($this->never())
            ->method('request');

        $service = $this->createService($session, $httpClient);

        $this->assertSame('Hello world', $service->translate('Hello world'));
    }

    public function testTranslateReturnsEmptyStringForEmptyText(): void
    {
        $session = $this->createSessionWithLanguage('fr');

        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient
            ->expects($this->never())
            ->method('request');

        $service = $this->createService($session, $httpClient);

        $this->assertSame('', $service->translate('   '));
    }

    public function testTranslateUsesApiWhenLanguageIsFrench(): void
    {
        $session = $this->createSessionWithLanguage('fr');

        $response = $this->createMock(ResponseInterface::class);

        $response
            ->method('getStatusCode')
            ->willReturn(Response::HTTP_OK);

        $response
            ->method('toArray')
            ->with(false)
            ->willReturn([
                'responseData' => [
                    'translatedText' => 'Bonjour le monde',
                ],
            ]);

        $httpClient = $this->createMock(HttpClientInterface::class);

        $httpClient
            ->expects($this->once())
            ->method('request')
            ->with(
                $this->equalTo('GET'),
                $this->equalTo('https://api.mymemory.translated.net/get'),
                $this->callback(function (array $options): bool {
                    return isset($options['query']['q'], $options['query']['langpair'])
                        && $options['query']['q'] === 'Hello world'
                        && $options['query']['langpair'] === 'en|fr'
                        && $options['timeout'] === 12;
                })
            )
            ->willReturn($response);

        $service = $this->createService($session, $httpClient);

        $this->assertSame('Bonjour le monde', $service->translate('Hello world'));
    }

    public function testTranslateReturnsOriginalTextWhenApiStatusIsNotOk(): void
    {
        $session = $this->createSessionWithLanguage('fr');

        $response = $this->createMock(ResponseInterface::class);

        $response
            ->method('getStatusCode')
            ->willReturn(Response::HTTP_INTERNAL_SERVER_ERROR);

        $httpClient = $this->createMock(HttpClientInterface::class);

        $httpClient
            ->expects($this->once())
            ->method('request')
            ->willReturn($response);

        $service = $this->createService($session, $httpClient);

        $this->assertSame('Hello world', $service->translate('Hello world'));
    }

    public function testTranslateReturnsOriginalTextWhenApiReturnsEmptyTranslation(): void
    {
        $session = $this->createSessionWithLanguage('fr');

        $response = $this->createMock(ResponseInterface::class);

        $response
            ->method('getStatusCode')
            ->willReturn(Response::HTTP_OK);

        $response
            ->method('toArray')
            ->with(false)
            ->willReturn([
                'responseData' => [
                    'translatedText' => '',
                ],
            ]);

        $httpClient = $this->createMock(HttpClientInterface::class);

        $httpClient
            ->expects($this->once())
            ->method('request')
            ->willReturn($response);

        $service = $this->createService($session, $httpClient);

        $this->assertSame('Hello world', $service->translate('Hello world'));
    }

    public function testTranslateReturnsOriginalTextWhenApiThrowsException(): void
    {
        $session = $this->createSessionWithLanguage('fr');

        $httpClient = $this->createMock(HttpClientInterface::class);

        $httpClient
            ->expects($this->once())
            ->method('request')
            ->willThrowException(new \RuntimeException('Translation API unavailable'));

        $service = $this->createService($session, $httpClient);

        $this->assertSame('Hello world', $service->translate('Hello world'));
    }

    public function testTranslateUsesCacheKeyBasedOnText(): void
    {
        $session = $this->createSessionWithLanguage('fr');

        $cache = $this->createMock(CacheInterface::class);

        $cache
            ->expects($this->once())
            ->method('get')
            ->with(
                $this->equalTo('coach_translate_fr_' . md5('Hello world')),
                $this->isType('callable')
            )
            ->willReturn('Bonjour le monde');

        $httpClient = $this->createMock(HttpClientInterface::class);

        $service = $this->createService($session, $httpClient, $cache);

        $this->assertSame('Bonjour le monde', $service->translate('Hello world'));
    }

    public function testTranslateDifficultyReturnsOriginalDifficultyWhenLanguageIsEnglish(): void
    {
        $session = $this->createSessionWithLanguage('en');

        $service = $this->createService($session);

        $this->assertSame('Easy', $service->translateDifficulty('Easy'));
        $this->assertSame('In Progress', $service->translateDifficulty('In Progress'));
    }

    public function testTranslateDifficultyReturnsStaticFrenchTranslations(): void
    {
        $session = $this->createSessionWithLanguage('fr');

        $service = $this->createService($session);

        $this->assertSame('Facile', $service->translateDifficulty('Easy'));
        $this->assertSame('Moyen', $service->translateDifficulty('Medium'));
        $this->assertSame('Difficile', $service->translateDifficulty('Hard'));
        $this->assertSame('Pas commencé', $service->translateDifficulty('Not Started'));
        $this->assertSame('En cours', $service->translateDifficulty('In Progress'));
        $this->assertSame('Terminé', $service->translateDifficulty('Completed'));
        $this->assertSame('Ignoré', $service->translateDifficulty('Skipped'));
    }

    public function testTranslateDifficultyUsesApiTranslationForUnknownFrenchDifficulty(): void
    {
        $session = $this->createSessionWithLanguage('fr');

        $response = $this->createMock(ResponseInterface::class);

        $response
            ->method('getStatusCode')
            ->willReturn(Response::HTTP_OK);

        $response
            ->method('toArray')
            ->with(false)
            ->willReturn([
                'responseData' => [
                    'translatedText' => 'Personnalisé',
                ],
            ]);

        $httpClient = $this->createMock(HttpClientInterface::class);

        $httpClient
            ->expects($this->once())
            ->method('request')
            ->willReturn($response);

        $service = $this->createService($session, $httpClient);

        $this->assertSame('Personnalisé', $service->translateDifficulty('Custom'));
    }
}