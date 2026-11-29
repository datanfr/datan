<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\TableDescription;
use Doctrine\DBAL\Connection;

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

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $tables = [];

        foreach (self::TABLES_AUTORISEES as $nom) {
            $colonnes = $this->connection->fetchAllAssociative(
                'SHOW COLUMNS FROM ' . $this->connection->quoteIdentifier($nom),
            );

            $tables[] = new TableDescription(
                $nom,
                array_column($colonnes, 'Field'),
            );
        }

        return $tables;
    }
}
