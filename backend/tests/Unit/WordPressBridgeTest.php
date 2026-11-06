<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class WordPressBridgeTest extends TestCase
{
    public function test_adapter_does_not_register_any_wordpress_user_authentication_hook(): void
    {
        $process = new Process([PHP_BINARY, __DIR__.'/../Fixtures/wordpress-bridge.php']);
        $process->mustRun();
        $this->assertStringContainsString('Branding-only bridge policy passed.', $process->getOutput());
    }
}
