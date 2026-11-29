<?php

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\QueryParameter;
use App\State\TableCatalogueProvider;
use App\ApiResource\Dto\TableData;
use Symfony\Component\Serializer\Attribute\Groups;

#[ApiResource(
    shortName: 'Table',
    description: 'Récupération des données brutes de la base de données Datan',
    operations: [
        new Get(
            uriTemplate: '/tables/{name}',
            provider: TableCatalogueProvider::class,
            output: TableData::class,
            normalizationContext: ['groups' => ['table:data:read']],
            parameters: [
                'page' => new QueryParameter(
                    schema: ['type' => 'integer', 'minimum' => 1, 'default' => 1],
                    description: 'Numéro de page.',
                ),
                'per_page' => new QueryParameter(
                    schema: ['type' => 'integer', 'minimum' => 1, 'maximum' => 100000, 'default' => 50],
                    description: 'Nombre de lignes par page (maximum : 100 000).',
                ),
                'sort' => new QueryParameter(
                    schema: ['type' => 'string'],
                    description: 'Colonne de tri. Par défaut, la première colonne de la table.',
                ),
                'order' => new QueryParameter(
                    schema: ['type' => 'string', 'enum' => ['ASC', 'DESC'], 'default' => 'ASC'],
                    description: 'Ordre de tri.',
                ),
                'fields' => new QueryParameter(
                    schema: ['type' => 'string'],
                    description: 'Colonnes à retourner, séparées par des virgules.',
                ),
            ],
        ),
        new GetCollection(
            uriTemplate: '/tables',
            provider: TableCatalogueProvider::class,
            paginationEnabled: false,
        ),
    ],
    normalizationContext: ['groups' => ['table:read']],
)]
class TableDescription
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        #[Groups(['table:read'])]
        public string $name = '',

        /** @var list<string> */
        #[Groups(['table:read'])]
        public array $fields = [],
    ) {
    }
}
