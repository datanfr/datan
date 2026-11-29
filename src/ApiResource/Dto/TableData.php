<?php

namespace App\ApiResource\Dto;

use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Serializer\Attribute\Groups;

class TableData
{
    /**
     * @param list<string> $fields
     * @param list<string> $selectedFields
     * @param array{page: int, per_page: int, total: int, total_pages: float|int} $pagination
     * @param array{field: string, order: string} $sort
     * @param list<array<string, mixed>> $data
     */
    public function __construct(
        #[Groups(['table:data:read'])]
        public string $table,

        /** @var list<string> */
        #[Groups(['table:data:read'])]
        public array $fields,

        /** @var list<string> */
        #[Groups(['table:data:read'])]
        #[SerializedName('selected_fields')]
        public array $selectedFields,

        /** @var array{page: int, per_page: int, total: int, total_pages: float|int} */
        #[Groups(['table:data:read'])]
        public array $pagination,

        /** @var array{field: string, order: string} */
        #[Groups(['table:data:read'])]
        public array $sort,

        #[Groups(['table:data:read'])]
        public int $count,

        /** @var list<array<string, mixed>> */
        #[Groups(['table:data:read'])]
        public array $data,

        #[Groups(['table:data:read'])]
        public bool $success = true,
    ) {
    }
}
