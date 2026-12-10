<?php

namespace App\Catalog\Infrastructure\Api\Serializer;

use ApiPlatform\JsonSchema\Metadata\Property\Factory\SchemaPropertyMetadataFactory;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\Property\Factory\PropertyMetadataFactoryInterface;
use App\Catalog\Domain\Entity\Locker;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\TypeInfo\Type;
use Symfony\Component\TypeInfo\Type\ObjectType;

/**
 * Documents a relation to the Locker entity as the IRI written and read by
 * LockerIriNormalizer, instead of an embedded entity.
 *
 * Can be removed with LockerIriNormalizer (#105, #106).
 */
#[AsDecorator('api_platform.metadata.property.metadata_factory')]
final class LockerIriPropertyMetadataFactory implements PropertyMetadataFactoryInterface
{
    public function __construct(
        private readonly PropertyMetadataFactoryInterface $decorated,
    ) {
    }

    public function create(string $resourceClass, string $property, array $options = []): ApiProperty
    {
        $metadata = $this->decorated->create($resourceClass, $property, $options);

        $type = $metadata->getNativeType();
        $isLocker = static fn (Type $type): bool => $type instanceof ObjectType && is_a($type->getClassName(), Locker::class, true);
        if ($type === null || !$type->isSatisfiedBy($isLocker)) {
            return $metadata;
        }

        $schema = ['type' => 'string', 'format' => 'iri-reference', 'example' => '/api/lockers/1'];
        if ($type->isNullable()) {
            $schema['type'] = ['string', 'null'];
        }

        return $metadata
            ->withSchema($schema)
            ->withExtraProperties([SchemaPropertyMetadataFactory::JSON_SCHEMA_USER_DEFINED => true] + $metadata->getExtraProperties());
    }
}
