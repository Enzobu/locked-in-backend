<?php

namespace App\Tests\Functional;

use ApiPlatform\Metadata\HttpOperation;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\Factory\ResourceNameCollectionFactoryInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\Compound;
use Symfony\Component\Validator\Mapping\CascadingStrategy;
use Symfony\Component\Validator\Mapping\ClassMetadata;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * #84: guard on the validation of every input, like ApiWriteSurfaceTest for
 * the write routes. Every operation that reads a body deserializes it into an
 * input DTO whose every property carries at least one constraint, nested
 * inputs are validated (Valid), and every custom message is translated.
 */
final class InputConstraintCoverageTest extends KernelTestCase
{
    private const LOCALES = ['fr', 'de', 'it'];

    /**
     * Input class => [operation name, ...], for every operation that reads a body.
     *
     * @return array<class-string, list<string>>
     */
    private function operationInputs(): array
    {
        $container = static::getContainer();
        $names = $container->get('api_platform.metadata.resource.name_collection_factory');
        $metadata = $container->get('api_platform.metadata.resource.metadata_collection_factory');
        self::assertInstanceOf(ResourceNameCollectionFactoryInterface::class, $names);
        self::assertInstanceOf(ResourceMetadataCollectionFactoryInterface::class, $metadata);

        $inputs = [];
        foreach ($names->create() as $resourceClass) {
            foreach ($metadata->create($resourceClass) as $resource) {
                foreach ($resource->getOperations() ?? [] as $name => $operation) {
                    if (!$operation instanceof HttpOperation || !\in_array($operation->getMethod(), ['POST', 'PUT', 'PATCH'], true)) {
                        continue;
                    }
                    $input = $operation->getInput();
                    if ($operation->canDeserialize() === false || $input === false || (\is_array($input) && ($input['class'] ?? null) === null)) {
                        continue;
                    }
                    $class = \is_array($input) ? $input['class'] : $operation->getClass();
                    $inputs[$class][] = $name;
                }
            }
        }

        return $inputs;
    }

    public function testEveryOperationReadingABodyUsesAnInputDto(): void
    {
        self::bootKernel();

        $inputs = $this->operationInputs();
        self::assertNotEmpty($inputs);
        foreach ($inputs as $class => $operations) {
            self::assertMatchesRegularExpression(
                '/^App\\\\\w+\\\\Infrastructure\\\\Api\\\\Dto\\\\(Admin\\\\)?\w+Input$/',
                $class,
                'The body of '.implode(', ', $operations).' must be deserialized into an input DTO (Infrastructure/Api/Dto/*Input).',
            );
        }
    }

    public function testEveryInputPropertyCarriesAConstraint(): void
    {
        self::bootKernel();

        $classes = array_unique(array_merge(array_keys($this->operationInputs()), self::dtoClasses()));
        foreach ($classes as $class) {
            $this->assertConstrained($class);
        }
    }

    public function testEveryCustomMessageIsTranslated(): void
    {
        self::bootKernel();
        $translator = static::getContainer()->get('translator');
        self::assertInstanceOf(TranslatorBagInterface::class, $translator);

        $messages = [];
        foreach (self::dtoClasses() as $class) {
            foreach ($this->metadata($class)->getConstrainedProperties() as $property) {
                foreach ($this->metadata($class)->getPropertyMetadata($property) as $propertyMetadata) {
                    foreach ($propertyMetadata->getConstraints() as $constraint) {
                        foreach (self::messages($constraint) as $message) {
                            $messages[$message] = $class.'::$'.$property;
                        }
                    }
                }
            }
        }
        // Messages built in callbacks, and the fixed messages of business rules.
        foreach (array_keys(Yaml::parseFile(self::projectDir().'/translations/validators.fr.yaml')) as $message) {
            $messages[$message] = 'translations/validators.fr.yaml';
        }

        self::assertNotEmpty($messages);
        foreach (self::LOCALES as $locale) {
            $catalogue = $translator->getCatalogue($locale);
            foreach ($messages as $message => $source) {
                self::assertTrue($catalogue->has($message, 'validators'), \sprintf('"%s" (%s) has no %s translation.', $message, $source, $locale));
            }
        }
    }

    /**
     * @param class-string $class
     */
    private function assertConstrained(string $class): void
    {
        $metadata = $this->metadata($class);
        $reflection = new \ReflectionClass($class);
        $properties = $reflection->getProperties(\ReflectionProperty::IS_PUBLIC);
        self::assertNotEmpty($properties, $class.' has no public property.');

        foreach ($properties as $property) {
            $name = $property->getName();
            $constraints = [];
            $cascaded = false;
            foreach ($metadata->getPropertyMetadata($name) as $propertyMetadata) {
                array_push($constraints, ...$propertyMetadata->getConstraints());
                // Valid is not kept as a constraint but as the cascading strategy.
                $cascaded = $cascaded || $propertyMetadata->getCascadingStrategy() === CascadingStrategy::CASCADE;
            }
            self::assertTrue($constraints !== [] || $cascaded, \sprintf('%s::$%s has no validation constraint.', $class, $name));

            $type = $property->getType();
            $nested = $type instanceof \ReflectionNamedType && !$type->isBuiltin() && str_starts_with($type->getName(), 'App\\') && !enum_exists($type->getName());
            if ($nested) {
                self::assertTrue($cascaded, \sprintf('%s::$%s embeds an input: it needs #[Assert\Valid].', $class, $name));
                /** @var class-string $nestedClass */
                $nestedClass = $type->getName();
                $this->assertConstrained($nestedClass);
            }
        }
    }

    /**
     * @param class-string $class
     */
    private function metadata(string $class): ClassMetadata
    {
        $metadata = static::getContainer()->get(ValidatorInterface::class)->getMetadataFor($class);
        self::assertInstanceOf(ClassMetadata::class, $metadata);

        return $metadata;
    }

    /**
     * @return list<string>
     */
    private static function messages(Constraint $constraint): array
    {
        if ($constraint instanceof Compound) {
            return array_merge(...array_map(self::messages(...), $constraint->constraints), ...[[]]);
        }
        $messages = [];
        foreach (get_object_vars($constraint) as $property => $value) {
            if (\is_string($value) && str_ends_with(strtolower($property), 'message') && $value !== '') {
                $messages[] = $value;
            }
        }

        return $messages;
    }

    /**
     * Every input DTO of the code, used by an operation or not.
     *
     * @return list<class-string>
     */
    private static function dtoClasses(): array
    {
        $classes = [];
        foreach ((new Finder())->files()->in(self::projectDir().'/src')->path('#Infrastructure/Api/Dto/#')->name('*Input.php') as $file) {
            $class = 'App\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
            self::assertTrue(class_exists($class), $class);
            $classes[] = $class;
        }
        self::assertNotEmpty($classes);

        return $classes;
    }

    private static function projectDir(): string
    {
        return \dirname(__DIR__, 2);
    }
}
