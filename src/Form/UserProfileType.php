<?php

namespace App\Form;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class UserProfileType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('firstName', TextType::class, [
                'label' => 'Prénom',
                'required' => false,
                'attr' => ['placeholder' => 'Aiyana'],
            ])
            ->add('lastName', TextType::class, [
                'label' => 'Nom',
                'required' => false,
                'attr' => ['placeholder' => 'Redcloud'],
            ])
            ->add('defaultBreakMinutes', IntegerType::class, [
                'label' => 'Pause par défaut (minutes)',
                'required' => false,
                'attr' => ['min' => 0, 'max' => 600, 'step' => 5, 'placeholder' => '60'],
                'help' => 'Valeur pré-remplie dans le formulaire de saisie quotidien.',
            ])
            ->add('defaultRemoteDays', ChoiceType::class, [
                'label' => 'Jours de télétravail prédéfinis',
                'required' => false,
                'choices' => [
                    'Lundi' => 1,
                    'Mardi' => 2,
                    'Mercredi' => 3,
                    'Jeudi' => 4,
                    'Vendredi' => 5,
                ],
                'expanded' => true,
                'multiple' => true,
                'attr' => ['class' => 'ts-choices'],
                'help' => 'Ces jours seront pré-cochés en télétravail à l\'ouverture de la saisie quotidienne.',
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
            // Page authentifiée (IsGranted), CSRF JS controller mismatchant côté stateless
            'csrf_protection' => false,
        ]);
    }
}
