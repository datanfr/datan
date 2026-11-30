<?php

namespace App\Controller\Admin;

use App\Command\ExportTablesCommand;
use App\Entity\JetonExport;
use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Émission et révocation des jetons d'accès à l'export CSV des tables
 * (`/export/tables`) — l'équivalent de l'écran `admin/api-keys` du site
 * d'origine, réservé comme lui aux administrateurs.
 *
 * Le jeton en clair n'existe que dans la réponse à sa création : il n'est ni
 * en base, ni en session (un message flash l'y aurait déposé), ni dans une
 * adresse. D'où un rendu direct, sans redirection, et `no-store`.
 */
#[Route('/admin/jetons-export')]
#[IsGranted(Utilisateur::ROLE_ADMIN)]
class JetonExportController extends AbstractController
{
    private const LONGUEUR_LIBELLE = 100;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        #[Autowire('%kernel.project_dir%')] private readonly string $racineProjet,
    ) {
    }

    #[Route('', name: 'admin_jeton_export_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->liste();
    }

    #[Route('/creer', name: 'admin_jeton_export_creer', methods: ['POST'])]
    public function creer(Request $requete): Response
    {
        if (!$this->isCsrfTokenValid('creer_jeton_export', (string) $requete->request->get('_token'))) {
            $this->addFlash('erreur', 'Jeton de sécurité invalide, aucun jeton émis.');

            return $this->redirectToRoute('admin_jeton_export_index');
        }

        $libelle = trim((string) $requete->request->get('libelle'));
        if ($libelle === '' || mb_strlen($libelle) > self::LONGUEUR_LIBELLE) {
            $this->addFlash('erreur', sprintf('Le libellé est obligatoire (%d caractères au plus) : il dit à qui sert le jeton.', self::LONGUEUR_LIBELLE));

            return $this->redirectToRoute('admin_jeton_export_index');
        }

        $utilisateur = $this->getUser();
        [$jeton, $clair] = JetonExport::emettre($libelle, $utilisateur instanceof Utilisateur ? $utilisateur : null);
        $this->entityManager->persist($jeton);
        $this->entityManager->flush();

        $reponse = $this->liste(['jeton_cree' => $clair, 'jeton_cree_libelle' => $libelle]);
        $reponse->headers->set('Cache-Control', 'no-store');

        return $reponse;
    }

    #[Route('/{id}/revoquer', name: 'admin_jeton_export_revoquer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function revoquer(JetonExport $jeton, Request $requete): Response
    {
        if (!$this->isCsrfTokenValid('revoquer_jeton_export_' . $jeton->getId(), (string) $requete->request->get('_token'))) {
            $this->addFlash('erreur', 'Jeton de sécurité invalide, rien n\'a été révoqué.');
        } elseif ($jeton->estRevoque()) {
            $this->addFlash('erreur', 'Ce jeton était déjà révoqué.');
        } else {
            $jeton->revoquer();
            $this->entityManager->flush();
            $this->addFlash('succes', sprintf('Jeton « %s » révoqué : il est refusé dès maintenant.', $jeton->getLibelle()));
        }

        return $this->redirectToRoute('admin_jeton_export_index');
    }

    /**
     * @param array<string, mixed> $parametres
     */
    private function liste(array $parametres = []): Response
    {
        $manifeste = @file_get_contents($this->racineProjet . '/' . ExportTablesCommand::DOSSIER . '/' . ExportTablesCommand::MANIFESTE);

        return $this->render('admin/jeton_export/index.html.twig', $parametres + [
            'jetons' => $this->entityManager->getRepository(JetonExport::class)->findBy([], ['revoqueLe' => 'ASC', 'creeLe' => 'DESC']),
            'manifeste' => $manifeste === false ? null : json_decode($manifeste, true),
        ]);
    }
}
