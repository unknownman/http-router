<?php

declare(strict_types=1);

namespace App\Container;

/**
 * Minimal PSR-11 style container interface.
 *
 * Signature-compatible with Psr\Container\ContainerInterface so any PSR-11
 * compliant container can be passed to the Router without additional deps.
 */
interface ContainerInterface
{
    /**
     * Finds an entry of the container by its identifier.
     *
     * @param string $id Identifier of the entry to look for.
     *
     * @return mixed Entry.
     */
    public function get(string $id): mixed;

    /**
     * Returns true if the container can return an entry for the given identifier.
     *
     * @param string $id Identifier of the entry to look for.
     */
    public function has(string $id): bool;
}
