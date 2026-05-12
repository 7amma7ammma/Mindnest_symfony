<?php

namespace App\Controller;

use App\Entity\TherapySession;
use App\Repository\SessionFeedbackRepository;
use App\Service\PdfGeneratorService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/frontoffice/sessions')]
class PdfController extends AbstractController
{
    /**
     * Download a PDF report for a completed session.
     * Available only after the session is marked Completed.
     * Includes session details + feedback (if any).
     */
    #[Route('/{id}/pdf', name: 'front_session_pdf', methods: ['GET'])]
    public function download(
        Request $request,
        TherapySession $session,
        SessionFeedbackRepository $feedbacks,
        PdfGeneratorService $pdfGenerator,
    ): Response {
        // Auth: only the session's own patient can download
        $userId = $request->getSession()->get('user_id');
        if (!$userId) {
            return $this->redirectToRoute('login');
        }

        if ($session->getPatient()?->getId() !== (int) $userId) {
            $this->addFlash('error', 'You can only download your own session reports.');
            return $this->redirectToRoute('front_session_index');
        }

        if ($session->getSessionStatus() !== 'Completed') {
            $this->addFlash('error', 'Session reports are only available for completed sessions.');
            return $this->redirectToRoute('front_session_show', ['id' => $session->getId()]);
        }

        $feedback = $feedbacks->findOneForSessionAndPatient(
            $session->getId() ?? 0,
            (int) $userId,
        );

        $pdfBytes = $pdfGenerator->generateSessionReport($session, $feedback);

        $filename = sprintf(
            'mindnest-session-%d-%s.pdf',
            $session->getId(),
            $session->getSessionDate()?->format('Y-m-d') ?? 'report',
        );

        return new Response($pdfBytes, Response::HTTP_OK, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Content-Length'      => strlen($pdfBytes),
        ]);
    }
}
