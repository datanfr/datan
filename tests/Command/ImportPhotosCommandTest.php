<?php

namespace App\Tests\Command;

use App\Command\ImportPhotosCommand;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ImportPhotosCommandTest extends TestCase
{
    private string $racine;

    protected function setUp(): void
    {
        $this->racine = sys_get_temp_dir() . '/datan-photos-' . bin2hex(random_bytes(4));
        mkdir($this->racine . '/public/assets/imgs', 0777, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->racine);
    }

    public function testTelechargeEtConvertitSeulementLesPhotosManquantes(): void
    {
        $jpeg = $this->jpeg();
        $urls = [];
        $client = new MockHttpClient(static function (string $methode, string $url) use (&$urls, $jpeg): MockResponse {
            $urls[] = $url;

            return new MockResponse($jpeg, ['http_code' => 200]);
        });
        $commande = $this->commande(['PA793214'], $client);

        self::assertSame(0, $commande->execute([]));
        self::assertSame([
            'https://www.assemblee-nationale.fr/dyn/static/tribun/17/photos/carre/793214.jpg',
        ], $urls);

        $webp = $this->racine . '/public/' . ImportPhotosCommand::DOSSIER_PUBLIC . '/depute_793214_webp.webp';
        self::assertFileExists($webp);
        self::assertSame(IMAGETYPE_WEBP, getimagesize($webp)[2]);

        $secondClient = new MockHttpClient(static function (): MockResponse {
            self::fail('Une photo WebP existante ne doit pas être téléchargée à nouveau.');
        });
        $secondRun = $this->commande(['PA793214'], $secondClient);
        self::assertSame(0, $secondRun->execute([]));
        self::assertStringContainsString('1 déjà présents', $secondRun->getDisplay());
    }

    public function testUnePhotoAbsenteAlaSourceEstIgnoreeSansEchouer(): void
    {
        $client = new MockHttpClient(static fn (): MockResponse => new MockResponse('', ['http_code' => 404]));
        $tester = $this->commande(['PA793214'], $client);

        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('1 députés sans photo à la source', $tester->getDisplay());
        self::assertFileDoesNotExist($this->racine . '/public/' . ImportPhotosCommand::DOSSIER_PUBLIC . '/depute_793214_webp.webp');
    }

    /**
     * @param list<string> $mpIds
     */
    private function commande(array $mpIds, MockHttpClient $client): CommandTester
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())
            ->method('fetchFirstColumn')
            ->willReturn($mpIds);

        return new CommandTester(new ImportPhotosCommand($connection, $client, $this->racine));
    }

    private function jpeg(): string
    {
        $image = imagecreatetruecolor(2, 2);
        ob_start();
        imagejpeg($image);
        $contenu = (string) ob_get_clean();
        imagedestroy($image);

        return $contenu;
    }
}
