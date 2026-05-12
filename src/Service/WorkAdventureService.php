<?php

namespace App\Service;

use App\Entity\TherapySession;
use Psr\Log\LoggerInterface;

/**
 * Creates per-session WorkAdventure waiting rooms.
 */
class WorkAdventureService
{
    private ?bool $templateMapReachable = null;

    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly string $apiToken,
        private readonly string $orgSlug,
        private readonly string $worldSlug,
        private readonly string $mapStorageBase,
        private readonly string $mapUrl,
        private readonly ?string $fallbackPlayUrl = null,
    ) {}

    /**
     * @throws \RuntimeException
     */
    public function getOrCreateRoomUrl(TherapySession $session): string
    {
        if (!$this->canUseDynamicRoomTemplate()) {
            return $this->getFallbackRoomUrl($session, 'Configured WorkAdventure template map is unavailable.');
        }

        $roomPath = sprintf('session-%d.wam', $session->getId());
        $apiUrl = rtrim($this->mapStorageBase, '/') . '/' . $roomPath;

        $therapistName = $session->getPsychologist()?->getName() ?? 'Your Therapist';
        $sessionDate = $session->getSessionDate()?->format('d M Y H:i') ?? 'TBD';

        $payload = [
            'version' => '1.0.0',
            'mapUrl' => $this->mapUrl,
            'entities' => (object) [],
            'areas' => [],
            'entityCollections' => [
                ['url' => 'https://play.workadventu.re/collections/FurnitureCollection.json', 'type' => 'file'],
                ['url' => 'https://play.workadventu.re/collections/OfficeCollection.json', 'type' => 'file'],
            ],
            'metadata' => [
                'name' => sprintf('MindNest Session #%d Waiting Room', $session->getId()),
                'description' => sprintf(
                    'Waiting room for your session with %s on %s.',
                    $therapistName,
                    $sessionDate,
                ),
            ],
        ];

        try {
            $this->uploadRoomDefinition($apiUrl, $payload);

            $playUrl = sprintf(
                'https://play.workadventu.re/@/%s/%s/%s',
                rawurlencode($this->orgSlug),
                rawurlencode($this->worldSlug),
                str_replace('%2F', '/', rawurlencode($roomPath)),
            );
        } catch (\RuntimeException $exception) {
            return $this->getFallbackRoomUrl($session, $exception->getMessage(), $exception);
        }

        $this->logger->info(sprintf(
            '[WorkAdventure] Room ready for session #%d: %s',
            $session->getId(),
            $playUrl,
        ));

        return $playUrl;
    }

    private function canUseDynamicRoomTemplate(): bool
    {
        if ($this->templateMapReachable !== null) {
            return $this->templateMapReachable;
        }

        if ($this->mapUrl === '') {
            return $this->templateMapReachable = false;
        }

        $curl = curl_init($this->mapUrl);
        if ($curl === false) {
            $this->logger->warning('[WorkAdventure] Could not initialize cURL to validate template map URL.');
            return $this->templateMapReachable = false;
        }

        curl_setopt_array($curl, [
            CURLOPT_NOBODY => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 20,
        ]);

        curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        curl_close($curl);

        if ($error !== '') {
            $this->logger->warning('[WorkAdventure] Template map validation failed: ' . $error);
            return $this->templateMapReachable = false;
        }

        return $this->templateMapReachable = ($status >= 200 && $status < 300);
    }

    private function getFallbackRoomUrl(TherapySession $session, string $reason, ?\Throwable $exception = null): string
    {
        if ($this->apiToken === '' || $this->orgSlug === '' || $this->worldSlug === '' || $this->mapStorageBase === '') {
            throw new \RuntimeException('WorkAdventure is not configured. Using the local waiting room instead.', 0, $exception);
        }

        if ($this->fallbackPlayUrl !== null && $this->fallbackPlayUrl !== '') {
            $context = sprintf('[WorkAdventure] Falling back to shared room for session #%d: %s', $session->getId(), $reason);

            if ($exception !== null) {
                $this->logger->warning($context, ['exception' => $exception]);
            } else {
                $this->logger->warning($context);
            }

            return $this->fallbackPlayUrl;
        }

        if ($exception instanceof \RuntimeException) {
            throw $exception;
        }

        throw new \RuntimeException($reason, 0, $exception);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function uploadRoomDefinition(string $apiUrl, array $payload): void
    {
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $curl = curl_init($apiUrl);

        if ($curl === false) {
            throw new \RuntimeException('Could not initialize cURL for WorkAdventure.');
        }

        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => 'PUT',
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $this->apiToken,
                'Content-Type: application/json',
                'Content-Length: ' . strlen($body),
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
        ]);

        $response = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        curl_close($curl);

        if ($response === false || $error !== '') {
            if (str_contains(strtolower($error), 'certificate')) {
                $this->logger->warning('[WorkAdventure] TLS trust failed, retrying without local certificate verification.');
                $this->retryUploadWithoutCertificateVerification($apiUrl, $body);
                return;
            }

            $this->logger->error('[WorkAdventure] Failed to create room via cURL: ' . $error);
            throw new \RuntimeException('Could not create waiting room: ' . $error);
        }

        if ($status < 200 || $status >= 300) {
            $this->logger->error(sprintf('[WorkAdventure] API returned HTTP %d: %s', $status, (string) $response));
            throw new \RuntimeException(sprintf('Could not create waiting room: API returned HTTP %d.', $status));
        }
    }

    private function retryUploadWithoutCertificateVerification(string $apiUrl, string $body): void
    {
        $curl = curl_init($apiUrl);

        if ($curl === false) {
            throw new \RuntimeException('Could not initialize cURL for WorkAdventure retry.');
        }

        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => 'PUT',
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $this->apiToken,
                'Content-Type: application/json',
                'Content-Length: ' . strlen($body),
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
        ]);

        $response = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        curl_close($curl);

        if ($response === false || $error !== '') {
            $this->logger->error('[WorkAdventure] Retry without certificate verification failed: ' . $error);
            throw new \RuntimeException('Could not create waiting room: ' . $error);
        }

        if ($status < 200 || $status >= 300) {
            $this->logger->error(sprintf('[WorkAdventure] Retry API returned HTTP %d: %s', $status, (string) $response));
            throw new \RuntimeException(sprintf('Could not create waiting room: API returned HTTP %d.', $status));
        }
    }
}
