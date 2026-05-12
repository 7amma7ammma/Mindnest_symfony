<?php

namespace App\Form;

use App\Entity\CoachingPlan;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File;

/**
 * @extends AbstractType<CoachingPlan>
 */
class CoachingPlanType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $isFrench = $options['ui_lang'] === 'fr';

        $builder
            ->add('title', TextType::class, [
                'label' => $isFrench ? 'Titre du plan' : 'Plan title',
                'required' => false,
                'trim' => true,
                'attr' => [
                    'placeholder' => $isFrench ? 'Renforcer la confiance après les revers' : 'Build confidence after setbacks',
                ],
            ])
            ->add('description', TextareaType::class, [
                'label' => $isFrench ? 'Description' : 'Description',
                'required' => false,
                'trim' => true,
                'attr' => [
                    'rows' => 6,
                    'placeholder' => $isFrench ? 'Résumez ce que ce plan de coaching aide le client à traverser.' : 'Summarize what this coaching plan helps the client work through.',
                ],
            ])
            ->add('goals', TextareaType::class, [
                'label' => $isFrench ? 'Objectifs' : 'Goals',
                'required' => false,
                'trim' => true,
                'attr' => [
                    'rows' => 6,
                    'placeholder' => $isFrench ? 'Listez les objectifs concrets, les résultats attendus ou les étapes de ce plan.' : 'List the concrete goals, outcomes, or milestones for this plan.',
                ],
            ])
            ->add('imageFile', FileType::class, [
                'label' => $isFrench ? 'Image du plan' : 'Plan Image',
                'mapped' => false,
                'required' => false,
                'constraints' => [
                    new File([
                        'maxSize' => '20M',
                        'mimeTypes' => ['image/jpeg', 'image/png', 'image/webp', 'image/jpg'],
                        'mimeTypesMessage' => 'Please upload a valid image file',
                    ])
                ]
            ])
        ;

        if (!$options['user_locked']) {
            $builder->add('userId', IntegerType::class, [
                'label' => $isFrench ? 'ID du coach' : 'Coach user ID',
                'required' => false,
                'attr' => [
                    'placeholder' => $isFrench ? 'Entrez l’ID du coach' : 'Enter the coach user ID',
                ],
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => CoachingPlan::class,
            'user_locked' => false,
            'ui_lang' => 'en',
        ]);
    }
}

