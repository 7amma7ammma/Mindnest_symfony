<?php

namespace App\Repository;

use App\Entity\ReflectionLabel;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ReflectionLabel>
 */
class ReflectionLabelRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ReflectionLabel::class);
    }

    public function findOrCreateByType(string $type): ReflectionLabel
    {
        $label = $this->findOneBy(['type' => $type]);
        
        if (!$label) {
            $label = new ReflectionLabel($type);
            $this->getEntityManager()->persist($label);
            $this->getEntityManager()->flush();
        }
        
        return $label;
    }
}

