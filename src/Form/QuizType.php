<?php

namespace App\Form;

use App\Entity\Quiz;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @extends AbstractType<Quiz>
 */
class QuizType extends AbstractType
{
    private const CATEGORIES = [
        'Anxiety' => 'Anxiety',
        'Depression' => 'Depression',
        'Habits' => 'Habits',
        'Happiness' => 'Happiness',
        'Interview' => 'Interview',
        'Mental Health' => 'Mental Health',
        'Mindfulness' => 'Mindfulness',
        'Mindset' => 'Mindset',
        'Performance' => 'Performance',
        'Productivity' => 'Productivity',
        'Sleep' => 'Sleep',
        'Stress' => 'Stress',
        'Support' => 'Support',
        'Well-being' => 'Well-being',
        'Wellbeing' => 'Wellbeing',
    ];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, [
                'required' => false,
                'trim' => true,
                'label' => 'Quiz title',
                'attr' => ['placeholder' => 'Enter a name for this quiz'],
                'constraints' => [
                    new Assert\NotBlank(message: 'Quiz title is required.'),
                    new Assert\Length(min: 3, minMessage: 'Quiz title must be at least {{ limit }} characters long.'),
                ],
            ])
            ->add('category', ChoiceType::class, [
                'required' => false,
                'placeholder' => 'Select a category',
                'choices' => self::CATEGORIES,
                'constraints' => [
                    new Assert\NotBlank(message: 'Category is required.'),
                ],
            ])
            ->add('questions', CollectionType::class, [
                'entry_type' => QuizQuestionType::class,
                'entry_options' => [
                    'label' => false,
                ],
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'prototype' => true,
                'label' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Quiz::class,
        ]);
    }
}

