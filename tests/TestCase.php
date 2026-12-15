<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Feature tests check HTML and behaviour, not compiled assets, so they
        // must not need `npm run build` to have run first.
        $this->withoutVite();
    }
}
