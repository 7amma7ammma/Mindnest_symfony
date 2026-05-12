<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\EmailValidationService;
use App\Service\GoogleAuthService;
use App\Service\HibpService;
use App\Service\UserNotificationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class SecurityController extends AbstractController
{
    public function __construct(
        private readonly ValidatorInterface      $validator,
        private readonly EmailValidationService  $emailValidator,
        private readonly HibpService             $hibp,
        private readonly UserNotificationService $notifier,
        private readonly GoogleAuthService       $googleAuth,
    ) {}

    // ── Entry point ───────────────────────────────────────────────────────────

    #[Route('/', name: 'app_entry', methods: ['GET'])]
    public function entry(Request $request): Response
    {
        if ($request->getSession()->get('user_id')) {
            return $this->redirectBasedOnRole((string) $request->getSession()->get('user_role', 'PATIENT'));
        }

        return $this->render('front_office/home/index.html.twig');
    }

    // ── Login ─────────────────────────────────────────────────────────────────

    #[Route('/login', name: 'login', methods: ['GET', 'POST'])]
    public function login(
        Request $request,
        UserRepository $users,
        UserPasswordHasherInterface $hasher,
        EntityManagerInterface $entityManager,
        RateLimiterFactory $loginLimiterLimiter,
    ): Response {
        if ($request->getSession()->get('user_id')) {
            return $this->redirectBasedOnRole((string) $request->getSession()->get('user_role', 'PATIENT'));
        }

        $error       = null;
        $lastEmail   = trim((string) $request->request->get('email', ''));
        $hibpWarning = null;

        if ($request->isMethod('POST')) {
            $limiter = $loginLimiterLimiter->create($request->getClientIp());
            if (false === $limiter->consume(1)->isAccepted()) {
                $error = 'Too many login attempts. Please wait a minute and try again.';
                return $this->render('front_office/auth/login.html.twig', [
                    'error'        => $error,
                    'last_email'   => $lastEmail,
                    'hibp_warning' => null,
                ]);
            }

            if (!$this->isCsrfTokenValid('mindnest_login', (string) $request->request->get('_token'))) {
                $error = 'Your session expired. Please try signing in again.';
            }

            $email     = strtolower(trim((string) $request->request->get('email', '')));
            $password  = (string) $request->request->get('password', '');
            $lastEmail = $email;

            if ($error === null && ($email === '' || $password === '')) {
                $error = 'Please enter both your email and password.';
            }

            $user = $error === null ? $users->findOneBy(['email' => $email]) : null;

            if ($error === null && !$user instanceof User) {
                $error = 'Invalid email or password.';
            } elseif ($error === null && $user instanceof User) {
                $storedPassword = $user->getPassword();
                $isHashed       = str_starts_with($storedPassword, '$2y$')
                    || str_starts_with($storedPassword, '$argon2i$')
                    || str_starts_with($storedPassword, '$argon2id$');

                $isValid = $isHashed
                    ? $hasher->isPasswordValid($user, $password)
                    : $storedPassword === $password;

                if (!$isValid) {
                    $error = 'Invalid email or password.';
                } elseif (!$user->isActive()) {
                    if ($user->requiresManualApproval()) {
                        $error = match ($user->getVerificationStatus()) {
                            User::VERIFICATION_REJECTED => 'Your professional profile was rejected by the admin review workflow.',
                            User::VERIFICATION_PENDING  => 'Your account is waiting for admin approval.',
                            default                     => 'Your account is currently inactive.',
                        };
                    } else {
                        $error = 'Your account is currently inactive.';
                    }
                } else {
                    if (!$isHashed) {
                        $user->setPassword($hasher->hashPassword($user, $password));
                        $entityManager->flush();
                    }

                    if ($this->hibp->isPwned($password)) {
                        $hibpWarning = 'Your password has appeared in a known data breach. We strongly recommend changing it after signing in.';
                    }

                    $session = $request->getSession();
                    $session->invalidate();
                    $session = $request->getSession();
                    $session->migrate(true);
                    $session->set('user_id', $user->getId());
                    $session->set('user_name', $user->getName());
                    $session->set('user_role', $user->getRole());

                    if ($hibpWarning) {
                        $this->addFlash('hibp_warning', $hibpWarning);
                    } else {
                        $this->addFlash('success', sprintf('Welcome back, %s.', $user->getName()));
                    }

                    return $this->redirectBasedOnRole($user->getRole());
                }
            }
        }

        return $this->render('front_office/auth/login.html.twig', [
            'error'        => $error,
            'last_email'   => $lastEmail,
            'hibp_warning' => $hibpWarning,
        ]);
    }

    // ── Signup ────────────────────────────────────────────────────────────────

    #[Route('/signup', name: 'signup', methods: ['GET', 'POST'])]
    public function signup(
        Request $request,
        UserRepository $users,
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $hasher,
    ): Response {
        if ($request->getSession()->get('user_id')) {
            return $this->redirectBasedOnRole((string) $request->getSession()->get('user_role', 'PATIENT'));
        }

        $allowedRoles = User::PUBLIC_SIGNUP_ROLES;
        $formData     = [
            'name'                       => trim((string) $request->request->get('name', '')),
            'email'                      => strtolower(trim((string) $request->request->get('email', ''))),
            'age'                        => trim((string) $request->request->get('age', '')),
            'gender'                     => trim((string) $request->request->get('gender', '')),
            'role'                       => strtoupper(trim((string) $request->request->get('role', 'PATIENT'))),
            'profile_bio'                => trim((string) $request->request->get('profile_bio', '')),
            'specialization'             => trim((string) $request->request->get('specialization', '')),
            'preferred_therapist_gender' => trim((string) $request->request->get('preferred_therapist_gender', 'No Preference')),
        ];
        $error = null;

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('mindnest_signup', (string) $request->request->get('_token'))) {
                $error = 'Your session expired. Please try signing up again.';
            }

            if ($error === null) {
                $check = $this->emailValidator->validate($formData['email']);
                if (!$check['valid']) {
                    if (!empty($check['disposable'])) {
                        $this->addFlash('error', 'Disposable email addresses are not allowed.');
                    } elseif (empty($check['mx_found'])) {
                        $this->addFlash('error', 'This email domain does not exist.');
                    } elseif (!empty($check['high_risk'])) {
                        $this->addFlash('error', 'This email address has been flagged as high risk.');
                    } else {
                        $this->addFlash('error', 'Please enter a valid email address.');
                    }
                    return $this->redirectToRoute('signup');
                }
            }

            $password             = (string) $request->request->get('password', '');
            $confirmPassword      = (string) $request->request->get('confirm_password', '');
            $age                  = $formData['age'] === '' ? null : (int) $formData['age'];
            $gender               = $formData['gender'] === '' ? null : $formData['gender'];
            $role                 = in_array($formData['role'], $allowedRoles, true) ? $formData['role'] : 'PATIENT';
            $requiresApproval     = in_array($role, ['THERAPIST', 'COACH'], true);
            $profilePhoto         = $request->files->get('profile_photo');
            $verificationDocument = $request->files->get('verification_document');

            if ($error === null && ($formData['name'] === '' || $formData['email'] === '' || $password === '')) {
                $error = 'Name, email, and password are required.';
            }
            if ($error === null && !filter_var($formData['email'], FILTER_VALIDATE_EMAIL)) {
                $error = 'Please enter a valid email address.';
            }
            if ($error === null && $confirmPassword !== $password) {
                $error = 'Password confirmation does not match.';
            }
            if ($error === null && strlen($password) < 8) {
                $error = 'Password must be at least 8 characters long.';
            }
            if ($error === null && $age !== null && $age <= 0) {
                $error = 'Please enter a valid age.';
            }
            if ($error === null && $gender !== null && !in_array($gender, User::GENDERS, true)) {
                $error = 'Please choose a valid gender.';
            }
            if ($error === null && $users->findOneBy(['email' => $formData['email']]) !== null) {
                $error = 'An account with this email already exists.';
            }
            if ($error === null && $requiresApproval && $formData['specialization'] === '') {
                $error = 'Specialization is required for therapist and coach accounts.';
            }
            if ($error === null && $requiresApproval && $verificationDocument === null) {
                $error = 'A verification document is required for therapist and coach accounts.';
            }
            if ($error === null && $role === 'PATIENT' && !in_array($formData['preferred_therapist_gender'], User::THERAPIST_PREFERENCES, true)) {
                $error = 'Please choose a valid therapist preference.';
            }
            if ($error === null && $this->hibp->isPwned($password)) {
                $error = 'This password has appeared in a known data breach and cannot be used. Please choose a stronger, unique password.';
            }

            if ($error === null) {
                $user = (new User())
                    ->setName($formData['name'])
                    ->setEmail($formData['email'])
                    ->setAge($age)
                    ->setGender($gender)
                    ->setRole($role)
                    ->setProfileBio($formData['profile_bio'] !== '' ? $formData['profile_bio'] : null)
                    ->setSpecialization($requiresApproval ? $formData['specialization'] : null)
                    ->setPreferredTherapistGender($role === 'PATIENT' ? $formData['preferred_therapist_gender'] : null)
                    ->setVerificationStatus($requiresApproval ? User::VERIFICATION_PENDING : User::VERIFICATION_NOT_REQUIRED)
                    ->setStatus(!$requiresApproval)
                    ->setCreatedAt(new \DateTime())
                    ->setUpdatedAt(new \DateTime());

                $user->setPassword($hasher->hashPassword($user, $password));

                $errors = $this->validator->validate($user);
                if (count($errors) > 0) {
                    foreach ($errors as $validationError) {
                        $this->addFlash('error', $validationError->getMessage());
                    }
                    return $this->redirectToRoute('signup');
                }

                if ($profilePhoto !== null) {
                    $user->setProfilePhotoFile($profilePhoto);
                }
                if ($verificationDocument !== null) {
                    $user->setVerificationDocumentFile($verificationDocument);
                }

                $entityManager->persist($user);
                $entityManager->flush();

                if ($requiresApproval) {
                    $this->addFlash('success', 'Account created. Your professional account is waiting for admin approval.');
                } else {
                    $this->addFlash('success', 'Account created successfully. You can now sign in.');
                }

                return $this->redirectToRoute('login');
            }
        }

        return $this->render('front_office/auth/signup.html.twig', [
            'error'                 => $error,
            'form_data'             => $formData,
            'roles'                 => $allowedRoles,
            'genders'               => User::GENDERS,
            'therapist_preferences' => User::THERAPIST_PREFERENCES,
        ]);
    }

    // ── Google OAuth — Step 1: redirect to Google ─────────────────────────────

    #[Route('/auth/google', name: 'auth_google', methods: ['GET'])]
    public function googleRedirect(Request $request): Response
    {
        $state = bin2hex(random_bytes(16));
        $request->getSession()->set('google_oauth_state', $state);

        return $this->redirect($this->googleAuth->getAuthorizationUrl($state));
    }

    // ── Google OAuth — Step 2: callback ───────────────────────────────────────

    #[Route('/auth/google/callback', name: 'auth_google_callback', methods: ['GET'])]
    public function googleCallback(
        Request $request,
        UserRepository $users,
        EntityManagerInterface $entityManager,
    ): Response {
        // CSRF state check
        $sessionState  = (string) $request->getSession()->get('google_oauth_state', '');
        $returnedState = (string) $request->query->get('state', '');

        if ($sessionState === '' || $sessionState !== $returnedState) {
            $this->addFlash('error', 'Invalid OAuth state. Please try signing in again.');
            return $this->redirectToRoute('login');
        }

        $request->getSession()->remove('google_oauth_state');

        // User denied access on Google screen
        if ($request->query->has('error')) {
            $this->addFlash('error', 'Google sign-in was cancelled or denied.');
            return $this->redirectToRoute('login');
        }

        // Exchange code → access token
        $code   = (string) $request->query->get('code', '');
        $tokens = $this->googleAuth->fetchTokens($code);

        if ($tokens === null) {
            $this->addFlash('error', 'Failed to authenticate with Google. Please try again.');
            return $this->redirectToRoute('login');
        }

        // Fetch Google profile
        $googleUser = $this->googleAuth->fetchUserInfo($tokens['access_token']);

        if ($googleUser === null) {
            $this->addFlash('error', 'Could not retrieve your Google profile. Please try again.');
            return $this->redirectToRoute('login');
        }

        $googleId = $googleUser['sub'];
        $email    = $googleUser['email'];
        $name     = $googleUser['name'];

        // Case 1: already linked Google account
        $user = $users->findOneBy(['googleId' => $googleId]);

        // Case 2: same email exists → link Google to it
        if ($user === null) {
            $user = $users->findOneBy(['email' => $email]);
            if ($user instanceof User) {
                $user->setGoogleId($googleId);
                $entityManager->flush();
            }
        }

        // Case 3: brand new → auto-register as PATIENT
        if ($user === null) {
            $user = (new User())
                ->setName($name)
                ->setEmail($email)
                ->setGoogleId($googleId)
                ->setRole('PATIENT')
                ->setStatus(true)
                ->setVerificationStatus(User::VERIFICATION_NOT_REQUIRED)
                ->setPassword('') // Google-only — no password needed
                ->setCreatedAt(new \DateTime())
                ->setUpdatedAt(new \DateTime());

            $entityManager->persist($user);
            $entityManager->flush();

            $this->addFlash('success', sprintf(
                'Welcome to MindNest, %s! Your account has been created via Google.',
                $user->getName()
            ));
        }

        // Block inactive accounts
        if (!$user->isActive()) {
            $error = match (true) {
                $user->requiresManualApproval()
                    && $user->getVerificationStatus() === User::VERIFICATION_PENDING
                    => 'Your account is waiting for admin approval.',
                $user->requiresManualApproval()
                    && $user->getVerificationStatus() === User::VERIFICATION_REJECTED
                    => 'Your professional profile was rejected.',
                default => 'Your account is currently inactive.',
            };
            $this->addFlash('error', $error);
            return $this->redirectToRoute('login');
        }

        // Create session
        $session = $request->getSession();
        $session->invalidate();
        $session = $request->getSession();
        $session->migrate(true);
        $session->set('user_id', $user->getId());
        $session->set('user_name', $user->getName());
        $session->set('user_role', $user->getRole());

        $this->addFlash('success', sprintf('Welcome back, %s!', $user->getName()));

        return $this->redirectBasedOnRole($user->getRole());
    }

    // ── Abstract API Email check (AJAX) ───────────────────────────────────────

    #[Route('/check-email', name: 'check_email', methods: ['POST'])]
    public function checkEmail(Request $request): JsonResponse
    {
        $email = trim((string) $request->request->get('email', ''));

        if ($email === '') {
            return $this->json(['status' => 'empty']);
        }

        $check = $this->emailValidator->validate($email);

        if (!empty($check['disposable'])) {
            return $this->json(['status' => 'invalid', 'message' => 'Disposable emails are not allowed.']);
        }
        if (empty($check['mx_found'])) {
            return $this->json(['status' => 'invalid', 'message' => 'This email domain does not exist.']);
        }
        if (!empty($check['high_risk'])) {
            return $this->json(['status' => 'invalid', 'message' => 'This email address has been flagged as high risk.']);
        }
        if (!$check['valid']) {
            return $this->json(['status' => 'invalid', 'message' => 'This email address is not valid.']);
        }

        return $this->json(['status' => 'valid', 'message' => 'Email looks good!']);
    }

    // ── HIBP Password check (AJAX) ────────────────────────────────────────────

    #[Route('/check-password-breach', name: 'check_password_breach', methods: ['POST'])]
    public function checkPasswordBreach(Request $request): JsonResponse
    {
        $password = (string) $request->request->get('password', '');

        if (strlen($password) < 3) {
            return $this->json(['pwned' => false]);
        }

        $count = $this->hibp->getPwnedCount($password);

        return $this->json([
            'pwned' => $count > 0,
            'count' => $count,
        ]);
    }

    // ── Forgot Password — Step 1 ──────────────────────────────────────────────

    #[Route('/forgot-password', name: 'forgot_password', methods: ['GET', 'POST'])]
    public function forgotPassword(
        Request $request,
        UserRepository $users,
        EntityManagerInterface $entityManager,
    ): Response {
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('mindnest_forgot', (string) $request->request->get('_token'))) {
                $this->addFlash('error', 'Your session expired. Please try again.');
                return $this->redirectToRoute('forgot_password');
            }

            $email = strtolower(trim((string) $request->request->get('email', '')));
            $user  = $users->findOneBy(['email' => $email]);

            $this->addFlash('success', 'If an account with that email exists, a password-reset link has been sent.');

            if ($user instanceof User) {
                $token     = bin2hex(random_bytes(32));
                $expiresAt = new \DateTime('+1 hour');

                $user->setResetToken($token);
                $user->setResetTokenExpiresAt($expiresAt);
                $entityManager->flush();

                $resetUrl = $this->generateUrl(
                    'reset_password',
                    ['token' => $token],
                    UrlGeneratorInterface::ABSOLUTE_URL
                );

                $this->notifier->sendPasswordResetEmail($user, $resetUrl);
            }

            return $this->redirectToRoute('forgot_password');
        }

        return $this->render('front_office/auth/forgot_password.html.twig');
    }

    // ── Reset Password — Step 2 ───────────────────────────────────────────────

    #[Route('/reset-password', name: 'reset_password', methods: ['GET', 'POST'])]
    public function resetPassword(
        Request $request,
        UserRepository $users,
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $hasher,
    ): Response {
        $token = trim((string) $request->query->get('token', ''));

        if ($token === '') {
            $this->addFlash('error', 'Invalid or missing reset token.');
            return $this->redirectToRoute('forgot_password');
        }

        $user = $users->findOneBy(['resetToken' => $token]);

        if (!$user instanceof User
            || $user->getResetTokenExpiresAt() === null
            || $user->getResetTokenExpiresAt() < new \DateTime()
        ) {
            $this->addFlash('error', 'This password-reset link is invalid or has expired. Please request a new one.');
            return $this->redirectToRoute('forgot_password');
        }

        $error = null;

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('mindnest_reset_' . $token, (string) $request->request->get('_token'))) {
                $this->addFlash('error', 'Your session expired. Please try again.');
                return $this->redirectToRoute('reset_password', ['token' => $token]);
            }

            $password        = (string) $request->request->get('password', '');
            $confirmPassword = (string) $request->request->get('confirm_password', '');

            if ($password === '') {
                $error = 'Please enter a new password.';
            } elseif (strlen($password) < 8) {
                $error = 'Password must be at least 8 characters long.';
            } elseif ($password !== $confirmPassword) {
                $error = 'Password confirmation does not match.';
            } elseif ($this->hibp->isPwned($password)) {
                $error = 'This password has appeared in a known data breach. Please choose a stronger, unique password.';
            }

            if ($error === null) {
                $user->setPassword($hasher->hashPassword($user, $password));
                $user->setResetToken(null);
                $user->setResetTokenExpiresAt(null);
                $entityManager->flush();

                $this->addFlash('success', 'Your password has been reset. You can now sign in.');
                return $this->redirectToRoute('login');
            }
        }

        return $this->render('front_office/auth/reset_password.html.twig', [
            'token' => $token,
            'error' => $error,
        ]);
    }

    // ── Logout ────────────────────────────────────────────────────────────────

    #[Route('/logout', name: 'logout', methods: ['GET'])]
    public function logout(Request $request): Response
    {
        $request->getSession()->invalidate();
        return $this->redirectToRoute('login');
    }

    // ── Helper ────────────────────────────────────────────────────────────────

    #[Route('/about', name: 'front_about', methods: ['GET'])]
    public function about(): Response
    {
        return $this->render('front_office/about.html.twig');
    }

    private function redirectBasedOnRole(string $role): Response
    {
        return match ($role) {
            'THERAPIST' => $this->redirectToRoute('front_therapist_dashboard'),
            'COACH'     => $this->redirectToRoute('front_coaching_plan_index'),
            'ADMIN'     => $this->redirectToRoute('back_dashboard_index'),
            default     => $this->redirectToRoute('front_about'),
        };
    }
}
