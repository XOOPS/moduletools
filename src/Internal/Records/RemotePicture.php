<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Internal\Records;

/**
 * Brings a picture from another site into the folder for uploads.
 *
 * Somebody who fills in a form names the address, so the server must not open
 * addresses of its own network for him: every address is checked, also after a
 * redirection, and the connection goes to exactly the address that was checked.
 *
 * To be replaced by the client of XMF as soon as all supported versions have it.
 *
 * @internal
 */
final readonly class RemotePicture
{
    private const TYPES = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
    private const PORTS = ['http' => 80, 'https' => 443];
    private const REDIRECTIONS = 3;
    private const SECONDS = 15;

    /** @var \Closure(string): list<string> */
    private \Closure $resolve;

    /**
     * @param (\Closure(string): list<string>)|null $resolve   addresses of a host that may be opened
     * @param list<int>                             $morePorts for tests
     */
    public function __construct(
        private int $maxBytes = 5_000_000,
        private int $maxSide = 6000,
        ?\Closure $resolve = null,
        private array $morePorts = [],
    ) {
        $this->resolve = $resolve ?? self::publicAddresses(...);
    }

    /**
     * Saves the picture under a new name.
     *
     * @return string name of the file; empty when there is no picture that can be used
     */
    public function save(string $url, string $folder): string
    {
        $content = $this->fetch($url);
        $size = $content === '' ? false : @getimagesizefromstring($content);
        if ($size === false || !isset(self::TYPES[$size[2]]) || max($size[0], $size[1]) > $this->maxSide) {
            return '';
        }
        $name = strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_FILENAME));
        $name = trim(substr((string) preg_replace('/[^a-z0-9]+/', '-', $name), 0, 40), '-');
        $name = bin2hex(random_bytes(4)) . '-' . ($name === '' ? 'picture' : $name) . '.' . self::TYPES[$size[2]];
        if (!is_dir($folder) && !@mkdir($folder, 0755, true) && !is_dir($folder)) {
            return '';
        }

        return self::write(rtrim($folder, '/\\') . '/' . $name, $content) ? $name : '';
    }

    /** Only a new file, and only a complete one. */
    private static function write(string $path, string $content): bool
    {
        $file = @fopen($path, 'xb');
        if ($file === false) {
            return false;
        }
        $isComplete = @fwrite($file, $content) === strlen($content);
        $isComplete = fclose($file) && $isComplete;
        if (!$isComplete) {
            @unlink($path);
        }

        return $isComplete;
    }

    private function fetch(string $url): string
    {
        if (!extension_loaded('curl')) {
            return '';
        }
        for ($i = 0; $i <= self::REDIRECTIONS; $i++) {
            $parts = parse_url($url);
            $scheme = strtolower((string) ($parts['scheme'] ?? ''));
            $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
            if (!isset(self::PORTS[$scheme]) || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
                return '';
            }
            $port = $parts['port'] ?? self::PORTS[$scheme];
            $addresses = in_array($port, [...self::PORTS, ...$this->morePorts], true) ? ($this->resolve)($host) : [];
            if ($addresses === []) {
                return '';
            }
            [$status, $content, $next] = $this->request($url, $host, $port, $addresses[0]);
            if ($status < 300 || $status >= 400) {
                return $status === 200 ? $content : '';
            }
            if ($next === '') {
                return '';
            }
            $url = $next;
        }

        return '';
    }

    /** @return array{int, string, string} status, content, and the address of a redirection */
    private function request(string $url, string $host, int $port, string $address): array
    {
        $content = '';
        $curl = curl_init();
        curl_setopt_array($curl, [
            CURLOPT_URL => $url,
            // The name could lead somewhere else a moment later.
            CURLOPT_RESOLVE => filter_var($host, FILTER_VALIDATE_IP) !== false ? [] : [$host . ':' . $port . ':' . (str_contains($address, ':') ? "[{$address}]" : $address)],
            CURLOPT_PROXY => '',
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => self::SECONDS,
            CURLOPT_USERAGENT => 'XOOPS',
            CURLOPT_HTTPHEADER => ['Accept: image/webp, image/png, image/jpeg, image/gif'],
            CURLOPT_WRITEFUNCTION => function (\CurlHandle $curl, string $part) use (&$content): int {
                $content .= $part;

                // Another number than the length ends the transfer.
                return strlen($content) > $this->maxBytes ? 0 : strlen($part);
            },
        ]);
        $isDone = curl_exec($curl) !== false;

        return [
            $isDone ? (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE) : 0,
            $content,
            (string) curl_getinfo($curl, CURLINFO_REDIRECT_URL),
        ];
    }

    /**
     * All addresses of a host, or none when one of them is not on the public internet.
     *
     * @return list<string>
     */
    public static function publicAddresses(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            $addresses = [$host];
        } else {
            $addresses = gethostbynamel($host) ?: [];
            foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) {
                $addresses[] = (string) ($record['ipv6'] ?? '');
            }
        }
        foreach ($addresses as $address) {
            if (!self::isPublic($address)) {
                return [];
            }
        }

        return $addresses;
    }

    public static function isPublic(string $address): bool
    {
        $packed = @inet_pton($address);
        if ($packed === false) {
            return false;
        }
        if (strlen($packed) === 16) {
            // Addresses of version 4 can be packed into one of version 6: mapped, translated (64:ff9b::) and 6to4 (2002::).
            foreach (["\0\0\0\0\0\0\0\0\0\0\xff\xff" => 12, "\0\0\0\0\0\0\0\0\0\0\0\0" => 12, "\0\x64\xff\x9b\0\0\0\0\0\0\0\0" => 12, "\x20\x02" => 2] as $start => $at) {
                if (str_starts_with($packed, (string) $start)) {
                    return self::isPublic((string) inet_ntop(substr($packed, $at, 4)));
                }
            }
            // Only 2000::/3 is given out for the public internet, without 2001::/32, which packs version 4, too (Teredo).
            if ((ord($packed[0]) & 0xE0) !== 0x20 || str_starts_with($packed, "\x20\x01\0\0")) {
                return false;
            }
        } elseif (ord($packed[0]) >= 224 || (ord($packed[0]) === 100 && (ord($packed[1]) & 0xC0) === 64)) {
            // Groups, reserved, and the networks of providers (100.64.0.0/10).
            return false;
        } elseif (str_starts_with($packed, "\xC0\0\0") || (ord($packed[0]) === 198 && (ord($packed[1]) & 0xFE) === 18)) {
            // For special uses (192.0.0.0/24) and for tests inside of networks (198.18.0.0/15).
            return false;
        }

        return filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) !== false;
    }
}
