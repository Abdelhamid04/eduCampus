<?php

namespace App\Form;

use App\Entity\Cours;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class CoursType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('titre', null, [
                'label' => 'Titre',
                'attr' => ['class' => 'form-control', 'placeholder' => 'Entrez le titre du cours']
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'attr' => ['class' => 'form-control', 'placeholder' => 'Décrivez le contenu du cours ', 'rows' => 4]
            ])
            ->add('niveau', ChoiceType::class, [
                'label' => 'Niveau',
                'choices'  => [
                    '1er' => '1er',
                    '2eme' => '2eme',
                    '3eme' => '3eme',
                    '4eme' => '4eme',
                    '5eme' => '5eme',
                ],
                'placeholder' => false,
                'empty_data' => Cours::DEFAULT_NIVEAU,
                'attr' => ['class' => 'form-control']
            ])
            ->add('domaine', null, [
                'label' => 'Domaine',
                'empty_data' => Cours::DEFAULT_DOMAINE,
                'attr' => ['class' => 'form-control', 'placeholder' => 'Ex: Programmation, Design, Marketing']
            ])
            ->add('dateCreation', DateTimeType::class, [
                'label' => 'Date de Creation',
                'widget' => 'single_text',
                'html5' => true,
                'required' => false,
                'disabled' => true,
                'attr' => ['class' => 'form-control']
            ])
        ;

        if ((bool) ($options['show_drive_sync'] ?? false)) {
            $builder->add('syncToDrive', CheckboxType::class, [
                'label' => 'Ajouter automatiquement ce cours sur Google Drive',
                'mapped' => false,
                'required' => false,
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Cours::class,
            'show_drive_sync' => false,
        ]);

        $resolver->setAllowedTypes('show_drive_sync', 'bool');
    }
}
