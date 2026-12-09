<?php

namespace App\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/** <iframe src>: only YouTube (nocookie), Vimeo and Google Maps embeds. */
class BuilderEmbedSanitizer implements AttributeSanitizerInterface
{
    public const HOSTS = [
        'www.youtube-nocookie.com' => '/embed/',
        'www.youtube.com' => '/embed/',
        'player.vimeo.com' => '/video/',
        'www.google.com' => '/maps',
    ];

    public function getSupportedElements(): ?array
    {
        return ['iframe'];
    }

    public function getSupportedAttributes(): ?array
    {
        return ['src'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        $url = parse_url($value);
        $prefix = self::HOSTS[strtolower($url['host'] ?? '')] ?? null;

        return ($url['scheme'] ?? '') === 'https' && $prefix !== null && str_starts_with($url['path'] ?? '', $prefix) ? $value : null;
    }
}
