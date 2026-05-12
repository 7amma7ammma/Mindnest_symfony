<?php

namespace App\Controller;

use App\Repository\TherapySessionRepository;
use App\Service\DynamicRoomRegistryService;
use App\Service\DynamicRoomTokenService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/waiting-room')]
class WaitingRoomController extends AbstractController
{
    private const OPEN_BEFORE_MINUTES = 30;
    private const SESSION_TIMEZONE = 'Africa/Tunis';

    #[Route('/{id}', name: 'front_waiting_room', methods: ['GET'])]
    public function enter(
        int $id,
        Request $request,
        TherapySessionRepository $sessions,
        DynamicRoomRegistryService $rooms,
        DynamicRoomTokenService $tokens,
    ): Response {
        $userId = $request->getSession()->get('user_id');
        if (!$userId) {
            return $this->redirectToRoute('login');
        }

        $session = $sessions->find($id);
        if ($session === null) {
            $this->addFlash('error', 'Session not found.');
            return $this->redirectToRoute('front_session_index');
        }

        $currentUserId = (int) $userId;
        $isPatient = $session->getPatient()?->getId() === $currentUserId;
        $isTherapist = $session->getPsychologist()?->getId() === $currentUserId;

        $role = (string) ($request->getSession()->get('user_role') ?? '');

        if (!$isPatient && !$isTherapist && $role !== 'PATIENT') {
            $this->addFlash('error', 'Only patients and the assigned therapist can enter this waiting room.');
            return $this->redirectToRoute('front_session_index');
        }

        if ($session->getSessionStatus() !== 'Scheduled') {
            $this->addFlash('error', 'The waiting room is only available for scheduled sessions.');
            return $this->redirectToRoute('front_session_show', ['id' => $id]);
        }

        $sessionDate = $session->getSessionDate();
        if ($sessionDate === null) {
            $this->addFlash('error', 'This session has no scheduled date.');
            return $this->redirectToRoute('front_session_show', ['id' => $id]);
        }

        $start = $this->dateInSessionTimezone($sessionDate);
        if ($start === null) {
            $this->addFlash('error', 'This session has no scheduled date.');
            return $this->redirectToRoute('front_session_show', ['id' => $id]);
        }

        $nowTs = (new \DateTimeImmutable('now', new \DateTimeZone(self::SESSION_TIMEZONE)))->getTimestamp();
        $startTs = $start->getTimestamp();
        $openFromTs = $startTs - (self::OPEN_BEFORE_MINUTES * 60);
        $endTs = $startTs + ($session->getDurationMinutes() * 60);

        if ($nowTs < $openFromTs) {
            $minsUntilOpen = (int) ceil(($openFromTs - $nowTs) / 60);
            $this->addFlash('info', sprintf(
                'The waiting room opens %d minutes before your session. Come back in %d minute(s)!',
                self::OPEN_BEFORE_MINUTES,
                $minsUntilOpen,
            ));
            return $this->redirectToRoute('front_session_show', ['id' => $id]);
        }

        if ($nowTs > $endTs) {
            $this->addFlash('error', 'Your session window has passed.');
            return $this->redirectToRoute('front_session_show', ['id' => $id]);
        }

        $room = $rooms->createOrReuse([
            'type' => 'session',
            'sessionId' => (string) $session->getId(),
            'roomId' => 'therapy-session-' . $session->getId(),
            'roomName' => sprintf('MindNest Session Room #%d', $session->getId()),
            'topic' => 'therapy waiting room',
            'features' => [
                'chat' => true,
                'video' => true,
                'audio' => true,
                'privateAreas' => true,
                'moderators' => true,
            ],
            'moderators' => [$session->getPsychologist()?->getId()],
        ], $currentUserId, $role);

        $token = $tokens->issue((string) $room['roomId'], $currentUserId, $role, [
            'displayName' => (string) ($request->getSession()->get('user_name') ?? 'MindNest user'),
            'therapySessionId' => $session->getId(),
        ]);

        return $this->redirect($rooms->redirectUrl((string) $room['roomId'], $token));
    }

    private function dateInSessionTimezone(\DateTimeInterface $date): ?\DateTimeImmutable
    {
        return \DateTimeImmutable::createFromFormat(
            'Y-m-d H:i:s',
            $date->format('Y-m-d H:i:s'),
            new \DateTimeZone(self::SESSION_TIMEZONE),
        ) ?: null;
    }
}
