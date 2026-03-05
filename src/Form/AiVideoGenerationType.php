<?php

namespace App\Form;

use App\Entity\Chapitre;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class AiVideoGenerationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $lockChapitre = (bool) ($options['lock_chapitre'] ?? false);
        $lockedChapitre = $options['locked_chapitre'] ?? null;

        $chapitreOptions = [
            'class' => Chapitre::class,
            'choice_label' => 'titre',
            'label' => 'Chapitre associe',
            'placeholder' => $lockChapitre ? false : 'Selectionnez un chapitre',
            'disabled' => $lockChapitre,
            'attr' => ['class' => 'form-select'],
        ];
        if ($lockChapitre && $lockedChapitre) {
            $chapitreOptions['choices'] = [$lockedChapitre];
            $chapitreOptions['data'] = $lockedChapitre;
        }

        $builder
            ->add('titre', null, [
                'label' => 'Titre de la video',
                'attr' => ['class' => 'form-control', 'placeholder' => 'Ex: Introduction aux tableaux de bord'],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description enseignant',
                'attr' => [
                    'class' => 'form-control',
                    'rows' => 8,
                    'placeholder' => 'Expliquez ce que la video doit enseigner, les points importants et le ton.',
                ],
            ])
            ->add('chapitre', EntityType::class, $chapitreOptions);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'lock_chapitre' => false,
            'locked_chapitre' => null,
        ]);
    }
}

