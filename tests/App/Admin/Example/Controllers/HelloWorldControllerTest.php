<?php

test('shows the example greeting', function (): void {
    $response = $this->get(route('example.index'));

    $response->assertOk();

    expect($response->getContent())->toBe('Hello World');
});
