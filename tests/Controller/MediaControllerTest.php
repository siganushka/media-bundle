<?php

declare(strict_types=1);

namespace Siganushka\MediaBundle\Tests\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\Pagination\PaginationInterface;
use Knp\Component\Pager\PaginatorInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Siganushka\GenericBundle\Dto\PageQueryDto;
use Siganushka\MediaBundle\Controller\MediaController;
use Siganushka\MediaBundle\Dto\MediaQueryDto;
use Siganushka\MediaBundle\Form\MediaUploadType;
use Siganushka\MediaBundle\MediaManagerInterface;
use Siganushka\MediaBundle\Repository\MediaRepository;
use Siganushka\MediaBundle\Rule;
use Siganushka\MediaBundle\RuleRegistry;
use Siganushka\MediaBundle\Tests\Fixtures\TestMedia;
use Symfony\Component\Form\Extension\HttpFoundation\HttpFoundationExtension;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\Util\ServerParams;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Validator\Validation;

class MediaControllerTest extends TestCase
{
    public function testGetCollection(): void
    {
        $dto = new MediaQueryDto(name: 'foo');
        $page = new PageQueryDto(2, 15);

        $query = $this->createMock(\Doctrine\ORM\Query::class);
        $qb = $this->createMock(\Doctrine\ORM\QueryBuilder::class);
        $repository = $this->createMock(MediaRepository::class);
        $repository->expects(static::once())
            ->method('createQueryBuilderWithQueryDto')
            ->with('m', $dto)
            ->willReturn($qb)
        ;
        $repository->expects(static::once())
            ->method('prepareQuery')
            ->with($query)
            ->willReturn($query)
        ;

        $qb->expects(static::once())->method('getQuery')->willReturn($query);

        $pagination = $this->createMock(PaginationInterface::class);
        $paginator = $this->createMock(PaginatorInterface::class);
        $paginator->expects(static::once())
            ->method('paginate')
            ->with($query, 2, 15)
            ->willReturn($pagination)
        ;

        $controller = $this->createController(repository: $repository);
        $response = $controller->getCollection($paginator, $page, $dto);

        static::assertSame(Response::HTTP_OK, $response->getStatusCode());
    }

    #[DataProvider('formContentTypeProvider')]
    public function testPostCollectionDoesNotTreatFormBodyAsRawFile(string $contentType, string $body): void
    {
        $controller = $this->createController();

        $request = Request::create(
            '/media',
            'POST',
            ['rule' => 'foo'],
            server: ['CONTENT_TYPE' => $contentType],
            content: $body
        );

        $mediaManager = $this->createMock(MediaManagerInterface::class);
        $mediaManager->expects(static::never())->method('save');

        $response = $controller->postCollection(
            $request,
            $this->createMock(EntityManagerInterface::class),
            $mediaManager,
            new ServerParams()
        );

        static::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
    }

    public static function formContentTypeProvider(): iterable
    {
        yield ['application/x-www-form-urlencoded', 'rule=foo'];
        yield ['multipart/form-data; boundary=---123', '-----123--'];
    }

    public function testPostCollectionCleansRawTempFileOnValidationFailure(): void
    {
        $controller = $this->createController();

        $before = glob(sys_get_temp_dir().'/siganushka_media_*') ?: [];

        $request = Request::create(
            '/media?rule=invalid_rule',
            'POST',
            server: ['CONTENT_TYPE' => 'application/octet-stream'],
            content: 'raw binary content'
        );

        $mediaManager = $this->createMock(MediaManagerInterface::class);
        $mediaManager->expects(static::never())->method('save');

        $response = $controller->postCollection(
            $request,
            $this->createMock(EntityManagerInterface::class),
            $mediaManager,
            new ServerParams()
        );

        $after = glob(sys_get_temp_dir().'/siganushka_media_*') ?: [];

        static::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
        static::assertSame($before, $after);
    }

    public function testPostCollectionWhenPostMaxSizeExceeded(): void
    {
        $controller = $this->createController();
        $request = Request::create('/media?rule=foo', 'POST');

        $serverParams = $this->createMock(ServerParams::class);
        $serverParams->method('hasPostMaxSizeBeenExceeded')->willReturn(true);

        $mediaManager = $this->createMock(MediaManagerInterface::class);
        $mediaManager->expects(static::never())->method('save');

        $response = $controller->postCollection(
            $request,
            $this->createMock(EntityManagerInterface::class),
            $mediaManager,
            $serverParams
        );

        static::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
    }

    public function testPostCollectionWithRawContentSavesAndCleansTempFile(): void
    {
        $rule = new Rule('foo');
        $media = (new TestMedia())->setHash('abc123')->setUrl('http://localhost/uploads/test.txt');
        $controller = $this->createController($rule);

        $capturedTempPath = null;
        $mediaManager = $this->createMock(MediaManagerInterface::class);
        $mediaManager->expects(static::once())
            ->method('save')
            ->with(
                static::identicalTo($rule),
                static::callback(static function (File $file) use (&$capturedTempPath): bool {
                    $capturedTempPath = $file->getPathname();

                    return is_file($capturedTempPath) && 'hello world' === file_get_contents($capturedTempPath);
                })
            )
            ->willReturn($media)
        ;

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('contains')->with($media)->willReturn(false);
        $entityManager->expects(static::once())->method('persist')->with($media);
        $entityManager->expects(static::once())->method('flush');

        $request = Request::create(
            '/media?rule=foo',
            'POST',
            server: ['CONTENT_TYPE' => 'text/plain'],
            content: 'hello world'
        );

        $response = $controller->postCollection(
            $request,
            $entityManager,
            $mediaManager,
            new ServerParams()
        );

        static::assertSame(Response::HTTP_CREATED, $response->getStatusCode());
        static::assertIsString($capturedTempPath);
        static::assertFileDoesNotExist($capturedTempPath);
    }

    public function testPostCollectionWithUploadedFileReturnsOkWhenExistingEntityReused(): void
    {
        $rule = new Rule('foo');
        $media = (new TestMedia())->setHash('abc123')->setUrl('http://localhost/uploads/php.jpg');
        $controller = $this->createController($rule);

        $uploadedFile = new UploadedFile('./tests/Fixtures/php.jpg', 'php.jpg', 'image/jpeg', null, true);

        $mediaManager = $this->createMock(MediaManagerInterface::class);
        $mediaManager->expects(static::once())
            ->method('save')
            ->with(static::identicalTo($rule), static::identicalTo($uploadedFile))
            ->willReturn($media)
        ;

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('contains')->with($media)->willReturn(true);
        $entityManager->expects(static::once())->method('persist')->with($media);
        $entityManager->expects(static::once())->method('flush');

        $request = Request::create('/media', 'POST', ['rule' => 'foo'], files: ['file' => $uploadedFile]);

        $response = $controller->postCollection($request, $entityManager, $mediaManager, new ServerParams());

        static::assertSame(Response::HTTP_OK, $response->getStatusCode());
    }

    public function testGetItemAndNotFound(): void
    {
        $media = (new TestMedia())->setHash('abc123');
        $repository = $this->createMock(MediaRepository::class);
        $repository->method('findOneByHash')->willReturnMap([
            ['abc123', $media],
            ['missing', null],
        ]);

        $controller = $this->createController(repository: $repository);

        $response = $controller->getItem('abc123');
        static::assertSame(Response::HTTP_OK, $response->getStatusCode());

        $this->expectException(NotFoundHttpException::class);
        $controller->getItem('missing');
    }

    public function testDeleteItemAndNotFound(): void
    {
        $media = (new TestMedia())->setHash('abc123');
        $repository = $this->createMock(MediaRepository::class);
        $repository->method('findOneByHash')->willReturnMap([
            ['abc123', $media],
            ['missing', null],
        ]);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(static::once())->method('remove')->with($media);
        $entityManager->expects(static::once())->method('flush');

        $controller = $this->createController(repository: $repository);

        $response = $controller->deleteItem($entityManager, 'abc123');
        static::assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode());

        $this->expectException(NotFoundHttpException::class);
        $controller->deleteItem($entityManager, 'missing');
    }

    private function createController(?Rule $rule = null, ?MediaRepository $repository = null): MediaController
    {
        $rule ??= new Rule('foo');

        $registry = $this->createMock(RuleRegistry::class);
        $registry->method('all')->willReturn([$rule->alias => $rule]);

        $formFactory = Forms::createFormFactoryBuilder()
            ->addExtension(new HttpFoundationExtension())
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->addType(new MediaUploadType($registry))
            ->getFormFactory()
        ;

        $container = $this->createMock(ContainerInterface::class);
        $container->method('has')->willReturnCallback(static fn (string $id): bool => FormFactoryInterface::class === $id || 'form.factory' === $id);
        $container->method('get')->willReturnCallback(static fn (string $id): mixed => match ($id) {
            'form.factory', FormFactoryInterface::class => $formFactory,
            default => null,
        });

        $controller = new MediaController($repository ?? $this->createMock(MediaRepository::class));
        $controller->setContainer($container);

        return $controller;
    }
}
