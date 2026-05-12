<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\CoachingPlanRepository;
use App\Repository\CommentRepository;
use App\Repository\SessionFeedbackRepository;
use App\Repository\TherapySessionRepository;
use App\Repository\UserRepository;
use App\Service\TherapistMatchingService;
use App\Service\UserInsightService;
use App\Service\UserProfileCompletionService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/frontoffice/profile')]
class ProfileController extends AbstractController
{
    #[Route('', name: 'front_profile_show', methods: ['GET', 'POST'])]
    public function show(
        Request $request,
        UserRepository $users,
        TherapySessionRepository $sessions,
        SessionFeedbackRepository $feedbacks,
        CommentRepository $comments,
        CoachingPlanRepository $plans,
        EntityManagerInterface $entityManager,
        UserProfileCompletionService $profileCompletion,
        TherapistMatchingService $matchingService,
        UserInsightService $insightService,
    ): Response {
        $user = $this->requireCurrentUser($request, $users);
        if (!$user instanceof User) {
            return $user;
        }

        $error = null;

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('front_profile_update', (string) $request->request->get('_token'))) {
                $error = 'Invalid profile update request.';
            }

            $name = trim((string) $request->request->get('name', ''));
            $email = strtolower(trim((string) $request->request->get('email', '')));
            $ageRaw = trim((string) $request->request->get('age', ''));
            $gender = trim((string) $request->request->get('gender', ''));
            $profileBio = trim((string) $request->request->get('profile_bio', ''));
            $specialization = trim((string) $request->request->get('specialization', ''));
            $preferredTherapistGender = trim((string) $request->request->get('preferred_therapist_gender', 'No Preference'));
            $age = $ageRaw === '' ? null : (int) $ageRaw;
            $profilePhoto = $request->files->get('profile_photo');
            $verificationDocument = $request->files->get('verification_document');

            if ($error === null && ($name === '' || $email === '')) {
                $error = 'Name and email are required.';
            }

            if ($error === null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'Please enter a valid email address.';
            }

            if ($error === null && $age !== null && $age <= 0) {
                $error = 'Please enter a valid age.';
            }

            if ($error === null && $gender !== '' && !in_array($gender, User::GENDERS, true)) {
                $error = 'Please choose a valid gender.';
            }

            $existingUser = $users->findOneBy(['email' => $email]);
            if ($error === null && $existingUser !== null && $existingUser->getId() !== $user->getId()) {
                $error = 'Another account already uses this email address.';
            }

            if ($error === null && $user->isPatient() && !in_array($preferredTherapistGender, User::THERAPIST_PREFERENCES, true)) {
                $error = 'Please choose a valid therapist preference.';
            }

            if ($error === null && $user->requiresManualApproval() && $specialization === '') {
                $error = 'Specialization is required for therapist and coach accounts.';
            }

            if ($error === null) {
                $user
                    ->setName($name)
                    ->setEmail($email)
                    ->setAge($age)
                    ->setGender($gender !== '' ? $gender : null)
                    ->setProfileBio($profileBio !== '' ? $profileBio : null)
                    ->setSpecialization($user->requiresManualApproval() ? $specialization : null)
                    ->setPreferredTherapistGender($user->isPatient() ? $preferredTherapistGender : null)
                    ->setUpdatedAt(new \DateTime());

                if ($profilePhoto !== null) {
                    $user->setProfilePhotoFile($profilePhoto);
                }

                if ($verificationDocument !== null) {
                    $user
                        ->setVerificationDocumentFile($verificationDocument)
                        ->setVerificationStatus(User::VERIFICATION_PENDING)
                        ->setStatus(false)
                        ->setVerificationReviewedAt(null)
                        ->setVerificationReviewNotes(null);
                }

                $stats = $this->buildUserStats($user, $sessions, $feedbacks, $comments, $plans);
                $profileHealth = $profileCompletion->evaluate($user);
                $therapistMatches = $matchingService->recommendForPatient($user, 3);
                $summary = $insightService->buildSummary($user, $stats, $therapistMatches, $profileHealth);

                $user
                    ->setAiProfileSummary($summary)
                    ->setLastInsightAt(new \DateTime());

                $entityManager->flush();

                $request->getSession()->set('user_name', $user->getName());
                $request->getSession()->set('user_role', $user->getRole());

                $message = 'Profile updated successfully.';
                if ($verificationDocument !== null && $user->requiresManualApproval()) {
                    $message .= ' Your updated credential document is now waiting for admin review.';
                }
                $message .= ' AI insight refreshed automatically.';
                $this->addFlash('success', $message);

                return $this->redirectToRoute('front_profile_show');
            }
        }

        $stats = $this->buildUserStats($user, $sessions, $feedbacks, $comments, $plans);
        $profileHealth = $profileCompletion->evaluate($user);
        $therapistMatches = $matchingService->recommendForPatient($user, 3);
        $insightSummary = $user->getAiProfileSummary() ?: $insightService->buildFallbackSummary($user, $stats, $therapistMatches, $profileHealth);

        return $this->render('front_office/profile/show.html.twig', [
            'user' => $user,
            'error' => $error,
            'stats' => $stats,
            'profile_health' => $profileHealth,
            'therapist_matches' => $therapistMatches,
            'insight_summary' => $insightSummary,
            'genders' => User::GENDERS,
            'therapist_preferences' => User::THERAPIST_PREFERENCES,
        ]);
    }

    #[Route('/delete', name: 'front_profile_delete', methods: ['POST'])]
    public function delete(Request $request, UserRepository $users, EntityManagerInterface $entityManager): Response
    {
        $user = $this->requireCurrentUser($request, $users);
        if (!$user instanceof User) {
            return $user;
        }

        if (!$this->isCsrfTokenValid('front_profile_delete', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid delete request.');

            return $this->redirectToRoute('front_profile_show');
        }

        try {
            $entityManager->remove($user);
            $entityManager->flush();
            $request->getSession()->invalidate();
            $this->addFlash('success', 'Your account was deleted.');

            return $this->redirectToRoute('app_entry');
        } catch (\Throwable) {
            $this->addFlash('error', 'This account could not be deleted because it is still linked to other records.');

            return $this->redirectToRoute('front_profile_show');
        }
    }

    #[Route('/refresh-insights', name: 'front_profile_refresh_insights', methods: ['POST'])]
    public function refreshInsights(
        Request $request,
        UserRepository $users,
        TherapySessionRepository $sessions,
        SessionFeedbackRepository $feedbacks,
        CommentRepository $comments,
        CoachingPlanRepository $plans,
        UserProfileCompletionService $profileCompletion,
        TherapistMatchingService $matchingService,
        UserInsightService $insightService,
        EntityManagerInterface $entityManager,
    ): Response {
        $user = $this->requireCurrentUser($request, $users);
        if (!$user instanceof User) {
            return $user;
        }

        if (!$this->isCsrfTokenValid('front_profile_refresh_insights', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid insight refresh request.');

            return $this->redirectToRoute('front_profile_show');
        }

        $stats = $this->buildUserStats($user, $sessions, $feedbacks, $comments, $plans);
        $profileHealth = $profileCompletion->evaluate($user);
        $therapistMatches = $matchingService->recommendForPatient($user, 3);
        $summary = $insightService->buildSummary($user, $stats, $therapistMatches, $profileHealth);

        $user
            ->setAiProfileSummary($summary)
            ->setLastInsightAt(new \DateTime());

        $entityManager->flush();
        $this->addFlash('success', 'Profile insights refreshed successfully.');

        return $this->redirectToRoute('front_profile_show');
    }

    private function requireCurrentUser(Request $request, UserRepository $users): User|Response
    {
        $userId = (int) $request->getSession()->get('user_id', 0);
        if ($userId <= 0) {
            return $this->redirectToRoute('login');
        }

        $user = $users->find($userId);
        if (!$user) {
            $request->getSession()->invalidate();

            return $this->redirectToRoute('login');
        }

        return $user;
    }

    /**
     * @return array{
     *     patient_sessions:int,
     *     therapist_sessions:int,
     *     feedbacks:int,
     *     comments:int,
     *     plans:int,
     *     avg_rating:float|null
     * }
     */
    private function buildUserStats(
        User $user,
        TherapySessionRepository $sessions,
        SessionFeedbackRepository $feedbacks,
        CommentRepository $comments,
        CoachingPlanRepository $plans,
    ): array {
        $userId = $user->getId();

        return [
            'patient_sessions' => $sessions->count(['patient' => $user]),
            'therapist_sessions' => $sessions->count(['psychologist' => $user]),
            'feedbacks' => $feedbacks->count(['patientId' => $userId]),
            'comments' => $comments->count(['userId' => $userId]),
            'plans' => $plans->count(['userId' => $userId]),
            'avg_rating' => $userId !== null ? $feedbacks->getAverageRatingForPatient($userId) : null,
        ];
    }
}
