<?php

namespace App\Identity\Domain\Entity;

use App\Booking\Domain\Entity\Reservation;
use App\Identity\Infrastructure\Doctrine\Repository\CustomerRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity(repositoryClass: CustomerRepository::class)]
#[ORM\UniqueConstraint(name: 'UNIQ_CUSTOMER_EMAIL', fields: ['email'])]
#[ORM\HasLifecycleCallbacks]
class Customer implements UserInterface, PasswordAuthenticatedUserInterface
{
    public const ANONYMIZED_NAME = 'Anonymized';

    /** Languages of the transactional emails (#90). */
    public const LOCALES = ['fr', 'en', 'de', 'it'];
    public const DEFAULT_LOCALE = 'fr';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private ?string $email = null;

    /**
     * New address asked for by the customer and not confirmed yet (#65, #78).
     * It replaces the email only once the customer opens the link sent to it,
     * so the login identifier never points to an address nobody controls.
     */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $pendingEmail = null;

    /**
     * Optional phone number in international E.164 format (+33612345678, #78).
     */
    #[ORM\Column(length: 16, nullable: true)]
    private ?string $phone = null;

    /**
     * @var list<string>
     */
    #[ORM\Column]
    private array $roles = [];

    #[ORM\Column(length: 255)]
    private ?string $password = null;

    #[ORM\Column(length: 255)]
    private ?string $firstname = null;

    #[ORM\Column(length: 255)]
    private ?string $lastname = null;

    /**
     * Optional (#60): the service does not need it and a declared date proves
     * nothing, so it is not collected by default (GDPR data minimisation).
     */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $birthDate = null;

    /**
     * Set when the customer proves they own the email address (verification
     * link or password reset). An unverified account cannot log in (#62).
     */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $emailVerifiedAt = null;

    /**
     * Preferred language of the emails sent to the customer (#90).
     */
    #[ORM\Column(length: 5, options: ['default' => self::DEFAULT_LOCALE])]
    private string $locale = self::DEFAULT_LOCALE;

    /**
     * Bumped when the password changes: JWTs carry the version they were
     * issued for and are rejected once it changes (#63, #64).
     */
    #[ORM\Column(options: ['default' => 1])]
    private int $sessionVersion = 1;

    /**
     * @var Collection<int, Address>
     */
    #[ORM\OneToMany(targetEntity: Address::class, mappedBy: 'customer', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $addresses;

    /**
     * @var Collection<int, Reservation>
     */
    #[ORM\OneToMany(targetEntity: Reservation::class, mappedBy: 'customer')]
    private Collection $reservations;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $updatedAt = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $isDeleted = false;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $deletedAt = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $stripeCustomerId = null;

    /**
     * Set when the personal data has been erased (account deletion or purge).
     */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $anonymizedAt = null;

    public function __construct()
    {
        $this->reservations = new ArrayCollection();
        $this->addresses = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = self::normalizeEmail($email);

        return $this;
    }

    /**
     * Emails are stored trimmed and lowercased: they are the login identifier.
     */
    public static function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    public function getPendingEmail(): ?string
    {
        return $this->pendingEmail;
    }

    /**
     * Records the new address to confirm. The current email stays the login
     * identifier until confirmEmailChange().
     */
    public function requestEmailChange(string $email): static
    {
        $this->pendingEmail = self::normalizeEmail($email);

        return $this;
    }

    public function cancelEmailChange(): static
    {
        $this->pendingEmail = null;

        return $this;
    }

    /**
     * Applies the pending address, proved by the link sent to it.
     *
     * @return string the previous address
     */
    public function confirmEmailChange(\DateTimeImmutable $at): string
    {
        if ($this->pendingEmail === null) {
            throw new \LogicException('No email change to confirm.');
        }

        $previous = (string) $this->email;
        $this->email = $this->pendingEmail;
        $this->pendingEmail = null;
        $this->markEmailVerified($at);

        return $previous;
    }

    /**
     * Email change made for the customer by the back office (support case:
     * the customer lost their mailbox). The new address is not proved yet: the
     * account cannot log in until it is confirmed with a verification link.
     */
    public function replaceEmailUnverified(string $email): static
    {
        $this->email = self::normalizeEmail($email);
        $this->pendingEmail = null;
        $this->emailVerifiedAt = null;

        return $this;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    /**
     * Stored in E.164 format. An empty value removes the number.
     */
    public function setPhone(?string $phone): static
    {
        $phone = $phone === null ? '' : self::normalizePhone($phone);
        if ($phone !== '' && !self::isValidPhone($phone)) {
            throw new \InvalidArgumentException(sprintf('Invalid phone number "%s": expected the international format, e.g. +33612345678.', $phone));
        }
        $this->phone = $phone === '' ? null : $phone;

        return $this;
    }

    /**
     * Removes the usual separators (spaces, dots, dashes, parentheses) and
     * turns the 00 international prefix into +.
     */
    public static function normalizePhone(string $phone): string
    {
        $phone = (string) preg_replace('/[\s.\-()]/', '', $phone);

        return str_starts_with($phone, '00') ? '+'.substr($phone, 2) : $phone;
    }

    /**
     * E.164: a + then the country code and the number, 8 to 15 digits.
     */
    public static function isValidPhone(string $normalizedPhone): bool
    {
        return preg_match('/^\+[1-9]\d{7,14}$/', $normalizedPhone) === 1;
    }

    public function getUserIdentifier(): string
    {
        return (string) $this->email;
    }

    public function getRoles(): array
    {
        $roles = $this->roles;
        $roles[] = 'ROLE_CUSTOMER';

        return array_unique($roles);
    }

    /**
     * @param list<string> $roles
     */
    public function setRoles(array $roles): static
    {
        $this->roles = $roles;

        return $this;
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    public function eraseCredentials(): void
    {
    }

    public function getFirstname(): ?string
    {
        return $this->firstname;
    }

    public function setFirstname(string $firstname): static
    {
        $this->firstname = $firstname;

        return $this;
    }

    public function getLastname(): ?string
    {
        return $this->lastname;
    }

    public function setLastname(string $lastname): static
    {
        $this->lastname = $lastname;

        return $this;
    }

    public function getBirthDate(): ?\DateTimeImmutable
    {
        return $this->birthDate;
    }

    public function setBirthDate(?\DateTimeImmutable $birthDate): static
    {
        $this->birthDate = $birthDate;

        return $this;
    }

    public function getEmailVerifiedAt(): ?\DateTimeImmutable
    {
        return $this->emailVerifiedAt;
    }

    public function isEmailVerified(): bool
    {
        return $this->emailVerifiedAt !== null;
    }

    public function markEmailVerified(\DateTimeImmutable $at): static
    {
        $this->emailVerifiedAt ??= $at;

        return $this;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    public function setLocale(string $locale): static
    {
        if (!\in_array($locale, self::LOCALES, true)) {
            throw new \InvalidArgumentException(sprintf('Unsupported locale "%s".', $locale));
        }
        $this->locale = $locale;

        return $this;
    }

    public function getSessionVersion(): int
    {
        return $this->sessionVersion;
    }

    /**
     * Invalidates every JWT issued so far for this account.
     */
    public function revokeSessions(): static
    {
        ++$this->sessionVersion;

        return $this;
    }

    /**
     * @return Collection<int, Address>
     */
    public function getAddresses(): Collection
    {
        return $this->addresses;
    }

    public function addAddress(Address $address): static
    {
        if (!$this->addresses->contains($address)) {
            $this->addresses->add($address);
            $address->setCustomer($this);
        }

        return $this;
    }

    public function removeAddress(Address $address): static
    {
        if ($this->addresses->removeElement($address)) {
            if ($address->getCustomer() === $this) {
                $address->setCustomer(null);
            }
        }

        return $this;
    }

    public function getPrimaryAddress(): ?Address
    {
        return $this->addresses->first() ?: null;
    }

    public function setAddress(?Address $address): static
    {
        $this->addresses->clear();

        if ($address !== null) {
            $this->addAddress($address);
        }

        return $this;
    }

    /**
     * @return Collection<int, Reservation>
     */
    public function getReservations(): Collection
    {
        return $this->reservations;
    }

    public function addReservation(Reservation $reservation): static
    {
        if (!$this->reservations->contains($reservation)) {
            $this->reservations->add($reservation);
            $reservation->setCustomer($this);
        }

        return $this;
    }

    public function removeReservation(Reservation $reservation): static
    {
        $this->reservations->removeElement($reservation);

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(\DateTimeImmutable $updatedAt): static
    {
        $this->updatedAt = $updatedAt;

        return $this;
    }

    public function isDeleted(): bool
    {
        return $this->isDeleted;
    }

    public function setIsDeleted(bool $isDeleted): static
    {
        $this->isDeleted = $isDeleted;

        if ($isDeleted && $this->deletedAt === null) {
            $this->deletedAt = new \DateTimeImmutable();
        }

        if (!$isDeleted) {
            $this->deletedAt = null;
        }

        return $this;
    }

    public function getDeletedAt(): ?\DateTimeImmutable
    {
        return $this->deletedAt;
    }

    public function setDeletedAt(?\DateTimeImmutable $deletedAt): static
    {
        $this->deletedAt = $deletedAt;

        return $this;
    }

    public function softDelete(): static
    {
        $this->isDeleted = true;
        $this->deletedAt = new \DateTimeImmutable();

        return $this;
    }

    public function restore(): static
    {
        $this->isDeleted = false;
        $this->deletedAt = null;

        return $this;
    }

    public function getStripeCustomerId(): ?string
    {
        return $this->stripeCustomerId;
    }

    public function setStripeCustomerId(?string $stripeCustomerId): static
    {
        $this->stripeCustomerId = $stripeCustomerId;

        return $this;
    }

    public function getAnonymizedAt(): ?\DateTimeImmutable
    {
        return $this->anonymizedAt;
    }

    public function isAnonymized(): bool
    {
        return $this->anonymizedAt !== null;
    }

    /**
     * Erases the personal data and disables the account for good. The row is
     * kept so the reservations and payments it is linked to (accounting
     * records) stay consistent, but nothing in it identifies a person anymore.
     *
     * The columns that cannot be null receive neutral placeholders; the email
     * stays unique and uses the reserved .invalid domain, so it can never
     * receive mail nor collide with a real account.
     */
    public function anonymize(\DateTimeImmutable $now): void
    {
        $this->email = sprintf('anonymized-%s@anonymized.invalid', $this->id ?? bin2hex(random_bytes(8)));
        $this->firstname = self::ANONYMIZED_NAME;
        $this->lastname = self::ANONYMIZED_NAME;
        $this->birthDate = null;
        $this->pendingEmail = null;
        $this->phone = null;
        // Not a hash any password hasher produces: no password can match it.
        $this->password = '!anonymized:'.bin2hex(random_bytes(16));
        $this->roles = [];
        $this->stripeCustomerId = null;
        $this->revokeSessions();
        $this->addresses->clear();
        $this->isDeleted = true;
        $this->deletedAt ??= $now;
        $this->anonymizedAt = $now;
    }

    #[ORM\PrePersist]
    public function onPrePersist(): void
    {
        $now = new \DateTimeImmutable();
        $this->createdAt ??= $now;
        $this->updatedAt = $now;
    }

    #[ORM\PreUpdate]
    public function onPreUpdate(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
