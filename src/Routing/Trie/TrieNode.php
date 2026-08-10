<?php

declare(strict_types=1);

namespace App\Routing\Trie;

use App\Routing\Route;

/**
 * A single node in the radix tree over path segments.
 *
 * Each edge is one URI segment. A node holds either static children
 * (exact segment matches) or parameter children (regex-based matches),
 * and can terminate one or more routes keyed by HTTP method.
 */
final class TrieNode
{
    /** @var array<string, TrieNode> */
    private array $staticChildren = [];

    /** @var list<TrieNode> */
    private array $parameterChildren = [];

    private ?string $parameterName = null;

    private ?string $parameterConstraint = null;

    private string $segmentPattern = '#^[^/]+$#';

    /** @var array<string, Route> */
    private array $routes = [];

    public function addRoute(string $method, Route $route): void
    {
        $this->routes[$method] = $route;
    }

    public function getRoute(string $method): ?Route
    {
        return $this->routes[$method] ?? null;
    }

    /**
     * @return array<string, Route>
     */
    public function getRoutes(): array
    {
        return $this->routes;
    }

    public function hasRoutes(): bool
    {
        return $this->routes !== [];
    }

    public function getStaticChild(string $segment): ?TrieNode
    {
        return $this->staticChildren[$segment] ?? null;
    }

    public function getOrCreateStaticChild(string $segment): TrieNode
    {
        return $this->staticChildren[$segment] ??= new self();
    }

    /**
     * @return list<TrieNode>
     */
    public function getParameterChildren(): array
    {
        return $this->parameterChildren;
    }

    public function getOrCreateParameterChild(string $name, ?string $constraint): TrieNode
    {
        foreach ($this->parameterChildren as $child) {
            if ($child->parameterName === $name && $child->parameterConstraint === $constraint) {
                return $child;
            }
        }

        $child = new self();
        $child->parameterName = $name;
        $child->parameterConstraint = $constraint;
        $child->segmentPattern = $constraint !== null
            ? '#^' . $constraint . '$#'
            : '#^[^/]+$#';

        $this->parameterChildren[] = $child;

        return $child;
    }

    public function matchesSegment(string $segment): bool
    {
        return preg_match($this->segmentPattern, $segment) === 1;
    }
}
