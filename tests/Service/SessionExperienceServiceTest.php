<?php

namespace App\Tests\Service;

use App\Entity\SessionFeedback;
use App\Entity\TherapySession;
use App\Entity\User;
use App\Service\SessionExperienceService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class SessionExperienceServiceTest extends TestCase
{
    public function testBuildSearchPayloadReturnsSummaryResultsAndSuggestions(): void
    {
        $service = new SessionExperienceService($this->createUrlGeneratorMock());

        $flaggedSession = $this->createSession(
            id: 1,
            status: 'Scheduled',
            patientName: 'Alice',
            therapistName: 'Dr Reed',
            date: new \DateTimeImmutable('+1 day', new \DateTimeZone('Africa/Tunis')),
            feedback: $this->createFeedback(2, 'Negative')
        );

        $positiveSession = $this->createSession(
            id: 2,
            status: 'Completed',
            patientName: 'Bob',
            therapistName: 'Dr Joy',
            date: new \DateTimeImmutable('-1 day', new \DateTimeZone('Africa/Tunis')),
            feedback: $this->createFeedback(5, 'Positive')
        );

        $payload = $service->buildSearchPayload(
            [$flaggedSession, $positiveSession],
            'therapist',
            'alice'
        );

        $this->assertSame([
            'total' => 2,
            'scheduled' => 1,
            'completed' => 1,
            'cancelled' => 0,
            'missed' => 0,
            'query' => 'alice',
        ], $payload['summary']);

        $this->assertCount(2, $payload['results']);
        $this->assertSame('Scheduled with Alice', $payload['results'][0]['title']);
        $this->assertSame('Needs follow-up', $payload['results'][0]['feedback_signal']);
        $this->assertSame('/front_therapist_session_show/1', $payload['results'][0]['view_url']);
        $this->assertSame('/front_therapist_session_edit/1', $payload['results'][0]['edit_url']);

        $labels = array_column($payload['suggestions'], 'label');
        $this->assertSame(
            ['Follow-up needed', 'Upcoming queue', 'Positive momentum'],
            $labels
        );
    }

    public function testBuildCalendarEventsUsesScopeSpecificUrlsAndStatusColors(): void
    {
        $service = new SessionExperienceService($this->createUrlGeneratorMock());

        $session = $this->createSession(
            id: 5,
            status: 'Cancelled',
            patientName: 'Nora',
            therapistName: 'Dr Vale',
            date: new \DateTimeImmutable('2026-05-10 14:30:00', new \DateTimeZone('Africa/Tunis')),
            feedback: $this->createFeedback(3, 'Neutral')
        );
        $session->setDurationMinutes(45);

        $events = $service->buildCalendarEvents([$session], 'patient');

        $this->assertCount(1, $events);
        $this->assertSame('Dr Vale', $events[0]['title']);
        $this->assertSame('2026-05-10T14:30:00', $events[0]['start']);
        $this->assertSame('2026-05-10T15:15:00', $events[0]['end']);
        $this->assertSame('#fb7185', $events[0]['backgroundColor']);
        $this->assertFalse($events[0]['editable']);
        $this->assertSame('/front_session_edit_patient/5', $events[0]['url']);
        $this->assertSame('/front_session_show/5', $events[0]['extendedProps']['viewUrl']);
        $this->assertSame('Feedback logged', $events[0]['extendedProps']['feedbackSignal']);
    }

    private function createUrlGeneratorMock(): UrlGeneratorInterface
    {
        $urlGenerator = $this->createMock(UrlGeneratorInterface::class);
        $urlGenerator
            ->method('generate')
            ->willReturnCallback(
                fn (string $route, array $parameters = []): string => '/' . $route . '/' . ($parameters['id'] ?? 'none')
            );

        return $urlGenerator;
    }

    private function createSession(
        int $id,
        string $status,
        string $patientName,
        string $therapistName,
        \DateTimeInterface $date,
        ?SessionFeedback $feedback = null
    ): TherapySession {
        $patient = (new User())->setName($patientName);
        $therapist = (new User())->setName($therapistName);

        $session = (new TherapySession())
            ->setPatient($patient)
            ->setPsychologist($therapist)
            ->setSessionStatus($status)
            ->setSessionDate($date)
            ->setDurationMinutes(60);

        $this->setPrivateProperty($session, 'id', $id);

        if ($feedback !== null) {
            $session->addFeedback($feedback);
        }

        return $session;
    }

    private function createFeedback(?int $rating, ?string $sentiment): SessionFeedback
    {
        $feedback = (new SessionFeedback())
            ->setRating($rating)
            ->setSentiment($sentiment);

        $this->setPrivateProperty($feedback, 'feedbackDate', new \DateTimeImmutable());

        return $feedback;
    }

    private function setPrivateProperty(object $object, string $propertyName, mixed $value): void
    {
        $reflection = new \ReflectionClass($object);
        $property = $reflection->getProperty($propertyName);
        $property->setAccessible(true);
        $property->setValue($object, $value);
    }
}
