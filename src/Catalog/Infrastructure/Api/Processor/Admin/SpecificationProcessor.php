<?php

namespace App\Catalog\Infrastructure\Api\Processor\Admin;

use ApiPlatform\Metadata\DeleteOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Post;
use ApiPlatform\State\ProcessorInterface;
use App\Catalog\Application\CreateSpecification\CreateSpecification;
use App\Catalog\Application\DeleteSpecification\DeleteSpecification;
use App\Catalog\Application\UpdateSpecification\UpdateSpecification;
use App\Catalog\Domain\Entity\Specification;
use App\Catalog\Infrastructure\Api\CatalogHttpErrors;
use App\Catalog\Infrastructure\Api\Dto\Admin\SpecificationInput;
use App\Catalog\Infrastructure\Api\Provider\Admin\AdminSpecificationProvider;
use App\Catalog\Infrastructure\Api\Resource\Admin\AdminSpecificationResource;
use App\Catalog\Infrastructure\Doctrine\Repository\SpecificationRepository;
use App\Shared\Infrastructure\Api\PaginatedCollection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * POST, PATCH and DELETE /api/admin/specifications (#89).
 *
 * @implements ProcessorInterface<SpecificationInput|null, AdminSpecificationResource|null>
 */
final class SpecificationProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly SpecificationRepository $specifications,
        private readonly AdminSpecificationProvider $provider,
        private readonly CreateSpecification $createSpecification,
        private readonly UpdateSpecification $updateSpecification,
        private readonly DeleteSpecification $deleteSpecification,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?AdminSpecificationResource
    {
        if ($operation instanceof Post) {
            \assert($data instanceof SpecificationInput);
            $specification = CatalogHttpErrors::call(fn () => ($this->createSpecification)($data->toCreateCommand()));

            return $this->provider->resources([$specification])[0];
        }

        $specification = $this->find($uriVariables);

        if ($operation instanceof DeleteOperationInterface) {
            CatalogHttpErrors::call(fn () => ($this->deleteSpecification)($specification));

            return null;
        }

        \assert($data instanceof SpecificationInput);
        $specification = CatalogHttpErrors::call(fn () => ($this->updateSpecification)($specification, $data->toUpdateCommand()));

        return $this->provider->resources([$specification])[0];
    }

    /**
     * @param array<string, mixed> $uriVariables
     */
    private function find(array $uriVariables): Specification
    {
        $id = PaginatedCollection::id($uriVariables);

        return ($id !== null ? $this->specifications->findById($id) : null)
            ?? throw new NotFoundHttpException('Specification not found.');
    }
}
