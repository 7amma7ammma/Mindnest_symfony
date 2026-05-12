<?php

namespace App\Service;

use App\Entity\SessionFeedback;
use App\Entity\TherapySession;
use Dompdf\Dompdf;
use Dompdf\Options;
use Twig\Environment;

/**
 * Generates a PDF session report using Dompdf.
 *
 * NOTE: The user requested iText7, which is a Java/.NET library and
 *       has no official PHP port. Dompdf is the standard PHP equivalent
 *       used in Symfony projects — it renders HTML → PDF with zero
 *       external binary requirements.
 *
 * Install: composer require dompdf/dompdf
 * Template: templates/pdf/session_report.html.twig
 *
 * Usage in controller:
 *   $pdf = $pdfGenerator->generateSessionReport($session, $feedback);
 *   return new Response($pdf, 200, [
 *       'Content-Type'        => 'application/pdf',
 *       'Content-Disposition' => 'attachment; filename="session-42-report.pdf"',
 *   ]);
 */
class PdfGeneratorService
{
    public function __construct(private readonly Environment $twig) {}

    /**
     * Renders the session report HTML template and converts it to a PDF binary string.
     *
     * @return string Raw PDF bytes — pass directly as an HTTP response body
     */
    public function generateSessionReport(
        TherapySession $session,
        ?SessionFeedback $feedback,
    ): string {
        $html = $this->twig->render('pdf/session_report.html.twig', [
            'session'      => $session,
            'feedback'     => $feedback,
            'generated_at' => new \DateTimeImmutable(),
        ]);

        $options = new Options();
        $options->set('defaultFont', 'Helvetica');
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', false); // security: no external resources

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return (string) $dompdf->output();
    }
}
