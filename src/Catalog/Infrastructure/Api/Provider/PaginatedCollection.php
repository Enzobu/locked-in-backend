<?php

namespace App\Catalog\Infrastructure\Api\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\Pagination;
use ApiPlatform\State\Pagination\TraversablePaginator;
use Doctrine\ORM\Tools\Pagination\Paginator;

/**
 * Applies API Platform's pagination settings (page parameter, items per page)
 * to a Doctrine query, then maps each entity to its output DTO.
 */
final class PaginatedCollection
{
    public function __construct(
        private readonly Pagination $pagination,
    ) {
    }

    /**
     * @template TEntity of object
     * @template TOutput of object
     *
     * @param array<string, mixed>                                $context
     * @param callable(int $offset, ?int $limit): Paginator<TEntity> $query
     * @param callable(TEntity): TOutput                          $map
     *
     * @return iterable<TOutput>
     */
    public function provide(Operation $operation, array $context, callable $query, callable $map): iterable
    {
        if (!$this->pagination->isEnabled($operation, $context)) {
            return array_map($map, iterator_to_array($query(0, null), false));
        }

        [$page, $offset, $limit] = $this->pagination->getPagination($operation, $context);
        $paginator = $query($offset, $limit);

        $items = [];
        foreach ($paginator as $entity) {
            $items[] = $map($entity);
        }

        return new TraversablePaginator(new \ArrayIterator($items), $page, $limit, \count($paginator));
    }

    /**
     * Identifier from the URI ("/lockers/{id}"), or null when it cannot match a row.
     *
     * @param array<string, mixed> $uriVariables
     */
    public static function id(array $uriVariables): ?int
    {
        $id = $uriVariables['id'] ?? null;
        if (\is_string($id) && ctype_digit($id)) {
            $id = (int) $id;
        }

        return \is_int($id) && $id > 0 ? $id : null;
    }
}
