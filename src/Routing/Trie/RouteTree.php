<?php

declare(strict_types=1);

namespace App\Routing\Trie;

use App\Routing\Route;

/**
 * Radix tree (compressed trie) over URI path segments.
 *
 * Matching is O(K) where K is the number of path segments, independent of
 * the total number of registered routes. Static children are tried before
 * parameter children so exact matches always take precedence, while
 * backtracking keeps the matcher correct for partially overlapping routes.
 */
final class RouteTree
{
    private TrieNode $root;

    public function __construct()
    {
        $this->root = new TrieNode();
    }

    public function addRoute(string $method, string $path, Route $route): void
    {
        $node = $this->root;

        foreach ($this->splitPath($path) as $segment) {
            $node = $this->resolveChild($node, $segment);
        }

        $node->addRoute($method, $route);
    }

    /**
     * Returns the matching route and extracted parameters, or null.
     *
     * @return array{route: Route, params: list<string>}|null
     */
    public function match(string $method, string $path): ?array
    {
        $params = [];
        $node = $this->matchNode($this->root, $this->splitPath($path), 0, $params);

        if ($node === null) {
            return null;
        }

        $route = $node->getRoute($method);

        if ($route === null) {
            return null;
        }

        return ['route' => $route, 'params' => $params];
    }

    /**
     * Returns the HTTP methods registered for the given path, ignoring the
     * requested method. Used to build a 405 "Method Not Allowed" response.
     *
     * @return list<string>
     */
    public function allowedMethods(string $path): array
    {
        $params = [];
        $node = $this->matchNode($this->root, $this->splitPath($path), 0, $params);

        if ($node === null) {
            return [];
        }

        return array_keys($node->getRoutes());
    }

    private function resolveChild(TrieNode $node, string $segment): TrieNode
    {
        [$type, $value, $constraint] = $this->parseSegment($segment);

        if ($type === 'static') {
            return $node->getOrCreateStaticChild($value);
        }

        return $node->getOrCreateParameterChild($value, $constraint);
    }

    /**
     * Splits a segment into [type, name|value, constraint].
     *
     * @return array{0: 'static'|'param', 1: string, 2: string|null}
     */
    private function parseSegment(string $segment): array
    {
        if ($segment !== '' && $segment[0] === '{' && str_ends_with($segment, '}')) {
            $inner = substr($segment, 1, -1);
            [$name, $constraint] = array_pad(explode(':', $inner, 2), 2, null);

            return ['param', $name, $constraint];
        }

        return ['static', $segment, null];
    }

    /**
     * @param list<string> $segments
     * @param list<string> $params
     */
    private function matchNode(TrieNode $node, array $segments, int $index, array &$params): ?TrieNode
    {
        if ($index === count($segments)) {
            return $node->hasRoutes() ? $node : null;
        }

        $segment = $segments[$index];

        $staticChild = $node->getStaticChild($segment);
        if ($staticChild !== null) {
            $result = $this->matchNode($staticChild, $segments, $index + 1, $params);
            if ($result !== null) {
                return $result;
            }
        }

        foreach ($node->getParameterChildren() as $parameterChild) {
            if ($parameterChild->matchesSegment($segment)) {
                $params[] = $segment;

                $result = $this->matchNode($parameterChild, $segments, $index + 1, $params);
                if ($result !== null) {
                    return $result;
                }

                array_pop($params);
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function splitPath(string $path): array
    {
        $trimmed = trim($path, '/');

        return $trimmed === '' ? [] : explode('/', $trimmed);
    }
}
