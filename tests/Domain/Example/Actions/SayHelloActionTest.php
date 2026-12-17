<?php

use Domain\Example\Actions\SayHelloAction;

test('returns the example greeting', function (): void {
    $greeting = resolve(SayHelloAction::class)->execute();

    expect($greeting)->toBe('Hello World');
});
