<?php

namespace App;

use Illuminate\Foundation\Application as BaseApplication;

class Application extends BaseApplication
{
    protected $namespace = 'App\\';

    public function __construct($basePath = null)
    {
        parent::__construct($basePath);

        // Set in the constructor so it applies before bootstrapping (commands, events, make:*).
        $this->useAppPath($this->basePath('src/App'));
    }
}
