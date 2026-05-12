<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @extends AbstractType<array<string, mixed>>
 */
class AiCoachingRecommendationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('feeling', TextareaType::class, [
            'label' => 'How are you feeling today?',
            'constraints' => [
                new Assert\NotBlank(message: 'Describe how you feel so the AI can recommend a plan.'),
                new Assert\Length(
                    min: 3,
                    max: 500,
                    minMessage: 'Write at least a short feeling like sad, tired, or anxious.',
                    maxMessage: 'Keep this field under 500 characters.'
                ),
            ],
            'attr' => [
                'rows' => 4,
                'placeholder' => 'Example: I feel anxious, overwhelmed, and I cannot focus for long.',
            ],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
        ]);
    }
}

