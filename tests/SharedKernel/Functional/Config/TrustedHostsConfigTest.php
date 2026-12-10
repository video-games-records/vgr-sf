<?php

declare(strict_types=1);

namespace App\Tests\SharedKernel\Functional\Config;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;
use Symfony\Component\HttpFoundation\Request;

/**
 * Absolute URLs (password reset emails...) are built from the Host header: in prod TRUSTED_HOSTS must reject
 * any other host, otherwise a forged Host would send the reset token to an attacker's domain.
 */
class TrustedHostsConfigTest extends KernelTestCase
{
    private string $originalServer = '';
    private string $originalEnv = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalServer = (string) ($_SERVER['TRUSTED_HOSTS'] ?? '');
        $this->originalEnv = (string) ($_ENV['TRUSTED_HOSTS'] ?? '');
    }

    protected function tearDown(): void
    {
        $_SERVER['TRUSTED_HOSTS'] = $this->originalServer;
        $_ENV['TRUSTED_HOSTS'] = $this->originalEnv;
        Request::setTrustedHosts([]);
        parent::tearDown();
    }

    public function testForgedHostIsRejectedWhenTrustedHostsIsSet(): void
    {
        $_SERVER['TRUSTED_HOSTS'] = $_ENV['TRUSTED_HOSTS'] = '^(www\.)?video-games-records\.com$';
        self::bootKernel();

        $this->assertSame('www.video-games-records.com', Request::create('https://www.video-games-records.com/')->getHost());

        $this->expectException(SuspiciousOperationException::class);
        Request::create('https://evil.example/en/reset-password/request')->getHost();
    }
}
