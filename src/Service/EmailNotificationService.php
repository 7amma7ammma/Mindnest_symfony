<?php

namespace App\Service;

use App\Entity\TherapySession;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

/**
 * Sends transactional emails via Symfony Mailer.
 */
class EmailNotificationService
{
    private const SESSION_TIMEZONE = 'Africa/Tunis';

    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
        private readonly SessionQrCodeService $sessionQrCode,
        private readonly string $fromEmail,
        private readonly string $fromName = 'MindNest',
        private readonly string $appBaseUrl = 'http://localhost:8000',
        private readonly bool $enabled = false,
        private readonly string $mailerDsn = '',
    ) {}

    public function sendSessionBooked(TherapySession $session): void
    {
        $patient = $session->getPatient();
        if ($patient?->getEmail() === null) {
            return;
        }

        $this->send(
            to: new Address($patient->getEmail(), $patient->getName()),
            subject: 'Session Booked - ' . ($this->formatSessionDate($session->getSessionDate(), 'd M Y H:i') ?: 'TBD'),
            template: 'emails/session_booked.html.twig',
            context: [
                'session' => $session,
                'session_date_label' => $this->formatSessionDate($session->getSessionDate(), 'l, d M Y · H:i'),
            ],
        );
    }

    public function sendSessionCancelled(TherapySession $session): void
    {
        $patient = $session->getPatient();
        $therapist = $session->getPsychologist();

        if ($patient?->getEmail() !== null) {
            $this->send(
                to: new Address($patient->getEmail(), $patient->getName()),
                subject: 'Session Cancelled - ' . ($this->formatSessionDate($session->getSessionDate(), 'd M Y H:i') ?: 'TBD'),
                template: 'emails/session_cancelled.html.twig',
                context: [
                    'session' => $session,
                    'recipient' => 'patient',
                    'session_date_label' => $this->formatSessionDate($session->getSessionDate(), 'l, d M Y · H:i'),
                ],
            );
        }

        if ($therapist?->getEmail() !== null) {
            $this->send(
                to: new Address($therapist->getEmail(), $therapist->getName()),
                subject: 'Session Cancelled - ' . ($this->formatSessionDate($session->getSessionDate(), 'd M Y H:i') ?: 'TBD'),
                template: 'emails/session_cancelled.html.twig',
                context: [
                    'session' => $session,
                    'recipient' => 'therapist',
                    'session_date_label' => $this->formatSessionDate($session->getSessionDate(), 'l, d M Y · H:i'),
                ],
            );
        }
    }

    public function sendSessionRescheduled(
        TherapySession $session,
        \DateTimeInterface $originalDate,
    ): void {
        $patient = $session->getPatient();
        $therapist = $session->getPsychologist();
        $context = [
            'session' => $session,
            'original_date' => $originalDate,
            'original_date_label' => $this->formatSessionDate($originalDate, 'l, d M Y · H:i'),
            'session_date_label' => $this->formatSessionDate($session->getSessionDate(), 'l, d M Y · H:i'),
        ];

        if ($patient?->getEmail() !== null) {
            $this->send(
                to: new Address($patient->getEmail(), $patient->getName()),
                subject: 'Session Rescheduled - now ' . ($this->formatSessionDate($session->getSessionDate(), 'd M Y H:i') ?: 'TBD'),
                template: 'emails/session_rescheduled.html.twig',
                context: array_merge($context, ['recipient' => 'patient']),
            );
        }

        if ($therapist?->getEmail() !== null) {
            $this->send(
                to: new Address($therapist->getEmail(), $therapist->getName()),
                subject: 'Session Rescheduled - now ' . ($this->formatSessionDate($session->getSessionDate(), 'd M Y H:i') ?: 'TBD'),
                template: 'emails/session_rescheduled.html.twig',
                context: array_merge($context, ['recipient' => 'therapist']),
            );
        }
    }

    /**
     * Returns true when at least one reminder email was actually sent.
     */
    public function sendSessionReminderWithQr(TherapySession $session): bool
    {
        $patient = $session->getPatient();
        $therapist = $session->getPsychologist();

        if ($patient === null && $therapist === null) {
            return false;
        }

        $sessionUrl = rtrim($this->appBaseUrl, '/') . '/session/' . $session->getId() . '/join';
        $qrImageUrl = rtrim($this->appBaseUrl, '/') . '/session/' . $session->getId() . '/join-qr.svg';
        $qrImageDataUri = $this->buildQrImageDataUri($sessionUrl);
        $time = $this->formatSessionDate($session->getSessionDate(), 'H:i') ?: '--';
        $date = $this->formatSessionDate($session->getSessionDate(), 'l, d M Y') ?: '--';
        $sent = false;

        if ($patient?->getEmail() !== null) {
            $patientSent = $this->send(
                to: new Address($patient->getEmail(), $patient->getName()),
                subject: sprintf('Session at %s - Scan QR to join instantly', $time),
                template: 'emails/session_reminder_qr.html.twig',
                context: [
                    'session' => $session,
                    'session_url' => $sessionUrl,
                    'qr_image_url' => $qrImageUrl,
                    'qr_image_data_uri' => $qrImageDataUri,
                    'qr_available' => true,
                    'recipient' => 'patient',
                    'recipient_name' => $patient->getName(),
                    'other_name' => $therapist?->getName() ?? 'your therapist',
                    'session_time' => $time,
                    'session_date' => $date,
                ],
            );

            $sent = $patientSent;
        }

        if ($therapist?->getEmail() !== null) {
            $therapistSent = $this->send(
                to: new Address($therapist->getEmail(), $therapist->getName()),
                subject: sprintf('Session at %s - Scan QR to join instantly', $time),
                template: 'emails/session_reminder_qr.html.twig',
                context: [
                    'session' => $session,
                    'session_url' => $sessionUrl,
                    'qr_image_url' => $qrImageUrl,
                    'qr_image_data_uri' => $qrImageDataUri,
                    'qr_available' => true,
                    'recipient' => 'therapist',
                    'recipient_name' => $therapist->getName(),
                    'other_name' => $patient?->getName() ?? 'your patient',
                    'session_time' => $time,
                    'session_date' => $date,
                ],
            );

            $sent = $sent || $therapistSent;
        }

        return $sent;
    }

    /**
     * @param array<string, mixed> $context
     */
    private function send(Address $to, string $subject, string $template, array $context = []): bool
    {
        if (!$this->enabled) {
            $this->logger->info(sprintf('EmailNotificationService: skipped because emails are disabled - %s', $subject));
            return false;
        }

        if ($this->mailerDsn !== '' && str_starts_with($this->mailerDsn, 'null://')) {
            $this->logger->warning(sprintf('EmailNotificationService: skipped because MAILER_DSN is null://null - %s', $subject));
            return false;
        }

        try {
            $email = (new TemplatedEmail())
                ->from(new Address($this->fromEmail, $this->fromName))
                ->to($to)
                ->subject($subject)
                ->htmlTemplate($template)
                ->context($context);

            $this->mailer->send($email);
            $this->logger->info(sprintf('Email sent to %s - %s', $to->getAddress(), $subject));

            return true;
        } catch (\Throwable $e) {
            $this->logger->error(sprintf('EmailNotificationService: %s', $e->getMessage()));
            return false;
        }
    }

    private function buildQrImageDataUri(string $sessionUrl): string
    {
        try {
            $svg = $this->sessionQrCode->generateSvg($sessionUrl);

            return 'data:image/svg+xml;base64,' . base64_encode($svg);
        } catch (\Throwable $e) {
            $this->logger->warning('EmailNotificationService: QR inline generation failed: ' . $e->getMessage());

            return '';
        }
    }

    private function formatSessionDate(?\DateTimeInterface $date, string $format): ?string
    {
        if ($date === null) {
            return null;
        }

        $sessionDate = \DateTimeImmutable::createFromFormat(
            'Y-m-d H:i:s',
            $date->format('Y-m-d H:i:s'),
            new \DateTimeZone(self::SESSION_TIMEZONE),
        );

        return ($sessionDate ?: \DateTimeImmutable::createFromInterface($date))->format($format);
    }
}
