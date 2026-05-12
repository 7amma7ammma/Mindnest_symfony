<?php

namespace App\Twig;

use App\Repository\CoachNotificationRepository;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class CoachNotificationExtension extends AbstractExtension
{
    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly CoachNotificationRepository $coachNotificationRepository,
    ) {
    }

    /**
     * @return array<int, TwigFunction>
     */
    public function getFunctions(): array
    {
        return [
            new TwigFunction('coach_notifications', [$this, 'getCoachNotifications']),
            new TwigFunction('coach_notifications_unread_count', [$this, 'getUnreadCount']),
        ];
    }

    /**
     * @return array<int, \App\Entity\CoachNotification>
     */
    public function getCoachNotifications(int $limit = 6): array
    {
        $request = $this->requestStack->getCurrentRequest();
        if ($request === null) {
            return [];
        }

        $session = $request->getSession();
        if ((string) $session->get('user_role', '') !== 'COACH') {
            return [];
        }

        $coachId = (int) $session->get('user_id', 0);
        if ($coachId <= 0) {
            return [];
        }

        return $this->coachNotificationRepository->findRecentForCoach($coachId, $limit);
    }

    public function getUnreadCount(): int
    {
        $request = $this->requestStack->getCurrentRequest();
        if ($request === null) {
            return 0;
        }

        $session = $request->getSession();
        if ((string) $session->get('user_role', '') !== 'COACH') {
            return 0;
        }

        $coachId = (int) $session->get('user_id', 0);
        if ($coachId <= 0) {
            return 0;
        }

        return $this->coachNotificationRepository->countUnreadForCoach($coachId);
    }
}
