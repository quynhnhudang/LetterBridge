<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\File;

abstract class TestCase extends BaseTestCase
{
    protected string $vaultDirectory;

    protected string $workspaceDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        // Feature tests check HTML and behaviour, not compiled assets, so they
        // must not need `npm run build` to have run first.
        $this->withoutVite();

        // Each test gets its own empty vault folder, removed afterwards.
        $this->vaultDirectory = sys_get_temp_dir().'/letterbridge-vault-'.bin2hex(random_bytes(6));
        config(['letterbridge.vault.path' => $this->vaultDirectory]);

        // The same for the folder where documents are decrypted while being read.
        $this->workspaceDirectory = sys_get_temp_dir().'/letterbridge-workspace-'.bin2hex(random_bytes(6));
        config(['letterbridge.reading.workspace_path' => $this->workspaceDirectory]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->vaultDirectory);
        File::deleteDirectory($this->workspaceDirectory);

        parent::tearDown();
    }
}
