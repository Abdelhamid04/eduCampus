<?php

namespace App\Form;

use App\Entity\Commande;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class CommandeType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('dateCommande')
            ->add('produits', TextareaType::class, [
                'required' => false,
                'help' => null,
            ])
            ->add('payment_mode', ChoiceType::class, [
                'mapped' => false,
                'required' => true,
                'choices' => [
                    'Paiement cash' => 'cash',
                    'Paiement en ligne' => 'online',
                ],
                'expanded' => true,
            ])
            ->add('phone_number', TextType::class, [
                'mapped' => false,
                'required' => true,
                'constraints' => [
                    new Assert\NotBlank(message: 'Le numero de telephone est obligatoire.'),
                    new Assert\Length(max: 30),
                ],
            ])
            ->add('adresse_livraison', TextType::class, [
                'mapped' => false,
                'required' => true,
                'constraints' => [
                    new Assert\NotBlank(message: 'L adresse de livraison est obligatoire.'),
                    new Assert\Length(max: 255),
                ],
            ])
            ->add('ville', TextType::class, [
                'mapped' => false,
                'required' => true,
                'constraints' => [
                    new Assert\NotBlank(message: 'La ville est obligatoire.'),
                    new Assert\Length(max: 120),
                ],
            ])
        ;

        $builder->get('produits')->addModelTransformer(new CallbackTransformer(
            function ($array) {
                if (empty($array)) {
                    return '';
                }
                return json_encode($array, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            },
            function ($string) {
                if (!is_string($string) || trim($string) === '') {
                    return [];
                }
                $decoded = json_decode($string, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    return $decoded;
                }

                $items = array_map('trim', explode(',', $string));
                return array_values(array_filter($items, fn($v) => $v !== ''));
            }
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Commande::class,
        ]);
    }
}
