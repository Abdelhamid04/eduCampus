<?php

namespace App\Form;

use App\Entity\Commande;
use App\Entity\Livraison;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class LivraisonType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $readOnlyMode = (bool) $options['readonly_except_date'];
        $minDateTime = (new \DateTime('+1 minute'))->format('Y-m-d\TH:i');

        $builder
            ->add('adresse', null, [
                'disabled' => $readOnlyMode,
            ])
            ->add('ville', null, [
                'disabled' => $readOnlyMode,
            ])
            ->add('phoneNumber', null, [
                'required' => false,
                'disabled' => $readOnlyMode,
            ])
            ->add('dateLivraison', null, [
                'widget' => 'single_text',
                'constraints' => [
                    new Assert\GreaterThan([
                        'value' => 'now',
                        'message' => 'La date de livraison doit etre strictement dans le futur.',
                    ]),
                ],
                'attr' => [
                    'min' => $minDateTime,
                ],
            ])
            ->add('statusLivraison', ChoiceType::class, [
                'choices' => [
                    'En preparation' => Livraison::STATUS_EN_PREPARATION,
                    'Livree' => Livraison::STATUS_LIVREE,
                    'Annulee' => Livraison::STATUS_ANNULEE,
                ],
                'disabled' => false,
            ])
            ->add('commande', EntityType::class, [
                'class' => Commande::class,
                'choice_label' => 'id',
                'disabled' => $readOnlyMode,
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Livraison::class,
            'readonly_except_date' => false,
        ]);
    }
}
