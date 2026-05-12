<?php

namespace App\Service;

use App\Entity\User;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Address;
use Psr\Log\LoggerInterface;

class UserNotificationService
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
        private readonly string $mailerFrom,
        private readonly string $mailerFromName,
    ) {
    }

    // ── Approval ──────────────────────────────────────────────────────────────

    public function sendApprovalNotification(User $user): void
    {
        $role = ucfirst(strtolower($user->getRole()));

        $email = (new Email())
            ->from(new Address($this->mailerFrom, $this->mailerFromName))
            ->to(new Address($user->getEmail(), $user->getName()))
            ->subject('Your MindNest professional account has been approved')
            ->html($this->buildApprovalHtml($user, $role))
            ->text($this->buildApprovalText($user, $role));

        try {
            $this->mailer->send($email);
        } catch (\Throwable $e) {
            $this->logger->error('Failed to send approval email.', [
                'user_id' => $user->getId(),
                'error'   => $e->getMessage(),
            ]);
        }
    }

    // ── Rejection ─────────────────────────────────────────────────────────────

    public function sendRejectionNotification(User $user): void
    {
        $role  = ucfirst(strtolower($user->getRole()));
        $notes = $user->getVerificationReviewNotes();

        $email = (new Email())
            ->from(new Address($this->mailerFrom, $this->mailerFromName))
            ->to(new Address($user->getEmail(), $user->getName()))
            ->subject('Update on your MindNest professional account application')
            ->html($this->buildRejectionHtml($user, $role, $notes))
            ->text($this->buildRejectionText($user, $role, $notes));

        try {
            $this->mailer->send($email);
        } catch (\Throwable $e) {
            $this->logger->error('Failed to send rejection email.', [
                'user_id' => $user->getId(),
                'error'   => $e->getMessage(),
            ]);
        }
    }

    // ── Password Reset ────────────────────────────────────────────────────────

    public function sendPasswordResetEmail(User $user, string $resetUrl): void
    {
        $email = (new Email())
            ->from(new Address($this->mailerFrom, $this->mailerFromName))
            ->to(new Address($user->getEmail(), $user->getName()))
            ->subject('Reset your MindNest password')
            ->html($this->buildPasswordResetHtml($user, $resetUrl))
            ->text($this->buildPasswordResetText($user, $resetUrl));

        try {
            $this->mailer->send($email);
        } catch (\Throwable $e) {
            $this->logger->error('Failed to send password reset email.', [
                'user_id' => $user->getId(),
                'error'   => $e->getMessage(),
            ]);
        }
    }

    // ── Stripe Identity: Verified ─────────────────────────────────────────────

    public function sendStripeVerificationApprovedEmail(User $user): void
    {
        $role = ucfirst(strtolower($user->getRole()));

        $email = (new Email())
            ->from(new Address($this->mailerFrom, $this->mailerFromName))
            ->to(new Address($user->getEmail(), $user->getName()))
            ->subject('Your MindNest identity has been verified ✓')
            ->html($this->buildStripeApprovedHtml($user, $role))
            ->text($this->buildStripeApprovedText($user, $role));

        try {
            $this->mailer->send($email);
        } catch (\Throwable $e) {
            $this->logger->error('Failed to send Stripe verification approval email.', [
                'user_id' => $user->getId(),
                'error'   => $e->getMessage(),
            ]);
        }
    }

    // ── HTML builders ─────────────────────────────────────────────────────────

    private function buildApprovalHtml(User $user, string $role): string
    {
        $name = htmlspecialchars($user->getName(), ENT_QUOTES);

        return <<<HTML
        <!DOCTYPE html>
        <html>
        <body style="font-family: Arial, sans-serif; background: #f5f5f5; padding: 32px;">
          <div style="max-width: 520px; margin: 0 auto; background: #fff; border-radius: 10px; padding: 32px; border: 1px solid #e5e5e5;">
            <h2 style="color: #1a1a1a; margin-top: 0;">Welcome to MindNest, {$name}!</h2>
            <p style="color: #444; line-height: 1.6;">
              Great news — your <strong>{$role}</strong> account has been reviewed and
              <strong style="color: #2e7d32;">approved</strong> by our team.
            </p>
            <p style="color: #444; line-height: 1.6;">
              You can now sign in and start using MindNest as a verified professional.
            </p>
            <a href="#"
               style="display:inline-block;margin-top:16px;padding:12px 28px;
                      background:#1a1a2e;color:#fff;border-radius:6px;
                      text-decoration:none;font-size:15px;">
              Sign in to MindNest
            </a>
            <hr style="margin: 28px 0; border: none; border-top: 1px solid #eee;">
            <p style="color: #888; font-size: 13px; margin: 0;">
              If you did not create an account on MindNest, you can ignore this message.
            </p>
          </div>
        </body>
        </html>
        HTML;
    }

    private function buildRejectionHtml(User $user, string $role, ?string $notes): string
    {
        $name = htmlspecialchars($user->getName(), ENT_QUOTES);
        $notesBlock = '';
        if ($notes !== null) {
            $safeNotes  = htmlspecialchars($notes, ENT_QUOTES);
            $notesBlock = <<<HTML
            <div style="background:#fff8e1;border-left:3px solid #f9a825;padding:12px 16px;margin:16px 0;border-radius:0 6px 6px 0;">
              <p style="margin:0;color:#555;font-size:14px;"><strong>Reviewer note:</strong><br>{$safeNotes}</p>
            </div>
            HTML;
        }

        return <<<HTML
        <!DOCTYPE html>
        <html>
        <body style="font-family: Arial, sans-serif; background: #f5f5f5; padding: 32px;">
          <div style="max-width: 520px; margin: 0 auto; background: #fff; border-radius: 10px; padding: 32px; border: 1px solid #e5e5e5;">
            <h2 style="color: #1a1a1a; margin-top: 0;">Your application was not approved</h2>
            <p style="color: #444; line-height: 1.6;">
              Hi {$name}, thank you for applying as a <strong>{$role}</strong> on MindNest.
            </p>
            <p style="color: #444; line-height: 1.6;">
              After reviewing your submission, our team was unable to approve your professional account at this time.
            </p>
            {$notesBlock}
            <p style="color: #444; line-height: 1.6;">
              If you believe this is an error or would like to reapply with updated information, please contact our support team.
            </p>
            <hr style="margin: 28px 0; border: none; border-top: 1px solid #eee;">
            <p style="color: #888; font-size: 13px; margin: 0;">
              If you did not create an account on MindNest, you can ignore this message.
            </p>
          </div>
        </body>
        </html>
        HTML;
    }

    private function buildPasswordResetHtml(User $user, string $resetUrl): string
    {
        $name    = htmlspecialchars($user->getName(), ENT_QUOTES);
        $safeUrl = htmlspecialchars($resetUrl, ENT_QUOTES);

        return <<<HTML
        <!DOCTYPE html>
        <html>
        <body style="font-family: Arial, sans-serif; background: #f5f5f5; padding: 32px;">
          <div style="max-width: 520px; margin: 0 auto; background: #fff; border-radius: 10px; padding: 32px; border: 1px solid #e5e5e5;">
            <h2 style="color: #1a1a1a; margin-top: 0;">Reset your password</h2>
            <p style="color: #444; line-height: 1.6;">Hi {$name},</p>
            <p style="color: #444; line-height: 1.6;">
              We received a request to reset the password for your MindNest account.
              Click the button below to choose a new password.
            </p>
            <a href="{$safeUrl}"
               style="display:inline-block;margin-top:16px;padding:12px 28px;
                      background:#1a1a2e;color:#fff;border-radius:6px;
                      text-decoration:none;font-size:15px;">
              Reset my password
            </a>
            <p style="color: #888; font-size: 13px; margin-top: 24px;">
              This link expires in <strong>1 hour</strong>.
              If you did not request a password reset, you can safely ignore this email.
            </p>
            <hr style="margin: 28px 0; border: none; border-top: 1px solid #eee;">
            <p style="color: #bbb; font-size: 12px; margin: 0;">
              If the button does not work, copy and paste this URL into your browser:<br>
              <span style="color:#555;">{$safeUrl}</span>
            </p>
          </div>
        </body>
        </html>
        HTML;
    }

    private function buildStripeApprovedHtml(User $user, string $role): string
    {
        $name = htmlspecialchars($user->getName(), ENT_QUOTES);

        return <<<HTML
        <!DOCTYPE html>
        <html>
        <body style="font-family: Arial, sans-serif; background: #f5f5f5; padding: 32px;">
          <div style="max-width: 520px; margin: 0 auto; background: #fff; border-radius: 10px;
                      padding: 32px; border: 1px solid #e5e5e5;">

            <div style="text-align:center; margin-bottom: 24px;">
              <div style="display:inline-block; background:#e8f5e9; border-radius:50%;
                          width:64px; height:64px; line-height:64px; font-size:32px;">✓</div>
            </div>

            <h2 style="color:#1a1a1a; margin-top:0; text-align:center;">
              Identity Verified!
            </h2>

            <p style="color:#444; line-height:1.6;">
              Hi <strong>{$name}</strong>,
            </p>
            <p style="color:#444; line-height:1.6;">
              Your identity has been successfully verified through our secure verification process.
              Your <strong>{$role}</strong> account on MindNest is now
              <strong style="color:#2e7d32;">active</strong>.
            </p>

            <div style="background:#f1f8e9; border-left:4px solid #66bb6a; padding:14px 18px;
                        border-radius:0 6px 6px 0; margin:20px 0;">
              <p style="margin:0; color:#33691e; font-size:14px;">
                🔒 Your documents have been processed securely by Stripe Identity
                and are not stored on MindNest servers.
              </p>
            </div>

            <p style="color:#444; line-height:1.6;">
              You can now sign in and start connecting with patients on MindNest.
            </p>

            <a href="#"
               style="display:inline-block; margin-top:16px; padding:12px 28px;
                      background:#1a1a2e; color:#fff; border-radius:6px;
                      text-decoration:none; font-size:15px;">
              Sign in to MindNest
            </a>

            <hr style="margin:28px 0; border:none; border-top:1px solid #eee;">
            <p style="color:#888; font-size:13px; margin:0;">
              If you did not register on MindNest, please ignore this message.
            </p>
          </div>
        </body>
        </html>
        HTML;
    }

    // ── Plain-text builders ───────────────────────────────────────────────────

    private function buildApprovalText(User $user, string $role): string
    {
        return "Hi {$user->getName()},\n\nYour {$role} account on MindNest has been approved. You can now sign in.\n\nThe MindNest Team";
    }

    private function buildRejectionText(User $user, string $role, ?string $notes): string
    {
        $notesLine = $notes !== null ? "\nReviewer note: {$notes}\n" : '';

        return "Hi {$user->getName()},\n\nYour {$role} application on MindNest was not approved at this time.{$notesLine}\nIf you have questions, please contact support.\n\nThe MindNest Team";
    }

    private function buildPasswordResetText(User $user, string $resetUrl): string
    {
        return "Hi {$user->getName()},\n\nWe received a request to reset your MindNest password.\n\nReset link (expires in 1 hour):\n{$resetUrl}\n\nIf you did not request this, you can ignore this email.\n\nThe MindNest Team";
    }

    private function buildStripeApprovedText(User $user, string $role): string
    {
        return "Hi {$user->getName()},\n\n"
            . "Your identity has been verified and your {$role} account on MindNest is now active.\n\n"
            . "You can sign in and start connecting with patients.\n\n"
            . "The MindNest Team";
    }
}