<?php

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Vich\UploaderBundle\Mapping\Attribute as Vich;

#[Vich\Uploadable]
#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'users')]
class User implements PasswordAuthenticatedUserInterface
{
    public const PUBLIC_SIGNUP_ROLES  = ['PATIENT', 'THERAPIST', 'COACH'];
    public const ADMIN_MANAGED_ROLES  = ['PATIENT', 'THERAPIST', 'COACH', 'ADMIN'];
    public const GENDERS              = ['Male', 'Female', 'Other'];
    public const THERAPIST_PREFERENCES = ['No Preference', 'Male', 'Female', 'Other'];
    public const VERIFICATION_NOT_REQUIRED = 'NOT_REQUIRED';
    public const VERIFICATION_PENDING      = 'PENDING';
    public const VERIFICATION_APPROVED     = 'APPROVED';
    public const VERIFICATION_REJECTED     = 'REJECTED';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private int $id;

    #[Assert\NotBlank]
    #[Assert\Length(min: 2, max: 100)]
    #[ORM\Column(length: 100)]
    private string $name = '';

    #[Assert\NotBlank]
    #[Assert\Email(message: "Please enter a valid email.")]
    #[Assert\Length(max: 120)]
    #[ORM\Column(length: 120, unique: true)]
    private string $email = '';

    #[Assert\NotBlank]
    #[Assert\Length(min: 8, minMessage: "Password must be at least 8 characters.")]
    #[Ignore]
    #[ORM\Column(length: 255)]
    private string $password = '';

    #[Assert\Range(min: 13, max: 120, notInRangeMessage: "Age must be between 13 and 120.")]
    #[ORM\Column(nullable: true)]
    private ?int $age = null;

    #[Assert\Choice(choices: ['Male', 'Female', 'Other'])]
    #[ORM\Column(length: 10, nullable: true)]
    private ?string $gender = null;

    #[ORM\Column(length: 20)]
    private string $role = 'PATIENT';

    #[ORM\Column(options: ['default' => 1])]
    private bool $status = true;

    #[ORM\Column(name: 'created_at', type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $createdAt = null;

    #[ORM\Column(name: 'updated_at', type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $updatedAt = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $profileBio = null;

    #[ORM\Column(length: 150, nullable: true)]
    private ?string $specialization = null;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $preferredTherapistGender = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $profilePhotoName = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $verificationDocumentName = null;

    #[ORM\Column(length: 20, options: ['default' => self::VERIFICATION_NOT_REQUIRED])]
    private string $verificationStatus = self::VERIFICATION_NOT_REQUIRED;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $aiProfileSummary = null;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $lastInsightAt = null;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $verificationReviewedAt = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $verificationReviewNotes = null;

    #[Vich\UploadableField(mapping: 'user_profile_photo', fileNameProperty: 'profilePhotoName')]
    private ?File $profilePhotoFile = null;

    #[Vich\UploadableField(mapping: 'user_verification_document', fileNameProperty: 'verificationDocumentName')]
    private ?File $verificationDocumentFile = null;


    #[ORM\Column(length: 255, nullable: true, unique: true)]
    private ?string $googleId = null;

    
    #[ORM\Column(length: 255, nullable: true, unique: true)]
    private ?string $stripeVerificationSessionId = null;
 
    public function getStripeVerificationSessionId(): ?string
    {
        return $this->stripeVerificationSessionId;
    }
 
    public function setStripeVerificationSessionId(?string $id): static
    {
        $this->stripeVerificationSessionId = $id;
        return $this;
    }

    public function getGoogleId(): ?string { return $this->googleId; }
    public function setGoogleId(?string $googleId): static { $this->googleId = $googleId; return $this; }


    public function getId(): ?int { return $this->id; }

    public function getName(): string { return $this->name; }
    public function setName(string $name): static { $this->name = $name; return $this; }

    public function getEmail(): string { return $this->email; }
    public function setEmail(string $email): static { $this->email = $email; return $this; }

    public function getPassword(): string { return $this->password; }
    public function setPassword(string $password): static { $this->password = $password; return $this; }

    public function getAge(): ?int { return $this->age; }
    public function setAge(?int $age): static { $this->age = $age; return $this; }

    public function getGender(): ?string { return $this->gender; }
    public function setGender(?string $gender): static { $this->gender = $gender; return $this; }

    public function getRole(): string { return $this->role; }
    public function setRole(string $role): static { $this->role = $role; return $this; }

    public function isActive(): bool { return $this->status; }
    public function setStatus(bool $status): static { $this->status = $status; return $this; }

    public function getCreatedAt(): ?\DateTimeInterface { return $this->createdAt; }
    public function setCreatedAt(?\DateTimeInterface $createdAt): static { $this->createdAt = $createdAt; return $this; }

    public function getUpdatedAt(): ?\DateTimeInterface { return $this->updatedAt; }
    public function setUpdatedAt(?\DateTimeInterface $updatedAt): static { $this->updatedAt = $updatedAt; return $this; }

    public function getProfileBio(): ?string { return $this->profileBio; }
    public function setProfileBio(?string $profileBio): static { $this->profileBio = $profileBio; return $this; }

    public function getSpecialization(): ?string { return $this->specialization; }
    public function setSpecialization(?string $specialization): static { $this->specialization = $specialization; return $this; }

    public function getPreferredTherapistGender(): ?string { return $this->preferredTherapistGender; }
    public function setPreferredTherapistGender(?string $preferredTherapistGender): static { $this->preferredTherapistGender = $preferredTherapistGender; return $this; }

    public function getProfilePhotoName(): ?string { return $this->profilePhotoName; }
    public function setProfilePhotoName(?string $profilePhotoName): static { $this->profilePhotoName = $profilePhotoName; return $this; }

    public function getVerificationDocumentName(): ?string { return $this->verificationDocumentName; }
    public function setVerificationDocumentName(?string $verificationDocumentName): static { $this->verificationDocumentName = $verificationDocumentName; return $this; }

    public function getVerificationStatus(): string { return $this->verificationStatus; }
    public function setVerificationStatus(string $verificationStatus): static { $this->verificationStatus = $verificationStatus; return $this; }

    public function getAiProfileSummary(): ?string { return $this->aiProfileSummary; }
    public function setAiProfileSummary(?string $aiProfileSummary): static { $this->aiProfileSummary = $aiProfileSummary; return $this; }

    public function getLastInsightAt(): ?\DateTimeInterface { return $this->lastInsightAt; }
    public function setLastInsightAt(?\DateTimeInterface $lastInsightAt): static { $this->lastInsightAt = $lastInsightAt; return $this; }

    public function getVerificationReviewedAt(): ?\DateTimeInterface { return $this->verificationReviewedAt; }
    public function setVerificationReviewedAt(?\DateTimeInterface $verificationReviewedAt): static { $this->verificationReviewedAt = $verificationReviewedAt; return $this; }

    public function getVerificationReviewNotes(): ?string { return $this->verificationReviewNotes; }
    public function setVerificationReviewNotes(?string $verificationReviewNotes): static { $this->verificationReviewNotes = $verificationReviewNotes; return $this; }

    public function setProfilePhotoFile(?File $profilePhotoFile = null): static
    {
        $this->profilePhotoFile = $profilePhotoFile;
        if ($profilePhotoFile !== null) { $this->updatedAt = new \DateTime(); }
        return $this;
    }
    public function getProfilePhotoFile(): ?File { return $this->profilePhotoFile; }

    public function setVerificationDocumentFile(?File $verificationDocumentFile = null): static
    {
        $this->verificationDocumentFile = $verificationDocumentFile;
        if ($verificationDocumentFile !== null) { $this->updatedAt = new \DateTime(); }
        return $this;
    }
    public function getVerificationDocumentFile(): ?File { return $this->verificationDocumentFile; }

    public function isTherapist(): bool { return $this->role === 'THERAPIST'; }
    public function isPatient(): bool   { return $this->role === 'PATIENT'; }
    public function isAdmin(): bool     { return $this->role === 'ADMIN'; }
    public function isCoach(): bool     { return $this->role === 'COACH'; }

    public function requiresManualApproval(): bool
    {
        return $this->isTherapist() || $this->isCoach();
    }

    public function isVerificationPending(): bool
    {
        return $this->verificationStatus === self::VERIFICATION_PENDING;
    }

    public function isVerificationApproved(): bool
    {
        return in_array($this->verificationStatus, [self::VERIFICATION_APPROVED, self::VERIFICATION_NOT_REQUIRED], true);
    }

    public function isApproved(): bool
    {
        return $this->verificationStatus === self::VERIFICATION_APPROVED;
    }

    public function isRejected(): bool
    {
        return $this->verificationStatus === self::VERIFICATION_REJECTED;
    }

    public function canBeReviewed(): bool
    {
        return $this->verificationStatus === self::VERIFICATION_PENDING;
    }

    public function canReapply(): bool
    {
        return $this->verificationStatus === self::VERIFICATION_REJECTED;
    }

    public function getProfilePhotoPublicPath(): ?string
    {
        return $this->profilePhotoName !== null && $this->profilePhotoName !== ''
            ? 'uploads/users/avatars/' . $this->profilePhotoName
            : null;
    }

    public function getVerificationDocumentPublicPath(): ?string
    {
        return $this->verificationDocumentName !== null && $this->verificationDocumentName !== ''
            ? 'uploads/users/documents/' . $this->verificationDocumentName
            : null;
    }

    #[Ignore]
    #[ORM\Column(length: 100, nullable: true)]
    private ?string $resetToken = null;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $resetTokenExpiresAt = null;

    public function getResetToken(): ?string { return $this->resetToken; }
    public function setResetToken(?string $resetToken): static { $this->resetToken = $resetToken; return $this; }

    public function getResetTokenExpiresAt(): ?\DateTimeInterface { return $this->resetTokenExpiresAt; }
    public function setResetTokenExpiresAt(?\DateTimeInterface $resetTokenExpiresAt): static { $this->resetTokenExpiresAt = $resetTokenExpiresAt; return $this; }
}
