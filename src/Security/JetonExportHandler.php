<?php

namespace App\Security;

use App\Entity\JetonExport;
use Doctrine\DBAL\Connection;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

/**
 * Reconnaît le jeton porté par `Authorization: Bearer …` sur `/export/`
 * (pare-feu `export` de `security.yaml`).
 *
 * Le porteur n'est pas un compte du site : il reçoit un utilisateur de passage
 * qui n'a que {@see self::ROLE}. Un jeton ne donne donc accès qu'aux fichiers
 * d'export, jamais à la rédaction, même émis par un administrateur.
 */
final class JetonExportHandler implements AccessTokenHandlerInterface
{
    public const ROLE = 'ROLE_EXPORT_TABLES';

    public function __construct(private readonly Connection $connection)
    {
    }

    public function getUserBadgeFrom(#[\SensitiveParameter] string $accessToken): UserBadge
    {
        $id = $this->connection->fetchOne(
            'SELECT id FROM jeton_export WHERE empreinte = ? AND revoque_le IS NULL',
            [JetonExport::empreinte($accessToken)],
        );

        if ($id === false) {
            throw new BadCredentialsException('Jeton inconnu ou révoqué.');
        }

        // Quelques téléchargements par jour : une écriture à chacun ne coûte
        // rien, et dit dans l'administration quel jeton sert encore.
        $this->connection->executeStatement('UPDATE jeton_export SET dernier_usage_le = NOW() WHERE id = ?', [$id]);

        $identifiant = 'jeton-export-' . $id;

        return new UserBadge($identifiant, static fn () => new InMemoryUser($identifiant, null, [self::ROLE]));
    }
}
