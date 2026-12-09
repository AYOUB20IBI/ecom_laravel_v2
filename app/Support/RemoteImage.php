<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Downloads an image from a public URL (WooCommerce import) and stores it like an upload (WebP).
 * Only http(s) to public addresses (no localhost / private network: SSRF), the resolved IP is
 * pinned for the request, no redirects, 10 MB max, real type checked by ImageUploader.
 */
class RemoteImage
{
    public const MAX_BYTES = 10 * 1024 * 1024;

    /** @return array{path: string, width: int, height: int, size: int, mime: string}|null */
    public static function store(string $url, string $directory): ?array
    {
        $tmp = null;
        try {
            [$host, $port, $ip] = self::target($url);
            $tmp = tempnam(sys_get_temp_dir(), 'img');

            $response = Http::timeout(20)->connectTimeout(5)
                ->withHeaders(['User-Agent' => 'CommerceEngine-Import/1.0', 'Accept' => 'image/*'])
                ->withOptions([
                    'allow_redirects' => false,
                    'curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$ip}"]],
                    'progress' => function ($total, $downloaded) {
                        if ($total > self::MAX_BYTES || $downloaded > self::MAX_BYTES) {
                            throw new RuntimeException('Image trop volumineuse.');
                        }
                    },
                ])
                ->get($url);

            $body = $response->body();
            if (! $response->successful() || $body === '' || strlen($body) > self::MAX_BYTES) {
                return null;
            }
            file_put_contents($tmp, $body);

            return ImageUploader::store(new UploadedFile($tmp, basename(parse_url($url, PHP_URL_PATH) ?: 'image'), null, null, true), $directory);
        } catch (Throwable) {
            return null;
        } finally {
            if ($tmp && is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }

    /** @return array{0: string, 1: int, 2: string} host, port and a public IP for it */
    private static function target(string $url): array
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');
        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || isset($parts['user'])) {
            throw new RuntimeException('URL non autorisée.');
        }
        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new RuntimeException('Adresse non autorisée.');
            }
        }
        if (! $ips) {
            throw new RuntimeException('Hôte introuvable.');
        }

        return [$host, $port, $ips[0]];
    }
}
