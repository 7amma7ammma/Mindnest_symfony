<?php

namespace App\Service;

use App\Entity\Journal;
use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Twig\Environment;

class JournalInsightsMailerService
{
    public function __construct(
        private MailerInterface $mailer,
        private Environment $twig,
        private ParameterBagInterface $params,
    ) {
    }

    /**
     * @param array<string, mixed> $analysis
     */
    public function sendInsightsPdf(string $recipientEmail, string $recipientName, Journal $journal, array $analysis): void
    {
        $options = new Options();
        $options->set('isRemoteEnabled', true);
        $options->setDefaultFont('DejaVu Sans');

        $dompdf = new Dompdf($options);
        $html = $this->twig->render('front_office/journal/insights_pdf.html.twig', [
            'recipientName' => $recipientName,
            'journal' => $journal,
            'analysis' => $analysis,
            'generatedAt' => new \DateTimeImmutable(),
        ]);

        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4');
        $dompdf->render();

        $pdfOutput = $dompdf->output();
        $safeTitle = preg_replace('/[^A-Za-z0-9_-]+/', '-', strtolower((string) $journal->getTitle()));
        $filename = sprintf('journal-insights-%s.pdf', trim((string) $safeTitle, '-') ?: 'entry');

        $email = (new Email())
            ->from($this->getStringParameter('journal_insights_sender_email'))
            ->to($recipientEmail)
            ->subject('Your Journal Insights PDF: ' . ($journal->getTitle() ?? 'Journal Entry'))
            ->text('Attached is your personalized journal insights PDF generated from your mood analysis.')
            ->html($this->twig->render('front_office/journal/insights_email.html.twig', [
                'recipientName' => $recipientName,
                'journal' => $journal,
                'analysis' => $analysis,
            ]))
            ->attach($pdfOutput, $filename, 'application/pdf');

        $resendApiKey = trim($this->getStringParameter('resend_api_key'));
        if ($resendApiKey !== '') {
            $this->sendViaResendApi(
                $resendApiKey,
                $recipientEmail,
                $this->getStringParameter('journal_insights_sender_email'),
                (string) $email->getSubject(),
                (string) $email->getTextBody(),
                (string) $email->getHtmlBody(),
                $filename,
                $pdfOutput,
            );

            return;
        }

        try {
            $this->mailer->send($email);
        } catch (TransportExceptionInterface $e) {
            throw new \RuntimeException('Could not send the journal insights email: ' . $e->getMessage(), 0, $e);
        }
    }

    private function sendViaResendApi(
        string $apiKey,
        string $recipientEmail,
        string $senderEmail,
        string $subject,
        string $textBody,
        string $htmlBody,
        string $filename,
        string $pdfOutput,
    ): void {
        $ch = curl_init(rtrim($this->getStringParameter('resend_api_base_url'), '/') . '/emails');
        if ($ch === false) {
            throw new \RuntimeException('Could not initialize the Resend API request.');
        }

        $payload = json_encode([
            'from' => $senderEmail,
            'to' => [$recipientEmail],
            'subject' => $subject,
            'text' => $textBody,
            'html' => $htmlBody,
            'attachments' => [[
                'filename' => $filename,
                'content' => base64_encode($pdfOutput),
            ]],
        ], JSON_THROW_ON_ERROR);

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $apiKey,
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_TIMEOUT => 45,
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
        ]);

        $responseBody = curl_exec($ch);
        $curlError = curl_error($ch);
        $statusCode = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if ($responseBody === false) {
            throw new \RuntimeException('Could not send the journal insights email: ' . $curlError);
        }

        $decoded = json_decode((string) $responseBody, true);
        if ($statusCode >= 300) {
            $message = is_array($decoded)
                ? (string) ($decoded['message'] ?? $decoded['error'] ?? json_encode($decoded))
                : $responseBody;

            throw new \RuntimeException('Could not send the journal insights email: ' . $message);
        }
    }

    private function getStringParameter(string $name): string
    {
        $value = $this->params->get($name);

        return is_scalar($value) ? (string) $value : '';
    }
}
