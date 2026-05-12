<?php

namespace App\Exception;

use App\Entity\TherapySession;

class SchedulingConflictException extends \RuntimeException
{
    /** @var TherapySession[] */
    private array $conflictingSessions;

    /** @var \DateTimeInterface[] */
    private array $suggestedSlots;

    /**
     * @param TherapySession[] $conflictingSessions
     * @param \DateTimeInterface[] $suggestedSlots
     */
    public function __construct(
        string $message,
        array $conflictingSessions = [],
        array $suggestedSlots = []
    ) {
        parent::__construct($message);
        $this->conflictingSessions = $conflictingSessions;
        $this->suggestedSlots = $suggestedSlots;
    }

    /** @return TherapySession[] */
    public function getConflictingSessions(): array
    {
        return $this->conflictingSessions;
    }

    /** @return \DateTimeInterface[] */
    public function getSuggestedSlots(): array
    {
        return $this->suggestedSlots;
    }
}
