<?php

namespace App\Twig;

use App\Service\CoachingTranslationService;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class CoachingTranslationExtension extends AbstractExtension
{
    public function __construct(
        private readonly CoachingTranslationService $translationService,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('coach_ui', [$this, 'ui']),
            new TwigFunction('coach_text', [$this, 'text']),
            new TwigFunction('coach_difficulty', [$this, 'difficulty']),
            new TwigFunction('coach_lang', [$this, 'lang']),
        ];
    }

    public function ui(string $key): string
    {
        return $this->translationService->ui($key);
    }

    public function text(?string $text): string
    {
        return $this->translationService->translate($text);
    }

    public function difficulty(?string $difficulty): string
    {
        return $this->translationService->translateDifficulty($difficulty);
    }

    public function lang(): string
    {
        return $this->translationService->getCurrentLanguage();
    }
}
