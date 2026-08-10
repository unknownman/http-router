<?php

declare(strict_types=1);

namespace App\Routing\Exceptions;

class MethodNotAllowedException extends \RuntimeException
{
    /** @var list<string> */
    private array $allowedMethods;

    /**
     * @param list<string> $allowedMethods
     */
    public function __construct(string $path, array $allowedMethods)
    {
        $this->allowedMethods = array_values(array_unique($allowedMethods));

        parent::__construct(sprintf(
            'Method not allowed for route "%s". Allowed methods: %s.',
            $path,
            implode(', ', $this->allowedMethods)
        ));
    }

    /**
     * @return list<string>
     */
    public function getAllowedMethods(): array
    {
        return $this->allowedMethods;
    }
}
