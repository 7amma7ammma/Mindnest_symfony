<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @extends AbstractType<array<string, mixed>>
 */
class AiCoachingPlanType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $isFrench = $options['ui_lang'] === 'fr';
        $lockOwner = (bool) $options['owner_locked'];

        if (!$lockOwner) {
            $builder->add('ownerId', IntegerType::class, [
                'label' => $isFrench ? 'ID du coach' : 'Coach user ID',
                'constraints' => [
                    new Assert\NotBlank(message: $isFrench ? 'L\'ID du coach est obligatoire.' : 'Coach user ID is required.'),
                    new Assert\Positive(message: $isFrench ? 'L\'ID du coach doit être positif.' : 'Coach user ID must be a positive number.'),
                ],
                'attr' => [
                    'min' => 1,
                    'placeholder' => $isFrench ? 'Entrez l\'ID du coach' : 'Enter the coach user ID',
                ],
            ]);
        }

        $builder
            ->add('goal', TextareaType::class, [
                'label' => $isFrench ? 'Objectif ou problème' : 'Goal or issue',
                'constraints' => [
                    new Assert\NotBlank(message: $isFrench ? 'Décrivez ce que le plan doit aider à améliorer.' : 'Describe what the plan should help with.'),
                    new Assert\Length(
                        min: 10,
                        max: 500,
                        minMessage: $isFrench ? 'Ajoutez un peu plus de contexte pour générer un bon plan.' : 'Add a little more context so the AI can build a useful plan.',
                        maxMessage: $isFrench ? 'Gardez ce champ sous 500 caractères.' : 'Keep this field under 500 characters.'
                    ),
                ],
                'attr' => [
                    'rows' => 5,
                    'placeholder' => $isFrench ? 'Exemple : anxiété, stress scolaire et difficulté à se concentrer.' : 'Example: anxiety, exam stress, and trouble focusing.',
                ],
            ])
            ->add('preferredDifficulty', ChoiceType::class, [
                'label' => $isFrench ? 'Difficulté souhaitée' : 'Preferred difficulty',
                'choices' => $isFrench ? [
                    'Facile' => 'Easy',
                    'Moyenne' => 'Medium',
                    'Difficile' => 'Hard',
                    'Adapter selon le besoin' => 'Any',
                ] : [
                    'Easy' => 'Easy',
                    'Medium' => 'Medium',
                    'Hard' => 'Hard',
                    'Adapt to the goal' => 'Any',
                ],
                'data' => 'Medium',
            ])
            ->add('exerciseCount', IntegerType::class, [
                'label' => $isFrench ? 'Nombre d\'exercices' : 'Number of exercises',
                'constraints' => [
                    new Assert\NotBlank(message: $isFrench ? 'Choisissez un nombre d\'exercices.' : 'Choose a number of exercises.'),
                    new Assert\Range(
                        min: 1,
                        max: 8,
                        notInRangeMessage: $isFrench ? 'Le nombre doit être entre {{ min }} et {{ max }}.' : 'The number must be between {{ min }} and {{ max }}.'
                    ),
                ],
                'attr' => [
                    'min' => 1,
                    'max' => 8,
                ],
                'data' => 5,
            ])
            ->add('extraContext', TextareaType::class, [
                'label' => $isFrench ? 'Contexte supplémentaire' : 'Extra context',
                'required' => false,
                'constraints' => [
                    new Assert\Length(
                        max: 500,
                        maxMessage: $isFrench ? 'Gardez ce champ sous 500 caractères.' : 'Keep this field under 500 characters.'
                    ),
                ],
                'attr' => [
                    'rows' => 4,
                    'placeholder' => $isFrench ? 'Optionnel : manque de sommeil, surcharge, faible motivation...' : 'Optional: poor sleep, burnout, low motivation...',
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
            'ui_lang' => 'en',
            'owner_locked' => false,
        ]);
    }
}

