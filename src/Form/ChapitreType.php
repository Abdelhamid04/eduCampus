<?php

namespace App\Form;

use App\Entity\Chapitre;
use App\Entity\Cours;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ChapitreType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('titre', null, [
                'label' => 'Titre du chapitre',
                'attr' => ['class' => 'form-control', 'placeholder' => 'Titre du chapitre']
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'attr' => ['class' => 'form-control', 'rows' => 4, 'placeholder' => 'Description du chapitre']
            ])
            ->add('ordre', IntegerType::class, [
                'label' => 'Ordre',
                'attr' => ['class' => 'form-control', 'min' => 0]
            ])
            ->add('cours', EntityType::class, [
                'class' => Cours::class,
                'choice_label' => 'titre',
                'label' => 'Cours associe',
                'placeholder' => 'Selectionnez un cours',
                'choice_attr' => static function (?Cours $cours): array {
                    if (!$cours) {
                        return [];
                    }

                    return [
                        'data-niveau' => (string) ($cours->getNiveau() ?? ''),
                        'data-domaine' => (string) ($cours->getDomaine() ?? ''),
                    ];
                },
                'attr' => ['class' => 'form-control']
            ])
            ->add('fichierC', FileType::class, [
                'label' => 'Fichier du chapitre (PDF, Word, etc)',
                'required' => false,
                'mapped' => false,
                'attr' => ['class' => 'form-control']
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Chapitre::class,
        ]);
    }
}
