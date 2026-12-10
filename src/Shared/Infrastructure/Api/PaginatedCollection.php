<?php

namespace App\Shared\Infrastructure\Api;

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
     * Same as provide(), for a query that is not a Doctrine Paginator (an
     * aggregate SQL query, for instance): $query returns one page of output
     * items and the total number of items.
     *
     * @template TOutput of object
     *
     * @param array<string, mixed>                                              $context
     * @param callable(int $offset, ?int $limit): array{0: list<TOutput>, 1: int} $query
     *
     * @return iterable<TOutput>
     */
    public function provideCounted(Operation $operation, array $context, callable $query): iterable
    {
        if (!$this->pagination->isEnabled($operation, $context)) {
            return $query(0, null)[0];
        }

        [$page, $offset, $limit] = $this->pagination->getPagination($operation, $context);
        [$items, $total] = $query($offset, $limit);

        return new TraversablePaginator(new \ArrayIterator($items), $page, $limit, $total);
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

    /**
     * Positive integer query filter (?lockerBayId=3), null when absent or not made of digits.
     *
     * @param array<string, mixed> $context
     */
    public static function intFilter(array $context, string $name): ?int
    {
        return self::id(['id' => $context['filters'][$name] ?? null]);
    }

    /**
     * Trimmed text query filter (?q=…), null when absent or empty.
     *
     * @param array<string, mixed> $context
     */
    public static function stringFilter(array $context, string $name): ?string
    {
        $value = $context['filters'][$name] ?? null;
        if (!\is_string($value) || trim($value) === '') {
            return null;
        }

        return trim($value);
    }

    /**
     * Boolean query filter (?deleted=true|1), false when absent.
     *
     * @param array<string, mixed> $context
     */
    public static function boolFilter(array $context, string $name): bool
    {
        $value = $context['filters'][$name] ?? null;

        return \is_string($value) && \in_array(strtolower($value), ['1', 'true'], true);
    }
}
