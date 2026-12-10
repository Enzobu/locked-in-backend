<?php

namespace App\Tests\Unit\Identity\Infrastructure;

use App\Identity\Infrastructure\Api\Dto\Admin\AdminUpdateCustomerInput;
use App\Identity\Infrastructure\Api\Dto\Admin\CreateBackOfficeUserInput;
use App\Identity\Infrastructure\Api\Dto\Admin\UpdateBackOfficeUserInput;
use App\Identity\Infrastructure\Api\Dto\ChangePasswordInput;
use App\Identity\Infrastructure\Api\Dto\RegisterCustomerInput;
use App\Identity\Infrastructure\Api\Dto\ResetPasswordInput;
use App\Identity\Infrastructure\Validator\PasswordPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotCompromisedPassword;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * #84: one password policy for customers and back office users.
 */
final class PasswordPolicyTest extends TestCase
{
    private function validator(): ValidatorInterface
    {
        // The breach check calls an external service: only the length rules run here.
        return Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
    }

    public function testThePolicyBoundsTheLengthAndRefusesBreachedPasswords(): void
    {
        $constraints = (new PasswordPolicy())->constraints;
        $length = array_values(array_filter($constraints, static fn (object $c): bool => $c instanceof Length))[0] ?? self::fail('Length expected.');

        self::assertSame(8, $length->min);
        self::assertSame(4096, $length->max);
        self::assertCount(1, array_filter($constraints, static fn (object $c): bool => $c instanceof NotCompromisedPassword && $c->skipOnError));
    }

    /**
     * @return iterable<string, array{class-string, string}>
     */
    public static function newPasswordFields(): iterable
    {
        yield 'registration' => [RegisterCustomerInput::class, 'password'];
        yield 'reset' => [ResetPasswordInput::class, 'password'];
        yield 'change' => [ChangePasswordInput::class, 'newPassword'];
        yield 'admin, customer' => [AdminUpdateCustomerInput::class, 'password'];
        yield 'admin, new back office user' => [CreateBackOfficeUserInput::class, 'password'];
        yield 'admin, back office user' => [UpdateBackOfficeUserInput::class, 'password'];
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('newPasswordFields')]
    public function testEveryNewPasswordFollowsThePolicy(string $class, string $property): void
    {
        $metadata = $this->validator()->getMetadataFor($class);
        self::assertInstanceOf(\Symfony\Component\Validator\Mapping\ClassMetadata::class, $metadata);

        $policies = [];
        foreach ($metadata->getPropertyMetadata($property) as $propertyMetadata) {
            foreach ($propertyMetadata->getConstraints() as $constraint) {
                if ($constraint instanceof PasswordPolicy) {
                    $policies[] = $constraint;
                }
            }
        }
        self::assertCount(1, $policies, $class.'::$'.$property);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function lengths(): iterable
    {
        yield '7 characters' => [str_repeat('a', 7), false];
        yield '8 characters' => [str_repeat('a', 8), true];
        yield '8 multibyte characters' => [str_repeat('é', 8), true];
        yield '4096 characters' => [str_repeat('a', 4096), true];
        yield '4097 characters' => [str_repeat('a', 4097), false];
    }

    #[DataProvider('lengths')]
    public function testLengthBounds(string $password, bool $valid): void
    {
        $length = new Length(min: PasswordPolicy::MIN_LENGTH, max: PasswordPolicy::MAX_LENGTH);

        self::assertSame($valid, \count($this->validator()->validate($password, $length)) === 0);
    }
}
