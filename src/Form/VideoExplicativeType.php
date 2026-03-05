<?php

namespace App\Form;

use App\Entity\VideoExplicative;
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
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Form\CallbackTransformer;

class VideoExplicativeType extends AbstractType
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
            'required' => true,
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
                'label' => 'Titre de la video',
                'attr' => ['class' => 'form-control', 'placeholder' => 'Titre de la video']
            ])
            ->add('urlVideo', null, [
                'label' => 'URL Video (optionnel)',
                'required' => false,
                'attr' => ['class' => 'form-control', 'placeholder' => 'https://www.youtube.com/...']
            ])
            ->add('videoFileUpload', FileType::class, [
                'label' => 'Fichier video (optionnel)',
                'mapped' => false,
                'required' => false,
                'constraints' => [
                    new File(
                        maxSize: '500M',
                        extensions: [
                            'mp4' => [],
                            'webm' => [],
                            'mov' => [],
                            'avi' => [],
                            'mkv' => [],
                        ],
                        extensionsMessage: 'Extension video non autorisee.'
                    ),
                ],
                'attr' => [
                    'class' => 'form-control',
                    'accept' => '.mp4,.webm,.mov,.avi,.mkv',
                ],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'attr' => ['class' => 'form-control', 'rows' => 4, 'placeholder' => 'Description de la video']
            ])
            ->add('dateCreation', DateTimeType::class, [
                'label' => 'Date de creation',
                'widget' => 'single_text',
                'html5' => true,
                'required' => false,
                'disabled' => true,
                'attr' => ['class' => 'form-control']
            ])
            ->add('niveau', ChoiceType::class, [
                'label' => 'Niveau',
                'choices' => [
                    '1er' => '1er',
                    '2eme' => '2eme',
                    '3eme' => '3eme',
                    '4eme' => '4eme',
                    '5eme' => '5eme',
                ],
                'placeholder' => false,
                'required' => false,
                'disabled' => true,
                'attr' => ['class' => 'form-control']
            ])
            ->add('cours', EntityType::class, $coursFieldOptions)
            ->add('chapitre', EntityType::class, $chapitreFieldOptions);

        $builder->get('videoFileUpload')->addViewTransformer(new CallbackTransformer(
            static fn ($filename) => null,
            static fn ($file) => $file,
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => VideoExplicative::class,
            'lock_chapitre' => false,
            'lock_cours' => false,
            'locked_chapitre' => null,
            'locked_cours' => null,
        ]);
    }
}
