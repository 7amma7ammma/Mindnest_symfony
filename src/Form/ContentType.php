<?php

namespace App\Form;

use App\Entity\Content;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<Content>
 */
class ContentType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, [
                'label' => 'Title',
                'required' => false,
                'attr' => [
                    'placeholder' => 'Enter a clear title',
                ],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
                'attr' => [
                    'rows' => 6,
                    'placeholder' => 'Describe the content, purpose, and takeaways',
                ],
            ])
            ->add('type', ChoiceType::class, [
                'label' => 'Type',
                'required' => false,
                'placeholder' => 'Choose a content type',
                'choices' => [
                    'Article' => 'Article',
                    'Video' => 'Video',
                    'Podcast' => 'Podcast',
                ],
            ])
            ->add('sourceUrl', TextType::class, [
                'label' => 'Source URL',
                'required' => false,
                'attr' => [
                    'placeholder' => 'https://...',
                ],
            ])
            ->add('category', TextType::class, [
                'label' => 'Category',
                'required' => false,
                'autocomplete' => true,
                'autocomplete_url' => $options['category_autocomplete_url'],
                'tom_select_options' => [
                    'create' => true,
                    'persist' => false,
                    'maxItems' => 1,
                    'closeAfterSelect' => true,
                ],
                'attr' => [
                    'placeholder' => 'Mindfulness, Sleep, Stress...',
                ],
            ])
            ->add('imageUrl', TextType::class, [
                'label' => 'Image URL',
                'required' => false,
                'attr' => [
                    'placeholder' => 'https://...',
                ],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Content::class,
            'category_autocomplete_url' => null,
        ]);
        $resolver->setAllowedTypes('category_autocomplete_url', ['null', 'string']);
    }
}

