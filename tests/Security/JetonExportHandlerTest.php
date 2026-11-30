<?php

namespace App\Tests\Security;

use App\Entity\JetonExport;
use App\Security\JetonExportHandler;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;

final class JetonExportHandlerTest extends TestCase
{
    public function testUnJetonValableNeDonneQueLeRoleDExport(): void
    {
        [, $clair] = JetonExport::emettre('essai', null);

        $connexion = $this->createMock(Connection::class);
        $connexion->expects(self::once())
            ->method('fetchOne')
            ->with(self::stringContains('revoque_le IS NULL'), [hash('sha256', $clair)])
            ->willReturn(7);
        $connexion->expects(self::once())->method('executeStatement');

        $badge = (new JetonExportHandler($connexion))->getUserBadgeFrom($clair);

        self::assertSame('jeton-export-7', $badge->getUserIdentifier());
        self::assertSame([JetonExportHandler::ROLE], $badge->getUser()->getRoles());
    }

    public function testUnJetonInconnuOuRevoqueEstRefuse(): void
    {
        $connexion = $this->createMock(Connection::class);
        $connexion->method('fetchOne')->willReturn(false);
        $connexion->expects(self::never())->method('executeStatement');

        $this->expectException(BadCredentialsException::class);
        (new JetonExportHandler($connexion))->getUserBadgeFrom('inconnu');
    }

    public function testLaBaseNeGardeQueLEmpreinteEtLePrefixe(): void
    {
        [$jeton, $clair] = JetonExport::emettre('essai', null);

        self::assertMatchesRegularExpression('/^[0-9a-f]{48}$/', $clair);
        self::assertSame(substr($clair, 0, JetonExport::LONGUEUR_PREFIXE), $jeton->getPrefixe());
        self::assertFalse($jeton->estRevoque());
    }
}
