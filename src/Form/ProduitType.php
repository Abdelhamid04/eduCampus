<?php

namespace App\Form;

use App\Entity\Produit;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ProduitType extends AbstractType
{
    // Constantes pour les valeurs restreintes
    public const TYPES = ['Product', 'PDS', 'Compactus', 'Paperback'];
    public const CATEGORIES = ['Software', 'Finance', 'Food', 'Design', 'Web Development', 'Information Technology', 'Science'];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nom', TextType::class, [
                'label' => 'Nom du produit',
                'required' => false,
                'attr' => [
                    'placeholder' => 'Ex: Cours Symfony',
                    'class' => 'form-control',
                ]
            ])
            
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
                'attr' => [
                    'placeholder' => 'Décrivez le produit en détail...',
                    'rows' => 4,
                    'class' => 'form-control',
                ]
            ])
            
            ->add('prix', NumberType::class, [
                'label' => 'Prix (€)',
                'required' => false,
                'attr' => [
                    'placeholder' => '0.00',
                    'step' => '0.01',
                    'min' => '0',
                    'class' => 'form-control',
                ]
            ])
            
            ->add('type', ChoiceType::class, [
                'label' => 'Type',
                'required' => false,
                'placeholder' => '-- Sélectionnez un type --',
                'choices' => array_combine(self::TYPES, self::TYPES),
                'attr' => [
                    'class' => 'form-select',
                ]
            ])
            
            ->add('categorie', ChoiceType::class, [
                'label' => 'Catégorie',
                'required' => false,
                'placeholder' => '-- Sélectionnez une catégorie --',
                'choices' => array_combine(self::CATEGORIES, self::CATEGORIES),
                'attr' => [
                    'class' => 'form-select',
                ]
            ])
            
            ->add('image', FileType::class, [
                'label' => 'Image du produit',
                'mapped' => false,
                'required' => false,
                'attr' => [
                    'accept' => 'image/*',
                    'class' => 'form-control',
                ]
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Produit::class,
        ]);
    }
}

