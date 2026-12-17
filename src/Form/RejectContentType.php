<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\RejectInput;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<RejectInput>
 */
final class RejectContentType extends AbstractType
{
    /**
     * @param array<string, mixed> $options
     */
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('reason', TextareaType::class, [
                'label' => 'admin.form.reject.reason',
                'attr' => ['rows' => 3],
                'help' => 'admin.form.reject.reason_help',
                'empty_data' => '',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => RejectInput::class,
            'translation_domain' => 'messages',
        ]);
    }
}
