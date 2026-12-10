<?php

namespace App\Shared\Infrastructure\Serializer;

use App\Shared\Domain\Time\InvalidDateTime;
use App\Shared\Domain\Time\Utc;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Dates of the API (#85), in place of the DateTimeNormalizer of Symfony
 * (higher priority).
 *
 * - Output: every date and time is returned in UTC, ISO 8601 with its
 *   offset: 2026-03-29T01:00:00+00:00.
 * - Input: an ISO 8601 date and time with an offset (Z or ±hh:mm) only, then
 *   converted to UTC. A date without an offset ("2026-03-29T10:00:00") is
 *   refused (400) instead of being read in the time zone of the server.
 *
 * A property that declares its own format (#[Context([DateTimeNormalizer::FORMAT_KEY => '!Y-m-d'])],
 * calendar dates such as a birth date) keeps the behaviour of Symfony, in UTC.
 */
final class UtcDateTimeNormalizer implements NormalizerInterface, DenormalizerInterface
{
    private readonly DateTimeNormalizer $formatted;

    public function __construct()
    {
        $this->formatted = new DateTimeNormalizer([DateTimeNormalizer::TIMEZONE_KEY => 'UTC']);
    }

    public function getSupportedTypes(?string $format): array
    {
        return [
            \DateTimeInterface::class => true,
            \DateTimeImmutable::class => true,
            \DateTime::class => true,
        ];
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof \DateTimeInterface;
    }

    public function normalize(mixed $data, ?string $format = null, array $context = []): string
    {
        if (!$data instanceof \DateTimeInterface) {
            throw new \InvalidArgumentException('A date is expected.');
        }

        if (isset($context[DateTimeNormalizer::FORMAT_KEY]) && \is_string($context[DateTimeNormalizer::FORMAT_KEY])) {
            // "!" (reset the fields when parsing) has no meaning in an output format.
            $context[DateTimeNormalizer::FORMAT_KEY] = ltrim($context[DateTimeNormalizer::FORMAT_KEY], '!');

            return (string) $this->formatted->normalize($data, $format, $context);
        }

        return Utc::format($data);
    }

    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        return is_a($type, \DateTimeInterface::class, true);
    }

    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): \DateTimeInterface
    {
        if (isset($context[DateTimeNormalizer::FORMAT_KEY])) {
            return $this->formatted->denormalize($data, $type, $format, $context);
        }

        $path = $context['deserialization_path'] ?? null;
        if (!\is_string($data) || trim($data) === '') {
            throw NotNormalizableValueException::createForUnexpectedDataType(sprintf('An ISO 8601 date and time with an offset is expected, e.g. %s.', Utc::EXAMPLE), $data, ['string'], $path, true);
        }

        try {
            $dateTime = Utc::parse($data);
        } catch (InvalidDateTime $e) {
            // No expected type: the value is a string, only its format is wrong. API
            // Platform then keeps this message in the violation of the field (#84).
            throw NotNormalizableValueException::createForUnexpectedDataType(($path ?? 'The date').' '.$e->getMessage(), $data, [], $path, true, 0, $e);
        }

        return $type === \DateTime::class ? \DateTime::createFromImmutable($dateTime) : $dateTime;
    }
}
