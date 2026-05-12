<?php

namespace App\Form;

use App\Entity\CoachingPlan;
use App\Entity\Exercise;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File;

/**
 * @extends AbstractType<Exercise>
 */
class ExerciseType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $isFrench = $options['ui_lang'] === 'fr';

        $builder
            ->add('title', TextType::class, [
                'label' => $isFrench ? 'Titre de l’exercice' : 'Exercise title',
                'required' => false,
                'trim' => true,
                'attr' => [
                    'placeholder' => $isFrench ? 'Exercice de respiration de cinq minutes' : 'Five-minute breathing reset',
                ],
            ])
            ->add('description', TextareaType::class, [
                'label' => $isFrench ? 'Description' : 'Description',
                'required' => false,
                'trim' => true,
                'attr' => [
                    'rows' => 6,
                    'placeholder' => $isFrench ? 'Expliquez comment faire l’exercice et quand il est utile.' : 'Explain how the exercise should be done and when it is useful.',
                ],
            ])
            ->add('duration', IntegerType::class, [
                'label' => $isFrench ? 'Durée' : 'Duration',
                'required' => false,
                'attr' => [
                    'placeholder' => $isFrench ? 'Plus d’une minute' : 'More than 1 minute',
                    'min' => 2,
                ],
            ])
            ->add('difficultyLevel', ChoiceType::class, [
                'label' => $isFrench ? 'Niveau de difficulté' : 'Difficulty Level',
                'required' => false,
                'placeholder' => $isFrench ? 'Choisissez un niveau de difficulté' : 'Choose a difficulty level',
                'choices' => [
                    ($isFrench ? 'Facile' : 'Easy') => 'Easy',
                    ($isFrench ? 'Moyen' : 'Medium') => 'Medium',
                    ($isFrench ? 'Difficile' : 'Hard') => 'Hard',
                ]
            ])
            ->add('imageFile', FileType::class, [
                'label' => $isFrench ? 'Image de l’exercice' : 'Exercise Image',
                'mapped' => false,
                'required' => false,
                'constraints' => [
                    new File([
                        'maxSize' => '20M',
                        'mimeTypes' => ['image/jpeg', 'image/png', 'image/webp', 'image/jpg'],
                        'mimeTypesMessage' => 'Please upload a valid image file',
                    ])
                ]
            ]);

        if (!$options['plan_locked']) {
            $planOptions = [
                'class' => CoachingPlan::class,
                'choice_label' => 'title',
                'label' => $isFrench ? 'Plan de coaching' : 'Coaching Plan',
                'required' => false,
                'placeholder' => $isFrench ? 'Choisissez un plan de coaching' : 'Choose a coaching plan',
            ];

            if ($options['therapist_id'] !== null) {
                $planOptions['query_builder'] = function (EntityRepository $repository) use ($options) {
                    return $repository->createQueryBuilder('plan')
                        ->andWhere('plan.userId = :therapistId')
                        ->setParameter('therapistId', $options['therapist_id'])
                        ->orderBy('plan.title', 'ASC');
                };
            }

            $builder->add('coachingPlan', EntityType::class, $planOptions);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Exercise::class,
            'plan_locked' => false,
            'therapist_id' => null,
            'ui_lang' => 'en',
        ]);
    }
}

