<?php

declare(strict_types=1);

namespace Siganushka\MediaBundle\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Siganushka\GenericBundle\Dto\PageQueryDto;
use Siganushka\GenericBundle\Serializer\Normalizer\FormErrorNormalizer;
use Siganushka\MediaBundle\Dto\MediaQueryDto;
use Siganushka\MediaBundle\Form\MediaUploadType;
use Siganushka\MediaBundle\MediaManagerInterface;
use Siganushka\MediaBundle\Repository\MediaRepository;
use Siganushka\MediaBundle\Rule;
use Siganushka\MediaBundle\Serializer\Normalizer\MediaNormalizer;
use Siganushka\MediaBundle\Utils\FileUtils;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\Util\FormUtil;
use Symfony\Component\Form\Util\ServerParams;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;

class MediaController extends AbstractController
{
    public function __construct(private readonly MediaRepository $mediaRepository)
    {
    }

    public function getCollection(PaginatorInterface $paginator, PageQueryDto $page, #[MapQueryString] MediaQueryDto $dto): Response
    {
        $qb = $this->mediaRepository->createQueryBuilderWithQueryDto('m', $dto);
        $query = $this->mediaRepository->prepareQuery($qb->getQuery());

        $pagination = $paginator->paginate($query, $page->page, $page->size);

        return $this->json($pagination, context: [
            MediaNormalizer::AS_REFERENCE => false,
        ]);
    }

    public function postCollection(Request $request, EntityManagerInterface $entityManager, MediaManagerInterface $mediaManager, #[Autowire(service: 'form.server_params')] ServerParams $serverParams): Response
    {
        $tempFile = null;

        try {
            $submittedData = $this->parseSubmittedData($request, $tempFile);

            $form = $this->createForm(MediaUploadType::class);
            $form->submit($submittedData);

            if ($serverParams->hasPostMaxSizeBeenExceeded()) {
                $form->addError(new FormError($form->getConfig()->getOption('upload_max_size_message')()));
            }

            if (!$form->isValid()) {
                return $this->json($form, Response::HTTP_BAD_REQUEST, context: [
                    FormErrorNormalizer::STATUS => Response::HTTP_BAD_REQUEST,
                    FormErrorNormalizer::ERRORS => false,
                ]);
            }

            /** @var array{rule: Rule, file: File} $data */
            $data = $form->getData();

            $entity = $mediaManager->save($data['rule'], $data['file']);
            $status = $entityManager->contains($entity) ? Response::HTTP_OK : Response::HTTP_CREATED;

            $entityManager->persist($entity);
            $entityManager->flush();

            return $this->json($entity, $status, context: [
                MediaNormalizer::AS_REFERENCE => false,
            ]);
        } finally {
            if (null !== $tempFile && is_file($tempFile)) {
                (new Filesystem())->remove($tempFile);
            }
        }
    }

    public function getItem(string $hash): Response
    {
        $entity = $this->mediaRepository->findOneByHash($hash)
            ?? throw $this->createNotFoundException();

        return $this->json($entity, context: [
            MediaNormalizer::AS_REFERENCE => false,
        ]);
    }

    public function deleteItem(EntityManagerInterface $entityManager, string $hash): Response
    {
        $entity = $this->mediaRepository->findOneByHash($hash)
            ?? throw $this->createNotFoundException();

        $entityManager->remove($entity);
        $entityManager->flush();

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    private function parseSubmittedData(Request $request, ?string &$tempFile = null): array
    {
        $submittedData = array_replace($request->query->all(), $request->request->all());

        if ($request->files->has('file')) {
            $submittedData = FormUtil::mergeParamsAndFiles($submittedData, $request->files->all());
        } elseif (!$this->isFormContentType($request) && '' !== ($content = $request->getContent())) {
            $tempFile = FileUtils::createFromContent($content);
            $submittedData['file'] = new File($tempFile);
        }

        return $submittedData;
    }

    private function isFormContentType(Request $request): bool
    {
        $contentType = (string) $request->headers->get('CONTENT_TYPE', '');

        return 1 === preg_match('#^(multipart/form-data|application/x-www-form-urlencoded)\b#i', trim($contentType));
    }
}
