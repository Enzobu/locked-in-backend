<?php

namespace App\Catalog\Domain\Entity;

use App\Catalog\Infrastructure\Doctrine\Repository\CompanyRepository;
use App\Identity\Domain\Entity\Address;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: CompanyRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_company_siret', columns: ['siret'])]
#[ORM\UniqueConstraint(name: 'uniq_company_siren', columns: ['siren'])]
#[ORM\HasLifecycleCallbacks]
class Company
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private string $name;

    #[ORM\Column(length: 255)]
    private string $siret;

    #[ORM\Column(length: 255)]
    private string $siren;

    #[ORM\Column(length: 255)]
    private string $ape;

    #[ORM\ManyToOne(cascade: ['persist'])]
    #[ORM\JoinColumn(nullable: false)]
    private Address $address;

    #[ORM\Column(length: 255)]
    private string $juridicForm;

    #[ORM\Column(length: 50)]
    private string $phone;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    /**
     * Only counted (admin API): EXTRA_LAZY counts in SQL without loading the bays.
     *
     * @var Collection<int, LockerBay>
     */
    #[ORM\OneToMany(targetEntity: LockerBay::class, mappedBy: 'company', fetch: 'EXTRA_LAZY')]
    private Collection $lockerBays;

    public function __construct()
    {
        $this->lockerBays = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name ?? null;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getSiret(): ?string
    {
        return $this->siret ?? null;
    }

    public function setSiret(string $siret): static
    {
        $this->siret = $siret;

        return $this;
    }

    public function getSiren(): ?string
    {
        return $this->siren ?? null;
    }

    public function setSiren(string $siren): static
    {
        $this->siren = $siren;

        return $this;
    }

    public function getApe(): ?string
    {
        return $this->ape ?? null;
    }

    public function setApe(string $ape): static
    {
        $this->ape = $ape;

        return $this;
    }

    public function getAddress(): ?Address
    {
        return $this->address ?? null;
    }

    public function setAddress(Address $address): static
    {
        $this->address = $address;

        return $this;
    }

    public function getJuridicForm(): ?string
    {
        return $this->juridicForm ?? null;
    }

    public function setJuridicForm(string $juridicForm): static
    {
        $this->juridicForm = $juridicForm;

        return $this;
    }

    public function getPhone(): ?string
    {
        return $this->phone ?? null;
    }

    public function setPhone(string $phone): static
    {
        $this->phone = $phone;

        return $this;
    }

    /**
     * @return Collection<int, LockerBay>
     */
    public function getLockerBays(): Collection
    {
        return $this->lockerBays;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    #[ORM\PrePersist]
    public function onPrePersist(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    #[ORM\PreUpdate]
    public function onPreUpdate(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
