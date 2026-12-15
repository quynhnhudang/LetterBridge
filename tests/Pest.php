<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
 * Feature tests boot Laravel and get a fresh database for every test.
 * Unit tests under tests/Unit run as plain PHP, which is how we prove
 * that the domain core does not depend on the framework.
 */
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');
