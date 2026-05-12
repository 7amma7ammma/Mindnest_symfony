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
use App\Service\UserNotificationService;
use App\Service\UserProfileCompletionService;
use Doctrine\ORM\EntityManagerInterface;
use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Knp\Component\Pager\PaginatorInterface;

#[Route('/backoffice/users')]
class AdminUserController extends AbstractController
{
    public function __construct(private ValidatorInterface $validator) {}

    #[Route('', name: 'back_user_index', methods: ['GET'])]
    public function index(
        Request $request,
        UserRepository $userRepository,
        PaginatorInterface $paginator
    ): Response {
        $this->requireAdmin($request);

        // Your existing filter params
        $filters = [
            'q'            => $request->query->get('q', ''),
            'role'         => $request->query->get('role', ''),
            'status'       => $request->query->get('status', ''),
            'verification' => $request->query->get('verification', ''),
        ];

        // Get the query (not the result) from your repository
        $query = $userRepository->findAdminFilteredQuery($filters);

        // Paginate
        $pagination = $paginator->paginate(
            $query,
            $request->query->getInt('page', 1), // current page
            20                                   // per page
        );

        return $this->render('back_office/user/index.html.twig', [
            'pagination' => $pagination,
            'filters'    => $filters,
            'pending_approvals' => $userRepository->countPending(),
        ]);
    }

    #[Route('/export-pdf', name: 'back_user_export_pdf', methods: ['GET'])]
    public function exportPdf(Request $request, UserRepository $users): Response
    {
        if ($guard = $this->requireAdmin($request)) {
            return $guard;
        }

        $filters = [
            'q'            => trim((string) $request->query->get('q', '')),
            'role'         => trim((string) $request->query->get('role', '')),
            'status'       => trim((string) $request->query->get('status', '')),
            'verification' => trim((string) $request->query->get('verification', '')),
        ];

        $filteredUsers = $users->findAdminFiltered($filters);

        $html = $this->renderView('back_office/user/export_pdf.html.twig', [
            'users'       => $filteredUsers,
            'filters'     => $filters,
            'exported_at' => new \DateTime(),
        ]);

        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        $filename = 'mindnest-users-' . (new \DateTime())->format('Y-m-d') . '.pdf';

        return new Response(
            $dompdf->output(),
            200,
            [
                'Content-Type'        => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            ]
        );
    }

    #[Route('/new', name: 'back_user_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        UserRepository $users,
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $hasher,
    ): Response {
        if ($guard = $this->requireAdmin($request)) {
            return $guard;
        }

        $allowedRoles = User::ADMIN_MANAGED_ROLES;
        $error        = null;
        $formData     = [
            'name'                       => trim((string) $request->request->get('name', '')),
            'email'                      => strtolower(trim((string) $request->request->get('email', ''))),
            'role'                       => strtoupper(trim((string) $request->request->get('role', 'PATIENT'))),
            'gender'                     => trim((string) $request->request->get('gender', '')),
            'age'                        => trim((string) $request->request->get('age', '')),
            'profile_bio'                => trim((string) $request->request->get('profile_bio', '')),
            'specialization'             => trim((string) $request->request->get('specialization', '')),
            'preferred_therapist_gender' => trim((string) $request->request->get('preferred_therapist_gender', 'No Preference')),
            'status'                     => (string) $request->request->get('status', 'active'),
            'verification_status'        => trim((string) $request->request->get('verification_status', User::VERIFICATION_NOT_REQUIRED)),
        ];

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('back_user_new', (string) $request->request->get('_token'))) {
                $error = 'Invalid create request.';
            }

            $password             = (string) $request->request->get('password', '');
            $age                  = $formData['age'] === '' ? null : (int) $formData['age'];
            $role                 = in_array($formData['role'], $allowedRoles, true) ? $formData['role'] : 'PATIENT';
            $status               = $formData['status'] !== 'blocked';
            $requiresApproval     = in_array($role, ['THERAPIST', 'COACH'], true);
            $profilePhoto         = $request->files->get('profile_photo');
            $verificationDocument = $request->files->get('verification_document');

            if ($error === null && ($formData['name'] === '' || $formData['email'] === '' || $password === '')) {
                $error = 'Name, email, and password are required.';
            }
            if ($error === null && !filter_var($formData['email'], FILTER_VALIDATE_EMAIL)) {
                $error = 'Please enter a valid email address.';
            }
            if ($error === null && strlen($password) < 6) {
                $error = 'Password must be at least 6 characters long.';
            }
            if ($error === null && $age !== null && $age <= 0) {
                $error = 'Please enter a valid age.';
            }
            if ($error === null && $formData['gender'] !== '' && !in_array($formData['gender'], User::GENDERS, true)) {
                $error = 'Please choose a valid gender.';
            }
            if ($error === null && $users->findOneBy(['email' => $formData['email']]) !== null) {
                $error = 'An account with this email already exists.';
            }
            if ($error === null && $requiresApproval && $formData['specialization'] === '') {
                $error = 'Specialization is required for therapist and coach accounts.';
            }
            if ($error === null && $requiresApproval && $verificationDocument === null && $formData['verification_status'] !== User::VERIFICATION_APPROVED) {
                $error = 'Please upload a verification document or mark the profile as already approved.';
            }

            if ($error === null) {
                $verificationStatus = $requiresApproval
                    ? $formData['verification_status']
                    : User::VERIFICATION_NOT_REQUIRED;

                $user = (new User())
                    ->setName($formData['name'])
                    ->setEmail($formData['email'])
                    ->setRole($role)
                    ->setAge($age)
                    ->setGender($formData['gender'] !== '' ? $formData['gender'] : null)
                    ->setProfileBio($formData['profile_bio'] !== '' ? $formData['profile_bio'] : null)
                    ->setSpecialization($requiresApproval ? $formData['specialization'] : null)
                    ->setPreferredTherapistGender($role === 'PATIENT' ? $formData['preferred_therapist_gender'] : null)
                    ->setVerificationStatus($verificationStatus)
                    ->setStatus($status)
                    ->setCreatedAt(new \DateTime())
                    ->setUpdatedAt(new \DateTime());

                // Hash the password before persisting
                $user->setPassword($hasher->hashPassword($user, $password));

                // Same pattern — validate before persisting
                $errors = $this->validator->validate($user);
                if (count($errors) > 0) {
                    foreach ($errors as $error) {
                        $this->addFlash('error', $error->getPropertyPath() . ': ' . $error->getMessage());
                    }
                    return $this->redirectToRoute('back_user_new');
                }

                if ($profilePhoto !== null) {
                    $user->setProfilePhotoFile($profilePhoto);
                }
                if ($verificationDocument !== null) {
                    $user->setVerificationDocumentFile($verificationDocument);
                }
                if ($requiresApproval && $verificationStatus === User::VERIFICATION_PENDING) {
                    $user->setStatus(false);
                }
                if ($requiresApproval && in_array($verificationStatus, [User::VERIFICATION_APPROVED, User::VERIFICATION_REJECTED], true)) {
                    $user->setVerificationReviewedAt(new \DateTime());
                }

                $entityManager->persist($user);
                $entityManager->flush();

                $this->addFlash('success', 'User created successfully.');

                return $this->redirectToRoute('back_user_show', ['id' => $user->getId()]);
            }
        }

        return $this->render('back_office/user/new.html.twig', [
            'error'                 => $error,
            'form_data'             => $formData,
            'roles'                 => $allowedRoles,
            'genders'               => User::GENDERS,
            'therapist_preferences' => User::THERAPIST_PREFERENCES,
            'verification_statuses' => [
                User::VERIFICATION_NOT_REQUIRED,
                User::VERIFICATION_PENDING,
                User::VERIFICATION_APPROVED,
                User::VERIFICATION_REJECTED,
            ],
        ]);
    }

    #[Route('/{id}', name: 'back_user_show', methods: ['GET'])]
    public function show(
        Request $request,
        User $user,
        TherapySessionRepository $sessions,
        SessionFeedbackRepository $feedbacks,
        CommentRepository $comments,
        CoachingPlanRepository $plans,
        UserProfileCompletionService $profileCompletion,
        TherapistMatchingService $matchingService,
        UserInsightService $insightService,
    ): Response {
        if ($guard = $this->requireAdmin($request)) {
            return $guard;
        }

        $stats            = $this->buildUserStats($user, $sessions, $feedbacks, $comments, $plans);
        $profileHealth    = $profileCompletion->evaluate($user);
        $therapistMatches = $matchingService->recommendForPatient($user, 3);
        $insightSummary   = $user->getAiProfileSummary() ?: $insightService->buildFallbackSummary($user, $stats, $therapistMatches, $profileHealth);

        return $this->render('back_office/user/show.html.twig', [
            'user'              => $user,
            'stats'             => $stats,
            'profile_health'    => $profileHealth,
            'therapist_matches' => $therapistMatches,
            'insight_summary'   => $insightSummary,
        ]);
    }

    #[Route('/{id}/toggle-status', name: 'back_user_toggle_status', methods: ['POST'])]
    public function toggleStatus(Request $request, User $user, EntityManagerInterface $entityManager): Response
    {
        if ($guard = $this->requireAdmin($request)) {
            return $guard;
        }

        if (!$this->isCsrfTokenValid('back_user_toggle_' . $user->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid status update request.');
            return $this->redirectBackToUser($request, $user);
        }

        $currentAdminId = (int) $request->getSession()->get('user_id', 0);
        if ($currentAdminId === $user->getId()) {
            $this->addFlash('error', 'You cannot block your own admin account.');
            return $this->redirectBackToUser($request, $user);
        }

        if ($user->requiresManualApproval() && !$user->isApproved()) {
            $this->addFlash('error', 'This professional account must be approved before it can be blocked or unblocked.');
            return $this->redirectBackToUser($request, $user);
        }

        $user->setStatus(!$user->isActive());
        $entityManager->flush();

        $this->addFlash('success', $user->isActive() ? 'User unblocked successfully.' : 'User blocked successfully.');

        return $this->redirectBackToUser($request, $user);
    }

    #[Route('/{id}/review', name: 'back_user_review', methods: ['POST'])]
    public function review(
        Request $request,
        User $user,
        EntityManagerInterface $entityManager,
        UserNotificationService $notifications,
    ): Response {
        if ($guard = $this->requireAdmin($request)) {
            return $guard;
        }

        if (!$this->isCsrfTokenValid('back_user_review_' . $user->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid review request.');
            return $this->redirectToRoute('back_user_show', ['id' => $user->getId()]);
        }

        if (!$user->requiresManualApproval()) {
            $this->addFlash('error', 'This account does not require professional verification.');
            return $this->redirectToRoute('back_user_show', ['id' => $user->getId()]);
        }

        if (!$user->canBeReviewed()) {
            $this->addFlash('error', 'This account has already been reviewed and cannot be approved or rejected again.');
            return $this->redirectToRoute('back_user_show', ['id' => $user->getId()]);
        }

        $decision = (string) $request->request->get('decision', '');
        $notes    = trim((string) $request->request->get('notes', ''));

        if (!in_array($decision, ['approve', 'reject'], true)) {
            $this->addFlash('error', 'Please choose a valid review decision.');
            return $this->redirectToRoute('back_user_show', ['id' => $user->getId()]);
        }

        $approved = $decision === 'approve';

        $user
            ->setVerificationStatus($approved ? User::VERIFICATION_APPROVED : User::VERIFICATION_REJECTED)
            ->setStatus($approved)
            ->setVerificationReviewedAt(new \DateTime())
            ->setVerificationReviewNotes($notes !== '' ? $notes : null);

        $entityManager->flush();

        if ($approved) {
            $notifications->sendApprovalNotification($user);
            $this->addFlash('success', 'Professional profile approved. A confirmation email has been sent to the user.');
        } else {
            $notifications->sendRejectionNotification($user);
            $this->addFlash('success', 'Professional profile rejected. The user has been notified by email.');
        }

        return $this->redirectToRoute('back_user_show', ['id' => $user->getId()]);
    }

    #[Route('/{id}/reapply', name: 'back_user_reapply', methods: ['POST'])]
    public function reapply(Request $request, User $user, EntityManagerInterface $entityManager): Response
    {
        if ($guard = $this->requireAdmin($request)) {
            return $guard;
        }

        if (!$this->isCsrfTokenValid('back_user_reapply_' . $user->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid reapply request.');
            return $this->redirectToRoute('back_user_show', ['id' => $user->getId()]);
        }

        if (!$user->canReapply()) {
            $this->addFlash('error', 'Only rejected accounts can be reset to pending.');
            return $this->redirectToRoute('back_user_show', ['id' => $user->getId()]);
        }

        $user
            ->setVerificationStatus(User::VERIFICATION_PENDING)
            ->setStatus(false)
            ->setVerificationReviewedAt(null)
            ->setVerificationReviewNotes(null);

        $entityManager->flush();

        $this->addFlash('success', 'Account has been reset to pending. The admin can now review it again.');

        return $this->redirectToRoute('back_user_show', ['id' => $user->getId()]);
    }

    #[Route('/{id}/delete', name: 'back_user_delete', methods: ['POST'])]
    public function delete(Request $request, User $user, EntityManagerInterface $entityManager): Response
    {
        if ($guard = $this->requireAdmin($request)) {
            return $guard;
        }

        if (!$this->isCsrfTokenValid('back_user_delete_' . $user->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Invalid delete request.');
            return $this->redirectBackToUser($request, $user);
        }

        $currentAdminId = (int) $request->getSession()->get('user_id', 0);
        if ($currentAdminId === $user->getId()) {
            $this->addFlash('error', 'You cannot delete your own admin account here.');
            return $this->redirectBackToUser($request, $user);
        }

        try {
            $entityManager->remove($user);
            $entityManager->flush();
            $this->addFlash('success', 'User deleted successfully.');
            return $this->redirectToRoute('back_user_index');
        } catch (\Throwable) {
            $this->addFlash('error', 'This user could not be deleted because the account is linked to other records.');
            return $this->redirectBackToUser($request, $user);
        }
    }

    private function requireAdmin(Request $request): ?Response
    {
        $userId = $request->getSession()->get('user_id');
        $role   = (string) $request->getSession()->get('user_role', '');

        if (!$userId) {
            return $this->redirectToRoute('login');
        }

        return match ($role) {
            'ADMIN'     => null,
            'THERAPIST' => $this->redirectToRoute('front_therapist_dashboard'),
            'COACH'     => $this->redirectToRoute('front_coaching_plan_index'),
            default     => $this->redirectToRoute('front_content_index'),
        };
    }

    private function redirectBackToUser(Request $request, User $user): Response
    {
        return (string) $request->request->get('from', 'show') === 'index'
            ? $this->redirectToRoute('back_user_index')
            : $this->redirectToRoute('back_user_show', ['id' => $user->getId()]);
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
            'patient_sessions'   => $sessions->count(['patient' => $user]),
            'therapist_sessions' => $sessions->count(['psychologist' => $user]),
            'feedbacks'          => $feedbacks->count(['patientId' => $userId]),
            'comments'           => $comments->count(['userId' => $userId]),
            'plans'              => $plans->count(['userId' => $userId]),
            'avg_rating'         => $userId !== null ? $feedbacks->getAverageRatingForPatient($userId) : null,
        ];
    }
}
