<?php

namespace App\Support\Feeds;

use App\Models\ScheduledImport;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Downloads the file of a scheduled import with PHP's curl (SFTP via libssh2, FTP / FTPS, HTTPS):
 * no extra package. Remote hosts are resolved once and pinned, and private / reserved addresses
 * are refused outside the local environment (no requests into the server's own network).
 */
class FeedFetcher
{
    public const MAX_BYTES = 20 * 1024 * 1024;

    public const TIMEOUT = 120;

    private const MAX_REDIRECTS = 5;

    /** Downloads to a temporary file and returns its path (the caller deletes it). */
    public function fetch(ScheduledImport $feed): string
    {
        $path = storage_path('app/private/feeds/'.Str::uuid());
        File::ensureDirectoryExists(dirname($path));

        try {
            $feed->isRemoteServer() ? $this->fromServer($feed, $path) : $this->fromLink($feed, $path);
            clearstatcache(true, $path);
            if (! is_file($path) || filesize($path) === 0) {
                throw new FeedException('Le fichier téléchargé est vide.');
            }
        } catch (FeedException $e) {
            File::delete($path);

            throw $e;
        }

        return $path;
    }

    /** Download link of a Google Drive file or Google Sheets document shared « with the link ». */
    public static function googleDownloadUrl(string $link): ?string
    {
        $link = trim($link);
        if (! preg_match('#^https://(docs|drive)\.google\.com/#i', $link)) {
            return null;
        }
        if (preg_match('#/spreadsheets/d/([A-Za-z0-9_-]{10,})#', $link, $m)) {
            return 'https://docs.google.com/spreadsheets/d/'.$m[1].'/export?format=xlsx';
        }
        if (preg_match('#/file/d/([A-Za-z0-9_-]{10,})#', $link, $m) || preg_match('#[?&]id=([A-Za-z0-9_-]{10,})#', $link, $m)) {
            return 'https://drive.usercontent.google.com/download?id='.$m[1].'&export=download&confirm=t';
        }

        return null;
    }

    private function fromServer(ScheduledImport $feed, string $path): void
    {
        $host = (string) $feed->host;
        $port = $feed->port ?: ScheduledImport::DEFAULT_PORTS[$feed->source];
        $ip = $this->resolve($host);

        $remote = trim((string) $feed->remote_path);
        $segments = array_map('rawurlencode', explode('/', ltrim($remote, '/')));
        // SFTP: « /data/stock.csv » is absolute, « stock.csv » is in the user's home folder. FTP: from the login folder.
        $urlPath = $feed->source === 'sftp' && ! str_starts_with($remote, '/') ? '/~/'.implode('/', $segments) : '/'.implode('/', $segments);
        $scheme = $feed->source === 'sftp' ? 'sftp' : 'ftp';
        $hostInUrl = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? '['.$host.']' : $host;

        $options = [
            CURLOPT_USERPWD => $feed->username.':'.$feed->password,
            CURLOPT_PROTOCOLS_STR => $scheme,
            CURLOPT_RESOLVE => [$host.':'.$port.':'.$ip],
        ];
        if ($feed->source === 'ftps') {
            $options[CURLOPT_USE_SSL] = CURLUSESSL_ALL;
        }
        if ($feed->source === 'sftp' && filled($feed->host_fingerprint)) {
            $options[CURLOPT_SSH_HOST_PUBLIC_KEY_SHA256] = rtrim(preg_replace('/^SHA256:/i', '', trim($feed->host_fingerprint)), '=');
        }

        $this->download("{$scheme}://{$hostInUrl}:{$port}{$urlPath}", $path, $options);
    }

    private function fromLink(ScheduledImport $feed, string $path): void
    {
        $url = $feed->source === 'google_drive' ? self::googleDownloadUrl((string) $feed->url) : trim((string) $feed->url);
        if (! $url) {
            throw new FeedException('Lien Google Drive non reconnu : copiez le lien de partage du fichier ou de la feuille Google Sheets.');
        }

        for ($i = 0; $i <= self::MAX_REDIRECTS; $i++) {
            $parts = parse_url($url);
            if (($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
                throw new FeedException('Le lien doit commencer par https://.');
            }
            $host = $parts['host'];
            $port = $parts['port'] ?? 443;
            $ip = $this->resolve($host);

            $info = $this->download($url, $path, [
                CURLOPT_PROTOCOLS_STR => 'https',
                CURLOPT_RESOLVE => [$host.':'.$port.':'.$ip],
                CURLOPT_USERAGENT => 'CommerceEngine-Import/1.0',
            ]);

            if ($info['code'] >= 300 && $info['code'] < 400 && $info['redirect']) {
                $url = $info['redirect'];

                continue;
            }
            if ($info['code'] >= 400) {
                throw new FeedException('Le lien a répondu par une erreur ('.$info['code'].'). Vérifiez qu\'il est partagé avec « Tous les utilisateurs disposant du lien ».');
            }
            if (str_contains(strtolower((string) $info['type']), 'text/html')) {
                throw new FeedException('Le lien renvoie une page web, pas un fichier. Partagez le fichier avec « Tous les utilisateurs disposant du lien ».');
            }

            return;
        }

        throw new FeedException('Trop de redirections sur ce lien.');
    }

    /**
     * @param  array<int, mixed>  $options
     * @return array{code: int, type: ?string, redirect: ?string}
     */
    private function download(string $url, string $path, array $options): array
    {
        $file = fopen($path, 'wb');
        if (! $file) {
            throw new FeedException('Impossible d\'écrire le fichier temporaire.');
        }

        $curl = curl_init($url);
        curl_setopt_array($curl, $options + [
            CURLOPT_FILE => $file,
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_TIMEOUT => self::TIMEOUT,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXFILESIZE_LARGE => self::MAX_BYTES,
            CURLOPT_NOPROGRESS => false,
            // Size unknown in advance: stop as soon as the limit is passed.
            CURLOPT_XFERINFOFUNCTION => fn ($c, $total, $downloaded) => $downloaded > self::MAX_BYTES ? 1 : 0,
        ]);

        $ok = curl_exec($curl);
        $errno = curl_errno($curl);
        $info = [
            'code' => (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE),
            'type' => curl_getinfo($curl, CURLINFO_CONTENT_TYPE) ?: null,
            'redirect' => curl_getinfo($curl, CURLINFO_REDIRECT_URL) ?: null,
        ];
        fclose($file);

        if ($ok === false || $errno !== 0) {
            throw new FeedException($this->message($errno));
        }

        return $info;
    }

    /** IP of the host; private or reserved addresses only in the local environment. */
    private function resolve(string $host): string
    {
        $host = trim($host, '[]');
        if ($host === '' || ! preg_match('/^[A-Za-z0-9.:-]{1,190}$/', $host)) {
            throw new FeedException('Adresse du serveur invalide.');
        }

        $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : (gethostbynamel($host)[0] ?? null);
        if (! $ip) {
            throw new FeedException('Serveur introuvable : vérifiez l\'adresse.');
        }
        if (! app()->environment('local') && ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            throw new FeedException('Cette adresse de serveur n\'est pas autorisée.');
        }

        return $ip;
    }

    private function message(int $errno): string
    {
        return match ($errno) {
            6 => 'Serveur introuvable : vérifiez l\'adresse.',
            7, 28 => 'Connexion impossible au serveur : vérifiez l\'adresse, le port et que le serveur accepte les connexions.',
            9, 67 => 'Identifiant ou mot de passe refusé par le serveur.',
            78 => 'Fichier introuvable sur le serveur : vérifiez le chemin.',
            42, 63 => 'Fichier trop volumineux (20 Mo maximum).',
            35, 51, 60, 79 => 'La vérification du serveur a échoué (empreinte de la clé SFTP ou certificat).',
            default => 'Le téléchargement a échoué (erreur '.$errno.').',
        };
    }
}
