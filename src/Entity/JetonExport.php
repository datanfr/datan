<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Jeton d'accès à l'image CSV des tables (`/export/tables`,
 * {@see \App\Controller\ExportTablesController}).
 *
 * Successeur des clés API du site d'origine (table `api_keys`, écran
 * `admin/api-keys`), dont il reprend le principe : le jeton en clair n'est
 * montré qu'une fois, à sa création, et la base n'en garde que l'empreinte
 * SHA-256 et les huit premiers caractères, de quoi le reconnaître dans la liste
 * sans pouvoir le reconstituer. Une fuite de la base ne livre donc aucun jeton
 * utilisable. Un SHA-256 sans sel suffit : le jeton est tiré au hasard sur
 * 192 bits, il n'y a pas de dictionnaire à lui opposer.
 *
 * Un jeton par personne ou par usage, plutôt qu'un seul partagé : chacun se
 * révoque sans couper les autres, et `dernierUsageLe` dit lequel sert encore.
 */
#[ORM\Entity]
#[ORM\Table(name: 'jeton_export')]
#[ORM\UniqueConstraint(name: 'uniq_jeton_export_empreinte', columns: ['empreinte'])]
class JetonExport
{
    /** Longueur du préfixe affiché dans la liste, comme les `key_prefix` du legacy. */
    public const LONGUEUR_PREFIXE = 8;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** À qui ou à quoi sert le jeton (« Awenig — portable »). */
    #[ORM\Column(length: 100)]
    private string $libelle;

    #[ORM\Column(length: self::LONGUEUR_PREFIXE)]
    private string $prefixe;

    /** SHA-256 du jeton, en hexadécimal. */
    #[ORM\Column(length: 64, options: ['fixed' => true])]
    private string $empreinte;

    /** L'administrateur qui l'a émis ; son compte supprimé, le jeton reste. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Utilisateur $creePar;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $creeLe;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $dernierUsageLe = null;

    /** Un jeton révoqué reste listé, pour savoir qui a eu accès et jusqu'à quand. */
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $revoqueLe = null;

    private function __construct(string $libelle, string $jeton, ?Utilisateur $creePar)
    {
        $this->libelle = $libelle;
        $this->prefixe = substr($jeton, 0, self::LONGUEUR_PREFIXE);
        $this->empreinte = self::empreinte($jeton);
        $this->creePar = $creePar;
        $this->creeLe = new \DateTimeImmutable();
    }

    /**
     * Tire un jeton neuf. Le second élément est le jeton en clair : à montrer
     * une fois, jamais à enregistrer.
     *
     * @return array{0: self, 1: string}
     */
    public static function emettre(string $libelle, ?Utilisateur $creePar): array
    {
        $jeton = bin2hex(random_bytes(24));

        return [new self($libelle, $jeton, $creePar), $jeton];
    }

    public static function empreinte(#[\SensitiveParameter] string $jeton): string
    {
        return hash('sha256', $jeton);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLibelle(): string
    {
        return $this->libelle;
    }

    public function getPrefixe(): string
    {
        return $this->prefixe;
    }

    public function getCreePar(): ?Utilisateur
    {
        return $this->creePar;
    }

    public function getCreeLe(): \DateTimeImmutable
    {
        return $this->creeLe;
    }

    public function getDernierUsageLe(): ?\DateTimeImmutable
    {
        return $this->dernierUsageLe;
    }

    public function getRevoqueLe(): ?\DateTimeImmutable
    {
        return $this->revoqueLe;
    }

    public function estRevoque(): bool
    {
        return $this->revoqueLe !== null;
    }

    public function revoquer(): void
    {
        $this->revoqueLe ??= new \DateTimeImmutable();
    }
}
