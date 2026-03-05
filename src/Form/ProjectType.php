<?php

namespace App\Form;

use App\Entity\Project;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\GreaterThanOrEqual;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ProjectType extends AbstractType
{
  public function buildForm(FormBuilderInterface $builder, array $options): void
{
    $builder
        ->add('title', TextType::class, [ 'constraints' => [ new NotBlank(message: 'Le titre est requis.'), new Length(min: 3, max: 255, minMessage: 'Le titre doit contenir au moins {{ limit }} caractères.', maxMessage: 'Le titre ne peut dépasser {{ limit }} caractères.'), ], ])

        ->add('description', TextareaType::class, [
            'constraints' => [
                new NotBlank(
                    message: 'La description est requise.'
                ),
            ],
        ])

        ->add('deadline', DateTimeType::class, [
            'widget' => 'single_text',
            'attr' => [
                'min' => (new \DateTimeImmutable('now'))->format('Y-m-d\TH:i'),
            ],
            'constraints' => [
                new NotBlank(
                    message: 'La date limite est requise.',
                ),
                new GreaterThanOrEqual([
                    'value' => 'now',
                    'message' => 'La date limite doit être dans le futur.',
                ]),
            ],
        ])

        ->add('deliverables', TextareaType::class, [
            'constraints' => [
                new NotBlank(
                    message: 'Les livrables sont requis.',
                ),
            ],
        ])

        ->add('isPublished', CheckboxType::class, [
            'required' => false, // important for checkbox
            'constraints' => [
                new NotBlank(
                    message: 'Veuillez indiquer si le projet est publié.',
                ),
            ],
        ])
    ;
}


    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Project::class,
        ]);
    }
}
