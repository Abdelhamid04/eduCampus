<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\File as FileConstraint;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

class ProjectSubmissionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('textResponse', TextareaType::class, [
                'required' => false,
                'constraints' => [
                    new NotBlank(message: 'La reponse textuelle est obligatoire.'),
                    new Length(max: 5000, maxMessage: 'La reponse est trop longue ({{ limit }} caracteres max).'),
                ],
            ])
            ->add('cahier', FileType::class, [
                'mapped' => false,
                'required' => false,
                'constraints' => [
                    new FileConstraint(
                        maxSize: '20M',
                        extensions: [
                            'pdf' => [],
                            'jpg' => [],
                            'jpeg' => [],
                            'png' => [],
                            'gif' => [],
                            'doc' => [],
                            'docx' => [],
                            'zip' => [],
                        ],
                        extensionsMessage: 'Extension de fichier non autorisee pour le cahier.'
                    ),
                ],
            ])
            ->add('dossier', FileType::class, [
                'mapped' => false,
                'required' => false,
                'constraints' => [
                    new FileConstraint(
                        maxSize: '200M',
                        extensions: [
                            'pdf' => [],
                            'zip' => [],
                            'jpg' => [],
                            'jpeg' => [],
                            'png' => [],
                            'gif' => [],
                            'doc' => [],
                            'docx' => [],
                        ],
                        extensionsMessage: 'Extension de fichier non autorisee pour le dossier.'
                    ),
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([]);
    }
}
