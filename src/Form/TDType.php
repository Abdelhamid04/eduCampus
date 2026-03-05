<?php

namespace App\Form;

use App\Entity\TD;
use App\Entity\Cours;
use App\Entity\Chapitre;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\OptionsResolver\OptionsResolver;

class TDType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $lockChapitre = (bool) ($options['lock_chapitre'] ?? false);
        $lockCours = (bool) ($options['lock_cours'] ?? false);
        $lockedChapitre = $options['locked_chapitre'] ?? null;
        $lockedCours = $options['locked_cours'] ?? null;

        $coursFieldOptions = [
            'class' => Cours::class,
            'choice_label' => 'titre',
            'label' => 'Cours associe',
            'placeholder' => $lockCours ? false : 'Selectionnez un cours',
            'disabled' => $lockCours,
            'choice_attr' => static function (?Cours $cours): array {
                if (!$cours) {
                    return [];
                }

                return [
                    'data-niveau' => (string) ($cours->getNiveau() ?? ''),
                    'data-domaine' => (string) ($cours->getDomaine() ?? ''),
                ];
            },
            'attr' => ['class' => 'form-control'],
        ];
        if ($lockCours && $lockedCours) {
            $coursFieldOptions['choices'] = [$lockedCours];
            $coursFieldOptions['data'] = $lockedCours;
        }

        $chapitreFieldOptions = [
            'class' => Chapitre::class,
            'choice_label' => 'titre',
            'label' => 'Chapitre associe',
            'placeholder' => $lockChapitre ? false : 'Selectionnez un chapitre',
            'disabled' => $lockChapitre,
            'choice_attr' => static function (?Chapitre $chapitre): array {
                if (!$chapitre || !$chapitre->getCours()) {
                    return [];
                }

                $cours = $chapitre->getCours();

                return [
                    'data-cours-id' => (string) ($cours->getId() ?? ''),
                    'data-niveau' => (string) ($cours->getNiveau() ?? ''),
                    'data-domaine' => (string) ($cours->getDomaine() ?? ''),
                ];
            },
            'attr' => ['class' => 'form-control'],
        ];
        if ($lockChapitre && $lockedChapitre) {
            $chapitreFieldOptions['choices'] = [$lockedChapitre];
            $chapitreFieldOptions['data'] = $lockedChapitre;
        }

        $builder
            ->add('titre', null, [
                'label' => 'Titre du TD',
                'attr' => [
                    'class' => 'form-control',
                    'placeholder' => 'Titre du TD',
                ],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'attr' => [
                    'class' => 'form-control',
                    'rows' => 4,
                    'placeholder' => 'Description du TD',
                ],
            ])
            ->add('dateCreation', DateTimeType::class, [
                'label' => 'Date de creation',
                'widget' => 'single_text',
                'html5' => true,
                'required' => false,
                'disabled' => true,
                'attr' => ['class' => 'form-control'],
            ])
            ->add('niveau', ChoiceType::class, [
                'label' => 'Niveau (auto depuis cours)',
                'choices' => [
                    '1ere annee' => '1er',
                    '2eme annee' => '2eme',
                    '3eme annee' => '3eme',
                    '4eme annee' => '4eme',
                    '5eme annee' => '5eme',
                ],
                'placeholder' => false,
                'empty_data' => Cours::DEFAULT_NIVEAU,
                'disabled' => true,
                'attr' => ['class' => 'form-select'],
            ])
            ->add('fichier', FileType::class, [
                'label' => 'Fichier a telecharger (PDF, DOC, XLS, ZIP, etc.)',
                'required' => false,
                'mapped' => false,
                'attr' => [
                    'class' => 'form-control',
                    'accept' => '.pdf,.doc,.docx,.xls,.xlsx,.zip,.txt,.pptx',
                ],
            ])
            ->add('cours', EntityType::class, $coursFieldOptions)
            ->add('chapitre', EntityType::class, $chapitreFieldOptions);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => TD::class,
            'lock_chapitre' => false,
            'lock_cours' => false,
            'locked_chapitre' => null,
            'locked_cours' => null,
        ]);
    }
}
