<?php

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use App\State\TableCatalogueProvider;
use Symfony\Component\Serializer\Attribute\Groups;

#[ApiResource(
    shortName: 'Table',
    description: 'Récupération des données brutes de la base de données Datan',
    operations: [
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
