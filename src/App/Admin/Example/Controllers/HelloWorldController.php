<?php

declare(strict_types=1);

namespace App\Admin\Example\Controllers;

use Domain\Example\Actions\SayHelloAction;

class HelloWorldController
{
    /**
     * Show the example greeting.
     */
    public function index(SayHelloAction $sayHello): string
    {
        return $sayHello->execute();
    }
}
