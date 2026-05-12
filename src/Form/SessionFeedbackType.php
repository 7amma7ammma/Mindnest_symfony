<?php

namespace App\Form;

use App\Entity\SessionFeedback;
use App\Entity\TherapySession;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<SessionFeedback>
 */
class SessionFeedbackType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var TherapySession[] $sessionChoices */
        $sessionChoices = $options['session_choices'];

        $builder
            ->add('session', EntityType::class, [
                'class' => TherapySession::class,
                'choices' => $sessionChoices,
                'choice_label' => static function (TherapySession $session): string {
                    $therapistName = $session->getPsychologist()?->getName() ?? 'Unknown therapist';
                    $dateLabel = $session->getSessionDate()?->format('d M Y H:i') ?? 'No date';

                    return sprintf('#%d - %s - %s', $session->getId(), $therapistName, $dateLabel);
                },
                'placeholder' => 'Choose a session',
                'label' => 'Session',
                'disabled' => $options['disable_session'],
            ])
            ->add('rating', ChoiceType::class, [
                'label' => 'Rating',
                'required' => false,
                'choices' => [
                    '1 - Poor' => 1,
                    '2 - Fair' => 2,
                    '3 - Good' => 3,
                    '4 - Great' => 4,
                    '5 - Excellent' => 5,
                ],
                'expanded' => true,
                'multiple' => false,
            ])
            ->add('comment', TextareaType::class, [
                'label' => 'Your feedback',
                'required' => false,
                'attr' => [
                    'rows' => 5,
                    'placeholder' => 'Share what went well, what felt useful, or what could improve.',
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SessionFeedback::class,
            'session_choices' => [],
            'disable_session' => false,
        ]);

        $resolver->setAllowedTypes('session_choices', 'array');
        $resolver->setAllowedTypes('disable_session', 'bool');
    }
}

