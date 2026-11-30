<?php

namespace App\Api;

use ApiPlatform\Metadata\Exception\InvalidArgumentException;
use ApiPlatform\Metadata\IriConverterInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Parameter;
use ApiPlatform\State\ParameterNotFound;
use ApiPlatform\State\ParameterProviderInterface;

/**
 * Laisse filtrer une relation de l'API par identifiant **ou** par IRI :
 * `/api/votes?depute=10` comme `/api/votes?depute=/api/deputes/10`.
 *
 * C'est ce qu'acceptait le `SearchFilter` de `#[ApiFilter]`, déprécié depuis
 * API Platform 4.4. Son remplaçant pour les relations, `IriFilter`, n'accepte
 * plus que l'IRI : un identifiant nu y devient une liste vide, et la réponse
 * — 200, zéro résultat — ne dit pas qu'elle a ignoré le filtre. Une
 * réutilisation qui filtrait par identifiant se serait vidée sans un message.
 *
 * Posé en `provider:` d'un `QueryParameter` à `ExactFilter`, qui compare la
 * relation à un identifiant comme à une entité : seules les IRI sont donc
 * converties ici. Celle qui ne désigne rien reste telle quelle et ne trouve
 * rien, comme avant.
 */
final readonly class IdentifiantOuIri implements ParameterProviderInterface
{
    public function __construct(private IriConverterInterface $iriConverter)
    {
    }

    public function provide(Parameter $parameter, array $parameters = [], array $context = []): ?Operation
    {
        $valeur = $parameter->getValue();
        if (null === $valeur || $valeur instanceof ParameterNotFound) {
            return null;
        }

        $parameter->setValue(\is_array($valeur) ? array_map($this->resoudre(...), $valeur) : $this->resoudre($valeur));

        return null;
    }

    private function resoudre(mixed $valeur): mixed
    {
        if (!\is_string($valeur) || !str_starts_with($valeur, '/')) {
            return $valeur;
        }

        try {
            return $this->iriConverter->getResourceFromIri($valeur, ['fetch_data' => false]);
        } catch (InvalidArgumentException) {
            return $valeur;
        }
    }
}
