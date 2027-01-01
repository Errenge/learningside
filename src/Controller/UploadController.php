<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\UploadInput;
use App\Entity\Upload;
use App\Entity\User;
use App\Exception\UploadException;
use App\Form\UploadFileType;
use App\Repository\UploadRepository;
use App\Security\Voter\UploadVoter;
use App\Service\UploadService;
use App\Service\UploadStorage;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted(User::ROLE_USER)]
final class UploadController extends AbstractController
{
    /**
     * @var list<string>
     */
    private const array PREVIEWABLE_MIME_TYPES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'application/pdf',
    ];

    public function __construct(
        private readonly UploadRepository $uploads,
        private readonly UploadService $uploadService,
        private readonly UploadStorage $storage,
        private readonly TranslatorInterface $translator,
        private readonly RateLimiterFactory $uploadsLimiter,
    ) {
    }

    #[Route('/uploads', name: 'app_upload_index', methods: ['GET'])]
    public function index(#[CurrentUser] User $user): Response
    {
        return $this->render('uploads/index.html.twig', [
            'uploads' => $this->uploads->findByUploader($user),
        ]);
    }

    #[Route('/uploads/new', name: 'app_upload_new', methods: ['GET', 'POST'])]
    public function new(Request $request, #[CurrentUser] User $user): Response
    {
        $input = new UploadInput();
        $form = $this->createForm(UploadFileType::class, $input);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            $limit = $this->uploadsLimiter
                ->create($user->getId()->toRfc4122())
                ->consume();

            if (!$limit->isAccepted()) {
                throw new TooManyRequestsHttpException(max(1, $limit->getRetryAfter()->getTimestamp() - time()), 'Too many uploads. Please try again later.');
            }
        }

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->uploadService->create($user, $input->file, $input->note, $input->rightsConfirmed);
                $this->addFlash('success', 'uploads.flash.created');

                return $this->redirectToRoute('app_upload_index');
            } catch (UploadException $exception) {
                $form->get('file')->addError(new FormError(
                    $this->translator->trans($exception->getMessageKey(), [], 'validators'),
                ));
            }
        }

        return $this->render('uploads/new.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/uploads/{id}/file', name: 'app_upload_download', methods: ['GET'])]
    public function download(string $id): Response
    {
        $upload = $this->findAuthorizedUpload($id);

        return $this->fileResponse($upload, ResponseHeaderBag::DISPOSITION_ATTACHMENT);
    }

    #[Route('/uploads/{id}/preview', name: 'app_upload_preview', methods: ['GET'])]
    public function preview(string $id): Response
    {
        $upload = $this->findAuthorizedUpload($id);

        if (!\in_array($upload->getMimeType(), self::PREVIEWABLE_MIME_TYPES, true)) {
            throw $this->createNotFoundException('Preview not available.');
        }

        return $this->fileResponse($upload, ResponseHeaderBag::DISPOSITION_INLINE);
    }

    #[Route('/uploads/{id}/view', name: 'app_upload_view', methods: ['GET'])]
    public function view(string $id): Response
    {
        $upload = $this->findAuthorizedUpload($id);

        if ('application/pdf' === $upload->getMimeType()) {
            return $this->redirectToRoute('app_upload_preview', ['id' => $upload->getId()->toRfc4122()]);
        }

        if (!\in_array($upload->getMimeType(), self::PREVIEWABLE_MIME_TYPES, true)) {
            throw $this->createNotFoundException('Preview not available.');
        }

        $response = $this->render('uploads/view.html.twig', [
            'upload' => $upload,
        ]);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    private function findAuthorizedUpload(string $id): Upload
    {
        $upload = $this->uploads->findOneById($id);

        if (!$upload instanceof Upload) {
            throw $this->createNotFoundException('Upload not found.');
        }

        $this->denyAccessUnlessGranted(UploadVoter::VIEW, $upload);

        if (!$this->storage->exists($upload->getStoredPath())) {
            throw $this->createNotFoundException('Upload file not found.');
        }

        return $upload;
    }

    private function fileResponse(Upload $upload, string $disposition): BinaryFileResponse
    {
        $response = new BinaryFileResponse($this->storage->path($upload->getStoredPath()));
        $response->setContentDisposition($disposition, $upload->getOriginalName());
        $response->headers->set('Content-Type', $upload->getMimeType());
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
