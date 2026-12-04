<?php

namespace App\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Écrit chaque jour l'image CSV des tables ouvertes à l'export : un
 * `<table>.csv.gz` par table et un `manifeste.json` qui les décrit, servis par
 * {@see \App\Controller\ExportTablesController} aux seuls porteurs d'un jeton.
 *
 * Remplace l'API `/api/tables` (paginée, en JSON) qui a brièvement porté le
 * même service : pour qui analyse en Python ou en R, une table entière se
 * télécharge d'un coup, et une pagination par `OFFSET` relisait à chaque page
 * toutes les lignes qui la précèdent — la table `vote` en compte 1,5 million.
 * Ici la base est lue une fois par jour, quoi qu'en fassent les scripts.
 *
 * **Une image cohérente.** Toutes les tables sont lues dans une même
 * transaction à instantané (`WITH CONSISTENT SNAPSHOT`) : un vote exporté
 * désigne toujours un scrutin exporté. Les fichiers neufs s'écrivent à côté et
 * ne remplacent les anciens qu'une fois tous réussis : un téléchargement ne
 * tombe jamais sur un fichier entamé, ni sur un mélange de deux jours.
 *
 * **Les tables telles quelles, brouillons compris.** Toutes les lignes, toutes
 * les colonnes : les résumés d'amendement par IA non relus, les décryptages
 * non publiés et les comptes de la rédaction qui les ont écrits sortent aussi.
 * C'est voulu : l'export sert à l'analyse interne, pas à la publication, et
 * n'est ouvert qu'aux jetons qu'un administrateur émet nommément. La règle
 * « rien de généré ne s'affiche au public avant d'avoir été relu » vaut pour
 * le site et pour `/api`, pas ici — un fichier qui en sortirait pour être
 * publié se filtre sur `resume_relu` et `state` avant. Une colonne ajoutée à
 * l'une de ces tables sortira de même sans qu'on y pense.
 */
#[AsCommand(
    name: 'app:export:tables',
    description: 'Écrit l\'image CSV des tables ouvertes à l\'export par jeton (var/exports/tables).',
)]
class ExportTablesCommand extends Command
{
    /** Sous la racine du projet ; partagé entre versions par `bin/deployer.sh`. */
    public const DOSSIER = 'var/exports/tables';

    public const MANIFESTE = 'manifeste.json';

    /** Les tables exportées ; chacune doit avoir une colonne `id`, cf. {@see LOT}. */
    private const TABLES = [
        'amendement',
        'decryptage',
        'depute',
        'dossier',
        'groupe',
        'mandat_organe',
        'organe',
        'scrutin',
        'vote',
        'vote_groupe'
    ];

    /**
     * Lignes lues par requête. On avance par l'`id` (`WHERE id > ?`) et non par
     * `OFFSET`, qui relirait tout ce qui précède ; et par lots, parce que le
     * pilote mysqli met en mémoire tout le résultat d'une requête.
     */
    private const LOT = 20000;

    public function __construct(
        private readonly Connection $connection,
        #[Autowire('%kernel.project_dir%')] private readonly string $racineProjet,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dossier', null, InputOption::VALUE_REQUIRED, 'Écrit ailleurs que dans ' . self::DOSSIER . ' (essai)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('Export CSV des tables');
        $debut = microtime(true);

        $dossier = $input->getOption('dossier') ?? $this->racineProjet . '/' . self::DOSSIER;
        if (!is_dir($dossier) && !@mkdir($dossier, 0o775, true) && !is_dir($dossier)) {
            $io->error(sprintf('Impossible de créer « %s ».', $dossier));

            return Command::FAILURE;
        }

        $suffixe = '.en-cours-' . getmypid();
        $manifeste = [
            'genere_le' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
            'tables' => [],
        ];
        $bilan = [];

        $this->connection->executeStatement('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');

        try {
            foreach (self::TABLES as $table) {
                $colonnes = $this->colonnes($table);
                $fichier = $table . '.csv.gz';
                $temporaire = $dossier . '/.' . $fichier . $suffixe;

                $lignes = $this->ecrire($table, $colonnes, $temporaire);

                $manifeste['tables'][$table] = [
                    'fichier' => $fichier,
                    'lignes' => $lignes,
                    'octets' => filesize($temporaire),
                    'sha256' => hash_file('sha256', $temporaire),
                    'colonnes' => $colonnes,
                ];
                $bilan[] = [$table, number_format($lignes, 0, ',', ' '), sprintf('%.1f Mo', filesize($temporaire) / 1048576)];
            }

            $this->connection->executeStatement('COMMIT');
        } catch (\Throwable $exception) {
            $this->connection->executeStatement('ROLLBACK');
            array_map('unlink', glob($dossier . '/.*' . $suffixe) ?: []);
            $io->error(sprintf('Export interrompu, l\'image précédente reste servie : %s', $exception->getMessage()));

            return Command::FAILURE;
        }

        // Tout est écrit : on substitue les fichiers, le manifeste en dernier,
        // pour qu'il ne décrive jamais que des fichiers déjà en place.
        foreach ($manifeste['tables'] as $description) {
            rename($dossier . '/.' . $description['fichier'] . $suffixe, $dossier . '/' . $description['fichier']);
        }
        $temporaire = $dossier . '/.' . self::MANIFESTE . $suffixe;
        file_put_contents($temporaire, json_encode($manifeste, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR) . "\n");
        rename($temporaire, $dossier . '/' . self::MANIFESTE);

        // Une table retirée de la liste ne doit pas rester téléchargeable.
        foreach (glob($dossier . '/*.csv.gz') ?: [] as $ancien) {
            if (!isset($manifeste['tables'][basename($ancien, '.csv.gz')])) {
                unlink($ancien);
            }
        }

        $io->table(['Table', 'Lignes', 'Fichier'], $bilan);
        $io->success(sprintf('%d tables exportées en %.1f s.', \count($bilan), microtime(true) - $debut));

        return Command::SUCCESS;
    }

    /**
     * Les colonnes de la table, dans l'ordre du schéma.
     *
     * @return list<string>
     */
    private function colonnes(string $table): array
    {
        $colonnes = $this->connection->fetchFirstColumn(
            'SELECT column_name FROM information_schema.columns
             WHERE table_schema = DATABASE() AND table_name = ?
             ORDER BY ordinal_position',
            [$table],
        );

        if (!\in_array('id', $colonnes, true)) {
            throw new \RuntimeException(sprintf('%s : la lecture par lots avance sur la colonne `id`, absente.', $table));
        }

        return $colonnes;
    }

    /**
     * @param list<string> $colonnes
     */
    private function ecrire(string $table, array $colonnes, string $chemin): int
    {
        $flux = fopen('compress.zlib://' . $chemin, 'wb');
        if ($flux === false) {
            throw new \RuntimeException(sprintf('Écriture impossible : %s', $chemin));
        }

        $sql = sprintf(
            'SELECT %s FROM %s WHERE id > ? ORDER BY id LIMIT %d',
            implode(', ', array_map($this->connection->quoteSingleIdentifier(...), $colonnes)),
            $this->connection->quoteSingleIdentifier($table),
            self::LOT,
        );

        // Échappement '' : le `\` n'a pas de sens en CSV (RFC 4180), et la
        // valeur par défaut de PHP produit des lignes que pandas et readr
        // découpent mal dès qu'un texte finit par une barre oblique inverse.
        fputcsv($flux, $colonnes, ',', '"', '');

        $lignes = 0;
        $dernier = 0;
        do {
            $lot = $this->connection->fetchAllAssociative($sql, [$dernier]);
            foreach ($lot as $ligne) {
                fputcsv($flux, $ligne, ',', '"', '');
            }
            $lignes += \count($lot);
            $dernier = $lot === [] ? $dernier : (int) end($lot)['id'];
        } while (\count($lot) === self::LOT);

        if (!fclose($flux)) {
            throw new \RuntimeException(sprintf('Écriture incomplète : %s', $chemin));
        }

        return $lignes;
    }
}
