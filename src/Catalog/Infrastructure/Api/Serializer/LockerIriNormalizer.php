<?php

namespace App\Catalog\Infrastructure\Api\Serializer;

use ApiPlatform\Metadata\Exception\InvalidArgumentException;
use ApiPlatform\Metadata\Exception\ItemNotFoundException;
use ApiPlatform\Metadata\IriConverterInterface;
use ApiPlatform\Metadata\UrlGeneratorInterface;
use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Repository\LockerRepositoryInterface;
use App\Catalog\Infrastructure\Api\Resource\LockerResource;
use Symfony\Component\Serializer\Exception\UnexpectedValueException;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Keeps the "/api/lockers/{id}" IRI for the Locker entity, which is no longer
 * an API resource: the resources still exposed as entities (Reservation,
 * LockerAction, LockerEvent) reference a locker by this IRI, in both
 * directions. Without it, the whole entity would be embedded (hardware id
 * included) and an IRI could no longer be written.
 *
 * Can be removed once no exposed entity references Locker (#105, #106).
 */
final class LockerIriNormalizer implements NormalizerInterface, DenormalizerInterface
{
    public function __construct(
        private readonly IriConverterInterface $iriConverter,
        private readonly LockerRepositoryInterface $lockers,
    ) {
    }

    public function normalize(mixed $data, ?string $format = null, array $context = []): string
    {
        \assert($data instanceof Locker);

        return $this->iriConverter->getIriFromResource(
            LockerResource::class,
            UrlGeneratorInterface::ABS_PATH,
            null,
            ['uri_variables' => ['id' => $data->getId()]],
        );
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof Locker;
    }

    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): Locker
    {
        if (!\is_string($data)) {
            throw new UnexpectedValueException(\sprintf('The type of the "locker" attribute must be "string" (IRI), "%s" given.', get_debug_type($data)));
        }

        try {
            $resource = $this->iriConverter->getResourceFromIri($data);
        } catch (ItemNotFoundException $e) {
            throw new UnexpectedValueException(\sprintf('Item not found for "%s".', $data), previous: $e);
        } catch (InvalidArgumentException $e) {
            throw new UnexpectedValueException(\sprintf('Invalid IRI "%s".', $data), previous: $e);
        }

        $locker = $resource instanceof LockerResource && $resource->id !== null
            ? $this->lockers->findById($resource->id)
            : null;

        if ($locker === null) {
            throw new UnexpectedValueException(\sprintf('Invalid IRI "%s".', $data));
        }

        return $locker;
    }

    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        return $type === Locker::class;
    }

    public function getSupportedTypes(?string $format): array
    {
        return [Locker::class => true];
    }
}
