<?php

namespace App\Form;

use App\Entity\Journal;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @extends AbstractType<Journal>
 */
class JournalType extends AbstractType
{
    private const PRESET_MOODS = [
        'Happy' => 'Happy',
        'Sad' => 'Sad',
        'Stressed' => 'Stressed',
        'Depressed' => 'Depressed',
        'Afraid' => 'Afraid',
    ];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, [
                'required' => false,
                'trim' => true,
                'attr' => ['placeholder' => 'Enter a journal title'],
                'constraints' => [
                    new Assert\NotBlank(message: 'Title is required.'),
                    new Assert\Length(
                        min: 3,
                        max: 255,
                        minMessage: 'Title must be at least {{ limit }} characters long.',
                        maxMessage: 'Title cannot be longer than {{ limit }} characters.'
                    ),
                ],
            ])
            ->add('content', TextareaType::class, [
                'required' => false,
                'trim' => true,
                'attr' => [
                    'rows' => 7,
                    'placeholder' => 'Write your journal entry here',
                ],
                'constraints' => [
                    new Assert\NotBlank(message: 'Content is required.'),
                    new Assert\Length(min: 5, minMessage: 'Content must be at least {{ limit }} characters long.'),
                ],
            ])
            ->add('moodPreset', ChoiceType::class, [
                'mapped' => false,
                'required' => false,
                'label' => 'Mood',
                'placeholder' => 'Choose a mood',
                'choices' => self::PRESET_MOODS,
                'constraints' => [
                    new Assert\NotBlank(message: 'Please select a mood.'),
                ],
            ])
            ->add('date', DateTimeType::class, [
                'required' => false,
                'widget' => 'single_text',
                'html5' => false,
                'format' => 'yyyy-MM-dd HH:mm',
                'input' => 'datetime',
                'invalid_message' => 'Please enter a valid date and time in the format YYYY-MM-DD HH:MM.',
                'attr' => [
                    'placeholder' => 'YYYY-MM-DD HH:MM',
                ],
                'constraints' => [
                    new Assert\NotNull(message: 'Date is required.'),
                    new Assert\Type(type: \DateTimeInterface::class, message: 'Please enter a valid date and time.'),
                ],
            ]);

        $builder->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event): void {
            $journal = $event->getData();
            $form = $event->getForm();

            if (!$journal instanceof Journal) {
                return;
            }

            $mood = $journal->getMood();
            if (null === $mood || '' === trim($mood)) {
                return;
            }

            if (in_array($mood, array_values(self::PRESET_MOODS), true)) {
                $form->get('moodPreset')->setData($mood);
            }
        });

        $builder->addEventListener(FormEvents::SUBMIT, function (FormEvent $event): void {
            $journal = $event->getData();
            $form = $event->getForm();

            if (!$journal instanceof Journal) {
                return;
            }

            $presetMood = $form->get('moodPreset')->getData();
            if (is_string($presetMood) && '' !== $presetMood) {
                $journal->setMood($presetMood);

                return;
            }

            $journal->setMood(null);
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Journal::class,
        ]);
    }
}

