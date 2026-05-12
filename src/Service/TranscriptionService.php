<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\Multipart\FormDataPart;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class TranscriptionService
{
    public function __construct(
        private HttpClientInterface $httpClient,
    ) {
    }

    public function transcribeUploadedAudio(UploadedFile $audio): string
    {
        $baseUrl = trim((string) ($_ENV['TRANSCRIPTION_API_BASE_URL'] ?? ''));
        $apiKey = trim((string) ($_ENV['TRANSCRIPTION_API_KEY'] ?? ''));
        $model = trim((string) ($_ENV['TRANSCRIPTION_MODEL'] ?? 'whisper-1'));

        if ($baseUrl === '') {
            throw new \RuntimeException('Audio transcription is not configured yet.');
        }

        $endpoint = rtrim($baseUrl, '/');
        if (!str_contains($endpoint, '/audio/transcriptions')) {
            $endpoint .= '/audio/transcriptions';
        }

        $formFields = [
            'model' => $model !== '' ? $model : 'whisper-1',
            'file' => DataPart::fromPath($audio->getPathname(), $audio->getClientOriginalName() ?: 'journal-audio.webm', $audio->getMimeType() ?: 'audio/webm'),
        ];

        $formData = new FormDataPart($formFields);
        $headers = $formData->getPreparedHeaders()->toArray();
        if ($apiKey !== '') {
            $headers[] = 'Authorization: Bearer ' . $apiKey;
        }

        $response = $this->httpClient->request('POST', $endpoint, [
            'headers' => $headers,
            'body' => $formData->bodyToIterable(),
            'timeout' => 90,
        ]);

        $payload = $response->toArray(false);
        $text = trim((string) ($payload['text'] ?? $payload['transcript'] ?? ''));

        if ($text === '') {
            throw new \RuntimeException((string) ($payload['error']['message'] ?? $payload['error'] ?? 'No transcript was returned.'));
        }

        return $text;
    }
}
