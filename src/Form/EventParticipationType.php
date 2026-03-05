<?php

namespace App\Form;

use App\Entity\EventParticipation;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class EventParticipationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('firstName', TextType::class, [
                'label' => 'Nom',
                'required' => false,
                'attr' => ['placeholder' => 'Votre nom'],
            ])
            ->add('lastName', TextType::class, [
                'label' => 'Prenom',
                'required' => false,
                'attr' => ['placeholder' => 'Votre prenom'],
            ])
            ->add('phoneNumber', TextType::class, [
                'label' => 'Numero de telephone',
                'required' => false,
                'attr' => ['placeholder' => 'Ex: 20 000 000'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => EventParticipation::class,
        ]);
    }
}

