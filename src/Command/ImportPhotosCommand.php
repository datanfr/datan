<?php

namespace App\Command;

use App\Legislature;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Récupère les portraits carrés de l'Assemblée qui ne sont pas encore publiés,
 * les convertit en WebP et les rend accessibles sous `public/`.
 */
#[AsCommand(
    name: 'app:import:photos',
    description: 'Télécharge et publie les portraits carrés des députés en WebP.',
)]
class ImportPhotosCommand extends Command
{
    /** Où les portraits WebP sont publiés, sous `public/`. */
    public const DOSSIER_PUBLIC = 'assets/imgs/deputes_webp';

    private const SOURCE = 'https://www.assemblee-nationale.fr/dyn/static/tribun/%d/photos/carre/%s.jpg';
    private const QUALITE_WEBP = 82;

    public function __construct(
        private readonly Connection $connection,
        private readonly HttpClientInterface $client,
        #[Autowire('%kernel.project_dir%')] private readonly string $racineProjet,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (!\function_exists('imagecreatefromstring') || !\function_exists('imagewebp')) {
            $io->error('GD avec prise en charge JPEG et WebP est nécessaire pour publier les portraits.');

            return Command::FAILURE;
        }

        $destination = $this->racineProjet . '/public/' . self::DOSSIER_PUBLIC;
        if (!is_dir($destination) && !@mkdir($destination, 0o775, true) && !is_dir($destination)) {
            $io->error(sprintf('Impossible de créer « %s ».', $destination));

            return Command::FAILURE;
        }

        $mpIds = $this->connection->fetchFirstColumn(
            'SELECT DISTINCT d.mp_id
             FROM depute d
             JOIN mandat m ON m.depute_id = d.id
             WHERE m.legislature = ? AND m.date_fin IS NULL AND d.mp_id LIKE ?',
            [Legislature::COURANTE, 'PA%'],
        );

        $telechargees = 0;
        $dejaPresentes = 0;
        $sansPhoto = 0;
        $echecs = 0;

        foreach ($mpIds as $mpId) {
            if (!\is_string($mpId) || !preg_match('/^PA([0-9]+)$/D', $mpId, $correspondance)) {
                $io->warning(sprintf('Identifiant de député invalide, ignoré : %s', (string) $mpId));
                ++$echecs;
                continue;
            }

            $identifiant = $correspondance[1];
            $fichier = sprintf('depute_%s_webp.webp', $identifiant);
            $cible = $destination . '/' . $fichier;

            if (is_file($cible) && (filesize($cible) ?: 0) > 0) {
                ++$dejaPresentes;
                continue;
            }

            try {
                $reponse = $this->client->request(
                    'GET',
                    sprintf(self::SOURCE, Legislature::COURANTE, $identifiant),
                    ['timeout' => 20],
                );
                $statut = $reponse->getStatusCode();

                if ($statut === 404) {
                    ++$sansPhoto;
                    continue;
                }

                if ($statut !== 200) {
                    $io->warning(sprintf('Téléchargement de la photo de %s : réponse HTTP %d.', $mpId, $statut));
                    ++$echecs;
                    continue;
                }

                $contenu = $reponse->getContent(false);
            } catch (TransportExceptionInterface $exception) {
                $io->warning(sprintf('Téléchargement de la photo de %s impossible : %s', $mpId, $exception->getMessage()));
                ++$echecs;
                continue;
            }

            $image = @imagecreatefromstring($contenu);
            if ($image === false) {
                $io->warning(sprintf('La réponse de l’Assemblée pour %s n’est pas une image décodable.', $mpId));
                ++$echecs;
                continue;
            }

            $temporaire = tempnam($destination, '.photo-');
            if ($temporaire === false) {
                $io->warning(sprintf('Impossible de créer un fichier temporaire pour %s.', $mpId));
                ++$echecs;
                continue;
            }

            // Pas d'imagedestroy() : sans effet depuis PHP 8.0, déprécié en 8.5 ;
            // l'image est libérée avec la variable.
            $convertie = @imagewebp($image, $temporaire, self::QUALITE_WEBP);

            if (!$convertie || !@chmod($temporaire, 0o644) || !@rename($temporaire, $cible)) {
                @unlink($temporaire);
                $io->warning(sprintf('Conversion ou publication WebP impossible pour %s.', $mpId));
                ++$echecs;
                continue;
            }

            ++$telechargees;
        }

        $io->text(sprintf(
            '%d WebP créés, %d déjà présents, %d députés sans photo à la source, %d erreurs.',
            $telechargees,
            $dejaPresentes,
            $sansPhoto,
            $echecs,
        ));

        return $echecs === 0 ? Command::SUCCESS : Command::FAILURE;
    }
}
