<?php

namespace App\Shared\Infrastructure\Api;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\Pagination;
use ApiPlatform\State\Pagination\TraversablePaginator;
use App\Shared\Domain\Time\InvalidDateTime;
use App\Shared\Domain\Time\Utc;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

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
     * Date and time query filter (#85), in UTC, null when absent. Unlike the
     * other filters, an invalid value is refused (400) instead of ignored: a
     * date without an offset would silently shift the results by the offset
     * of the caller. A "+" left unencoded in the query string arrives as a
     * space and is put back.
     *
     * @param array<string, mixed> $context
     *
     * @throws BadRequestHttpException when the value is not an ISO 8601 date and time with an offset
     */
    public static function dateTimeFilter(array $context, string $name): ?\DateTimeImmutable
    {
        $value = self::stringFilter($context, $name);
        if ($value === null) {
            return null;
        }

        try {
            return Utc::parse(str_replace(' ', '+', $value));
        } catch (InvalidDateTime $e) {
            throw new BadRequestHttpException(sprintf('%s %s', $name, $e->getMessage()), $e);
        }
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
