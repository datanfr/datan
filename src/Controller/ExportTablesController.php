<?php

namespace App\Controller;

use App\Command\ExportTablesCommand;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Sert l'image CSV des tables écrite par `app:export:tables`.
 *
 * L'accès se règle en amont, au pare-feu `export` de `security.yaml` : un jeton
 * émis dans `/admin/jetons-export`, porté par `Authorization: Bearer …`. Dans
 * l'en-tête et jamais dans l'adresse, qui finirait dans les journaux du
 * serveur et l'historique des postes.
 *
 * **Jamais en cache partagé** : `private`, à rebours de toute page publique.
 * Le reverse proxy ne garde déjà pas une réponse à une requête qui porte
 * `Authorization`, mais une seule copie en magasin servirait les fichiers à
 * quiconque, jeton ou non. L'`ETag` est l'empreinte SHA-256 du manifeste : un
 * script qui la renvoie ne retélécharge qu'un fichier qui a changé.
 */
#[Route('/export/tables')]
final class ExportTablesController extends AbstractController
{
    public function __construct(
        #[Autowire('%kernel.project_dir%')] private readonly string $racineProjet,
    ) {
    }

    #[Route('', name: 'export_tables_manifeste', methods: ['GET', 'HEAD'])]
    public function manifeste(Request $requete): Response
    {
        $chemin = $this->dossier() . '/' . ExportTablesCommand::MANIFESTE;

        return $this->servir($requete, $chemin, 'application/json', null, ResponseHeaderBag::DISPOSITION_INLINE);
    }

    #[Route('/{table}.csv.gz', name: 'export_tables_fichier', requirements: ['table' => '[a-z_]+'], methods: ['GET', 'HEAD'])]
    public function fichier(Request $requete, string $table): Response
    {
        // Le manifeste fait foi : seul ce qu'il décrit se télécharge, et il
        // donne l'empreinte sans relire un fichier de plusieurs dizaines de Mo.
        $description = $this->lireManifeste()['tables'][$table] ?? null;
        if ($description === null) {
            throw new NotFoundHttpException(sprintf('La table « %s » n\'est pas exportée.', $table));
        }

        return $this->servir($requete, $this->dossier() . '/' . $description['fichier'], 'application/gzip', $description['sha256'], ResponseHeaderBag::DISPOSITION_ATTACHMENT);
    }

    private function servir(Request $requete, string $chemin, string $type, ?string $empreinte, string $disposition): Response
    {
        if (!is_file($chemin)) {
            throw new ServiceUnavailableHttpException(null, 'Aucune image des tables n\'a encore été produite (app:export:tables).');
        }

        $reponse = new BinaryFileResponse($chemin, Response::HTTP_OK, ['Content-Type' => $type], false, $disposition);
        $reponse->setPrivate();
        $reponse->setAutoLastModified();
        // Le manifeste, petit, a l'empreinte de son contenu ; un fichier de
        // table, celle que le manifeste a notée en l'écrivant.
        $reponse->setEtag($empreinte ?? hash_file('sha256', $chemin));
        $reponse->isNotModified($requete);

        return $reponse;
    }

    /**
     * @return array{tables?: array<string, array{fichier: string, sha256: string}>}
     */
    private function lireManifeste(): array
    {
        $contenu = @file_get_contents($this->dossier() . '/' . ExportTablesCommand::MANIFESTE);
        if ($contenu === false) {
            throw new ServiceUnavailableHttpException(null, 'Aucune image des tables n\'a encore été produite (app:export:tables).');
        }

        return json_decode($contenu, true, flags: \JSON_THROW_ON_ERROR);
    }

    private function dossier(): string
    {
        return $this->racineProjet . '/' . ExportTablesCommand::DOSSIER;
    }
}
