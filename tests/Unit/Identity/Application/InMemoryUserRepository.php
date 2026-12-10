<?php

namespace App\Tests\Unit\Identity\Application;

use App\Identity\Domain\Entity\User;
use App\Identity\Domain\Repository\UserRepositoryInterface;

final class InMemoryUserRepository implements UserRepositoryInterface
{
    /** @var list<User> */
    public array $users = [];

    public int $saveCount = 0;

    public function findOneByEmail(string $email): ?User
    {
        foreach ($this->users as $user) {
            if ($user->getEmail() === strtolower(trim($email))) {
                return $user;
            }
        }

        return null;
    }

    public function save(User $user): void
    {
        ++$this->saveCount;
        if (!\in_array($user, $this->users, true)) {
            $this->users[] = $user;
        }
    }
}
