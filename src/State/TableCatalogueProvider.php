<?php

namespace App\State;

use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Dto\TableData;
use App\ApiResource\TableDescription;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class TableCatalogueProvider implements ProviderInterface
{
    private const TABLES_AUTORISEES = [
        'amendement',
        'depute',
        'dossier',
        'vote',
        'scrutin',
        'organe',
        'mandat_organe',
        'decryptage',
        'groupe',
    ];

    public function __construct(private readonly Connection $connection)
    {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array|TableData
    {
        if ($operation instanceof Get) {
            $nom = $uriVariables['name'] ?? '';
            if (!\in_array($nom, self::TABLES_AUTORISEES, true)) {
                throw new AccessDeniedHttpException('Table not authorized.');
            }

            $request = $context['request'] ?? null;
            if (!$request instanceof Request) {
                throw new \LogicException('The table request is unavailable.');
            }

            return $this->donnees($nom, $request);
        }

        $tables = [];

        foreach (self::TABLES_AUTORISEES as $nom) {
            $tables[] = new TableDescription(
                $nom,
                $this->champs($nom),
            );
        }

        return $tables;
    }

    private function donnees(string $nom, Request $request): TableData
    {
        $champsDisponibles = $this->champs($nom);
        if ($champsDisponibles === []) {
            throw new NotFoundHttpException('Table not found.');
        }

        $parametres = $request->query;
        $champsDemandes = (string) $parametres->get('fields', '');
        $champsSelectionnes = $champsDemandes === ''
            ? $champsDisponibles
            : array_values(array_intersect(
                array_map('trim', explode(',', $champsDemandes)),
                $champsDisponibles,
            ));

        if ($champsSelectionnes === []) {
            throw new BadRequestHttpException(
                'Invalid fields. Available: ' . implode(', ', $champsDisponibles),
            );
        }

        $page = max(1, $parametres->getInt('page', 1));
        $parPage = min(100000, max(1, $parametres->getInt('per_page', 50)));
        $tri = (string) $parametres->get('sort', '');
        if (!\in_array($tri, $champsDisponibles, true)) {
            $tri = $champsDisponibles[0];
        }

        $ordre = strtoupper((string) $parametres->get('order', 'ASC'));
        if (!\in_array($ordre, ['ASC', 'DESC'], true)) {
            $ordre = 'ASC';
        }

        $table = $this->connection->quoteIdentifier($nom);
        $total = (int) $this->connection->fetchOne("SELECT COUNT(*) FROM $table");
        $offset = ($page - 1) * $parPage;
        $colonnes = implode(', ', array_map(
            $this->connection->quoteIdentifier(...),
            $champsSelectionnes,
        ));
        $rows = $this->connection->fetchAllAssociative(
            "SELECT $colonnes FROM $table ORDER BY "
            . $this->connection->quoteIdentifier($tri)
            . " $ordre LIMIT $parPage OFFSET $offset",
        );

        return new TableData(
            $nom,
            $champsDisponibles,
            $champsSelectionnes,
            [
                'page' => $page,
                'per_page' => $parPage,
                'total' => $total,
                'total_pages' => (int) ceil($total / $parPage),
            ],
            ['field' => $tri, 'order' => $ordre],
            count($rows),
            $rows,
        );
    }

    /**
     * @return list<string>
     */
    private function champs(string $nom): array
    {
        $colonnes = $this->connection->fetchAllAssociative(
            'SHOW COLUMNS FROM ' . $this->connection->quoteIdentifier($nom),
        );

        return array_column($colonnes, 'Field');
    }
}
