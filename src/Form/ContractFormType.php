<?php

namespace App\Form;

use App\Entity\Contract;
use App\Enum\ContractType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Un contrat de l'historique : ce qui est négocié (type, période, volume).
 * Les préférences de saisie (pause, jours de télétravail) restent sur le profil.
 */
class ContractFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('type', EnumType::class, [
                'class' => ContractType::class,
                'label' => 'Type de contrat',
                'placeholder' => '— Sélectionner —',
                'choice_label' => fn (ContractType $c) => $c->getLabel(),
            ])
            ->add('jobTitle', TextType::class, [
                'label' => 'Poste',
                'required' => false,
                'attr' => ['placeholder' => 'Designer produit, Développeur·euse…'],
            ])
            ->add('startDate', DateType::class, [
                'label' => 'Début du contrat',
                'widget' => 'single_text',
            ])
            ->add('endDate', DateType::class, [
                'label' => 'Fin prévue',
                'required' => false,
                'widget' => 'single_text',
                'help' => 'À laisser vide pour une durée indéterminée (CDI, freelance).',
            ])
            ->add('weeklyHours', NumberType::class, [
                'label' => 'Heures hebdomadaires',
                'required' => false,
                'scale' => 2,
                'html5' => true,
                'attr' => ['step' => '0.25', 'min' => 0, 'max' => 60, 'placeholder' => '35'],
                'help' => 'Ex : 35, 37.5, 39, 40.',
            ])
            ->add('workingDaysPerWeek', IntegerType::class, [
                'label' => 'Jours travaillés par semaine',
                'required' => false,
                'attr' => ['min' => 1, 'max' => 5],
                'help' => 'Nombre de jours ouvrés contractuels (1 à 5, week-ends toujours chômés).',
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Contract::class,
        ]);
    }
}
