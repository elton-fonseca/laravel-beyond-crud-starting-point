<?php

declare(strict_types=1);

namespace Domain\Example\Actions;

class SayHelloAction
{
    /**
     * Get the example greeting.
     */
    public function execute(): string
    {
        return 'Hello World';
    }
}
