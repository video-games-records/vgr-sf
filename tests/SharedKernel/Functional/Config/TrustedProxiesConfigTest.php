<?php

declare(strict_types=1);

namespace App\Tests\SharedKernel\Functional\Config;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Prod trusts the Cloudflare edge (TRUSTED_PROXIES=127.0.0.1,REMOTE_ADDR): only the headers Cloudflare sets itself
 * may be trusted, a visitor-sent X-Forwarded-Host/Port/Prefix would otherwise forge absolute URLs.
 */
class TrustedProxiesConfigTest extends KernelTestCase
{
    public function testOnlyForwardedForAndProtoAreTrusted(): void
    {
        self::bootKernel();

        $this->assertSame(
            ['x-forwarded-for', 'x-forwarded-proto'],
            self::getContainer()->getParameter('kernel.trusted_headers'),
        );
    }

    public function testVisitorIpAndHostBehindCloudflare(): void
    {
        try {
            Request::setTrustedProxies(['172.70.1.1'], Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);

            $request = Request::create('https://www.video-games-records.com/en/register', 'POST', [], [], [], [
                'REMOTE_ADDR' => '172.70.1.1',
                'HTTP_X_FORWARDED_FOR' => '1.1.1.1, 203.0.113.7',
                'HTTP_X_FORWARDED_HOST' => 'evil.example',
            ]);

            $this->assertSame('203.0.113.7', $request->getClientIp(), 'The IP appended by Cloudflare wins over a forged one');
            $this->assertSame('www.video-games-records.com', $request->getHost(), 'X-Forwarded-Host is ignored');
        } finally {
            // Kernel::boot() applies the project's trusted proxies again
            self::bootKernel();
        }
    }
}
