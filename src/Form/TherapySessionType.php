<?php

namespace App\Form;

use App\Entity\TherapySession;
use App\Entity\User;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<TherapySession>
 */
class TherapySessionType extends AbstractType
{
    private const SESSION_TIMEZONE = 'Africa/Tunis';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['allow_therapist_choice']) {
            $builder->add('psychologist', EntityType::class, [
                'class' => User::class,
                'choice_label' => 'name',
                'label' => 'Choose your therapist',
                'placeholder' => 'Select a therapist',
                'query_builder' => function (EntityRepository $repository) {
                    return $repository->createQueryBuilder('user')
                        ->where('user.role = :role')
                        ->setParameter('role', 'THERAPIST')
                        ->orderBy('user.name', 'ASC');
                },
            ]);
        }

        $builder
            ->add('sessionDate', DateTimeType::class, [
                'label' => 'Date and time',
                'widget' => 'single_text',
                'html5' => true,
                'model_timezone' => self::SESSION_TIMEZONE,
                'view_timezone' => self::SESSION_TIMEZONE,
                'attr' => [
                    'type' => 'datetime-local',
                    'min' => (new \DateTimeImmutable('+15 minutes', new \DateTimeZone(self::SESSION_TIMEZONE)))->format('Y-m-d\TH:i'),
                ],
                'help' => 'Choose a future time. Past slots cannot be booked.',
            ])
            ->add('durationMinutes', ChoiceType::class, [
                'label' => 'Duration',
                'choices' => [
                    '30 minutes' => 30,
                    '45 minutes' => 45,
                    '1 hour' => 60,
                    '1.5 hours' => 90,
                    '2 hours' => 120,
                ],
            ]);

        if ($options['allow_status']) {
            $statusChoices = $options['status_choices'] ?? TherapySession::STATUSES;
            $builder->add('sessionStatus', ChoiceType::class, [
                'label' => 'Status',
                'choices' => array_combine($statusChoices, $statusChoices),
            ]);
        }

        $builder
            ->add('sessionNotes', TextareaType::class, [
                'label' => 'Notes',
                'required' => false,
                'attr' => [
                    'rows' => 5,
                    'placeholder' => 'Share anything your therapist should know before the session.',
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => TherapySession::class,
            'allow_therapist_choice' => true,
            'allow_status' => false,
            'status_choices' => TherapySession::STATUSES,
        ]);

        $resolver->setAllowedTypes('allow_therapist_choice', 'bool');
        $resolver->setAllowedTypes('allow_status', 'bool');
        $resolver->setAllowedTypes('status_choices', 'array');
    }
}

