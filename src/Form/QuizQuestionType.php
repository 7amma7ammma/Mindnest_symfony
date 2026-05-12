<?php

namespace App\Form;

use App\Entity\QuizQuestion;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @extends AbstractType<QuizQuestion>
 */
class QuizQuestionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('question', TextType::class, [
                'required' => false,
                'trim' => true,
                'attr' => ['placeholder' => 'Enter the question'],
                'constraints' => [
                    new Assert\NotBlank(message: 'Question is required.'),
                    new Assert\Length(min: 5, minMessage: 'Question must be at least {{ limit }} characters long.'),
                ],
            ])
            ->add('optionA', TextType::class, [
                'required' => false,
                'trim' => true,
                'label' => 'Option A',
                'constraints' => [
                    new Assert\NotBlank(message: 'Option A is required.'),
                ],
            ])
            ->add('optionB', TextType::class, [
                'required' => false,
                'trim' => true,
                'label' => 'Option B',
                'constraints' => [
                    new Assert\NotBlank(message: 'Option B is required.'),
                ],
            ])
            ->add('optionC', TextType::class, [
                'required' => false,
                'trim' => true,
                'label' => 'Option C',
                'constraints' => [
                    new Assert\NotBlank(message: 'Option C is required.'),
                ],
            ])
            ->add('optionD', TextType::class, [
                'required' => false,
                'trim' => true,
                'label' => 'Option D',
                'constraints' => [
                    new Assert\NotBlank(message: 'Option D is required.'),
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => QuizQuestion::class,
        ]);
    }
}

