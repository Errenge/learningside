<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\UploadInput;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<UploadInput>
 */
final class UploadFileType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('file', FileType::class, [
                'label' => 'uploads.form.file',
                'required' => true,
                'attr' => [
                    'accept' => '.jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf',
                ],
                'help' => 'uploads.form.file_help',
            ])
            ->add('note', TextareaType::class, [
                'label' => 'uploads.form.note',
                'required' => false,
                'attr' => ['rows' => 3],
                'empty_data' => null,
            ])
            ->add('rightsConfirmed', CheckboxType::class, [
                'label' => false,
                'required' => true,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => UploadInput::class,
            'translation_domain' => 'messages',
        ]);
    }
}
