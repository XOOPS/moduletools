<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Tests\Records;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xoops\ModuleTools\Internal\Records\RemotePicture;

#[CoversClass(RemotePicture::class)]
final class RemotePictureTest extends TestCase
{
    /** @var resource|null */
    private static $server = null;
    private static int $port = 0;
    private string $folder = '';

    public static function setUpBeforeClass(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($socket);
        self::$port = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);
        $null = ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'w'];
        $process = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . self::$port, __DIR__ . '/server/router.php'], [1 => $null, 2 => $null], $pipes);
        self::assertIsResource($process);
        self::$server = $process;
        for ($i = 0; $i < 100 && !is_resource(@fsockopen('127.0.0.1', self::$port)); $i++) {
            usleep(50_000);
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$server !== null) {
            proc_terminate(self::$server);
            self::$server = null;
        }
    }

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/pictures-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->folder . '/*') ?: []);
        is_dir($this->folder) && rmdir($this->folder);
    }

    private function save(string $path, string $host = 'pictures.example'): string
    {
        $resolve = static fn (string $name): array => $name === 'pictures.example' ? ['127.0.0.1'] : [];

        // The server of PHP has no certificate.
        $site = 'http://'; // NOSONAR

        return (new RemotePicture(10_000, 100, $resolve, [self::$port]))->save($site . $host . ':' . self::$port . $path, $this->folder);
    }

    #[Test]
    public function aPictureGetsASafeNameAndTheRightEnding(): void
    {
        $name = $this->save('/Lemon%20Pie.PNG');

        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-lemon-20pie\.png$/', $name);
        self::assertFileExists($this->folder . '/' . $name);
        self::assertNotSame($name, $this->save('/Lemon%20Pie.PNG'), 'the same picture again does not replace the first one');
    }

    #[Test]
    public function aRedirectionToAnotherPublicAddressIsFollowed(): void
    {
        self::assertStringEndsWith('-moved.png', $this->save('/moved'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function refused(): iterable
    {
        yield 'a redirection into the own network' => ['/inside', 'pictures.example'];
        yield 'a redirection to a file' => ['/file', 'pictures.example'];
        yield 'a redirection without an end' => ['/circle', 'pictures.example'];
        yield 'a host in the own network' => ['/picture', 'inside.example'];
        yield 'a page that is not there' => ['/nothing', 'pictures.example'];
        yield 'a program with the name of a picture' => ['/script.png', 'pictures.example'];
        yield 'too many bytes' => ['/large', 'pictures.example'];
        yield 'a name with a password' => ['/picture', 'user:word@pictures.example'];
    }

    #[Test]
    #[DataProvider('refused')]
    public function everythingElseIsRefused(string $path, string $host): void
    {
        self::assertSame('', $this->save($path, $host));
        self::assertSame([], glob($this->folder . '/*') ?: []);
    }

    #[Test]
    public function withoutAnExceptionOnlyTheUsualPortsAreOpened(): void
    {
        $picture = new RemotePicture(resolve: static fn (string $name): array => ['127.0.0.1']);

        self::assertSame('', $picture->save('http://pictures.example:' . self::$port . '/picture', $this->folder));
        self::assertSame('', $picture->save('ftp://pictures.example/picture', $this->folder));
        self::assertSame('', $picture->save('file:///etc/passwd', $this->folder));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function addresses(): iterable
    {
        foreach (['8.8.8.8', '93.184.216.34', '2606:4700:4700::1111', '::ffff:8.8.8.8'] as $address) {
            yield $address => [$address, true];
        }
        foreach ([
            '127.0.0.1', '10.1.2.3', '172.16.0.1', '192.168.1.1', '169.254.169.254', '100.64.0.1', '192.0.0.8', '198.18.0.1', '198.19.255.1', '192.0.2.1', '198.51.100.1', '203.0.113.1', '2001:0:7f00:1::', '2001:db8::1', '0.0.0.0', '224.0.0.1', '255.255.255.255',
            '::1', '::', 'fe80::1', 'fc00::1', 'ff02::1', '::ffff:127.0.0.1', '::ffff:10.0.0.1', '64:ff9b::a9fe:a9fe', '2002:7f00:1::', '::127.0.0.1', 'localhost', '',
        ] as $address) {
            yield $address === '' ? 'nothing' : $address => [$address, false];
        }
    }

    #[Test]
    #[DataProvider('addresses')]
    public function onlyAddressesOfThePublicInternetCount(string $address, bool $isPublic): void
    {
        self::assertSame($isPublic, RemotePicture::isPublic($address));
    }

    #[Test]
    public function aHostIsRefusedWhenItIsAnAddressOfTheOwnNetwork(): void
    {
        self::assertSame([], RemotePicture::publicAddresses('127.0.0.1'));
        self::assertSame([], RemotePicture::publicAddresses('localhost'));
        self::assertSame(['8.8.8.8'], RemotePicture::publicAddresses('8.8.8.8'));
    }
}
