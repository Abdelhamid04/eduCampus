<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Form\FormError;

class ProduitTypeExtended extends AbstractType
{
    public const TYPE_PHYSIQUE = 'PHYSIQUE';
    public const TYPE_NUMERIQUE = 'NUMERIQUE';

    private const CATEGORIES_PHYSIQUE = [
        'Maquettes' => 'Maquettes',
        'Manettes' => 'Manettes',
        'Fournitures scolaires' => 'Fournitures scolaires',
    ];

    private const CATEGORIES_NUMERIQUE = [
        'Silver' => 'Silver',
        'Gold' => 'Gold',
    ];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nom', TextType::class, [
                'required' => true,
                'constraints' => [new Assert\NotBlank(), new Assert\Length(min: 3, max: 255)],
            ])
            ->add('description', TextareaType::class, [
                'required' => true,
                'constraints' => [new Assert\NotBlank(), new Assert\Length(min: 10, max: 2000)],
                'attr' => ['rows' => 4]
            ])
            ->add('prix', NumberType::class, [
                'required' => true,
                'constraints' => [new Assert\NotBlank(), new Assert\PositiveOrZero()],
                'scale' => 2,
            ])
            ->add('stock', NumberType::class, [
                'required' => true,
                'constraints' => [new Assert\NotBlank(), new Assert\PositiveOrZero()],
                'scale' => 0,
            ])
            ->add('type', ChoiceType::class, [
                'choices' => [
                    'Physique' => self::TYPE_PHYSIQUE,
                    'Numérique' => self::TYPE_NUMERIQUE,
                ],
                'placeholder' => '-- Sélectionner un type --',
                'required' => true,
                'constraints' => [new Assert\NotBlank(), new Assert\Choice(choices: [self::TYPE_PHYSIQUE, self::TYPE_NUMERIQUE], strict: true)],
            ])
            // category will be dynamically modified based on type
            ->add('categorie', ChoiceType::class, [
                'choices' => self::CATEGORIES_PHYSIQUE + self::CATEGORIES_NUMERIQUE,
                'placeholder' => '-- Sélectionner une catégorie --',
                'required' => true,
                'constraints' => [new Assert\NotBlank()],
            ])
            ->add('image', FileType::class, [
                'required' => false,
                'mapped' => false,
                'constraints' => [
                    new Assert\File(
                        maxSize: '5M',
                        extensions: [
                            'jpg' => [],
                            'jpeg' => [],
                            'png' => [],
                            'gif' => [],
                            'webp' => [],
                        ],
                        extensionsMessage: 'Extension de fichier image non autorisee.'
                    ),
                ],
            ])
        ;

        // Adjust category choices when form is initialized with data
        $builder->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event) {
            $form = $event->getForm();
            $data = $event->getData();

            $type = null;
            if (is_array($data) && isset($data['type'])) {
                $type = $data['type'];
            } elseif (is_object($data) && method_exists($data, 'getType')) {
                $type = $data->getType();
            }

            $this->updateCategoryField($form, $type);
        });

        // Adjust category choices on submit and validate coherence
        $builder->addEventListener(FormEvents::PRE_SUBMIT, function (FormEvent $event) {
            $form = $event->getForm();
            $data = $event->getData();

            $submittedType = $data['type'] ?? null;
            $submittedCategory = $data['categorie'] ?? null;

            $this->updateCategoryField($form, $submittedType);

            // server-side coherence validation
            if ($submittedType === self::TYPE_PHYSIQUE) {
                if (!in_array($submittedCategory, array_values(self::CATEGORIES_PHYSIQUE), true)) {
                    $form->get('categorie')->addError(new FormError('La catégorie sélectionnée n\'est pas valide pour un produit physique.'));
                }
            } elseif ($submittedType === self::TYPE_NUMERIQUE) {
                if (!in_array($submittedCategory, array_values(self::CATEGORIES_NUMERIQUE), true)) {
                    $form->get('categorie')->addError(new FormError('La catégorie sélectionnée n\'est pas valide pour un produit numérique.'));
                }
            } else {
                $form->get('type')->addError(new FormError('Type invalide.'));
            }
        });
    }

    private function updateCategoryField($form, ?string $type): void
    {
        $choices = self::CATEGORIES_PHYSIQUE + self::CATEGORIES_NUMERIQUE;
        if ($type === self::TYPE_PHYSIQUE) {
            $choices = self::CATEGORIES_PHYSIQUE;
        } elseif ($type === self::TYPE_NUMERIQUE) {
            $choices = self::CATEGORIES_NUMERIQUE;
        }

        if ($form->has('categorie')) {
            $form->remove('categorie');
        }

        $form->add('categorie', ChoiceType::class, [
            'choices' => $choices,
            'placeholder' => '-- Sélectionner une catégorie --',
            'required' => true,
            'constraints' => [new Assert\NotBlank()],
        ]);
    }
}
