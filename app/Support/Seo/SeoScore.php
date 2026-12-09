<?php

namespace App\Support\Seo;

/**
 * SEO score out of 100, same rules as the live score of the forms (resources/js/app.js, seoScore):
 * title (20), meta description (20), content (20), title words in the content (15), image (15), URL (10).
 */
class SeoScore
{
    public const CHECKS = [
        'title' => 20,
        'description' => 20,
        'content' => 20,
        'keyword' => 15,
        'image' => 15,
        'slug' => 10,
    ];

    /**
     * @param  array{title?: ?string, seo_title?: ?string, seo_description?: ?string, content?: ?string, slug?: ?string, has_image?: bool}  $data
     * @return array{score: int, checks: list<array{key: string, points: int, max: int, status: string, message: string}>}
     */
    public static function analyze(array $data): array
    {
        $title = trim((string) (($data['seo_title'] ?? '') ?: ($data['title'] ?? '')));
        $description = trim((string) ($data['seo_description'] ?? ''));
        $text = self::text((string) ($data['content'] ?? ''));
        $words = $text === '' ? 0 : count(self::words($text));
        $slug = (string) ($data['slug'] ?? '');

        $checks = [];
        $add = function (string $key, int $points, string $message) use (&$checks) {
            $max = self::CHECKS[$key];
            $checks[] = ['key' => $key, 'points' => $points, 'max' => $max, 'status' => $points >= $max ? 'good' : ($points > 0 ? 'warning' : 'critical'), 'message' => $message];
        };

        $length = mb_strlen($title);
        match (true) {
            $length === 0 => $add('title', 0, 'Ajoutez un titre.'),
            $length < 30 => $add('title', 10, "Titre court ({$length} caractères) : visez 30 à 60."),
            $length > 60 => $add('title', 10, "Titre long ({$length} caractères) : Google le coupe après 60 environ."),
            default => $add('title', 20, "Titre de bonne longueur ({$length} caractères)."),
        };

        $length = mb_strlen($description);
        match (true) {
            $length === 0 && $words > 0 => $add('description', 5, 'Pas de méta-description : Google prendra un extrait du texte. Écrivez-en une (70 à 160 caractères).'),
            $length === 0 => $add('description', 0, 'Ajoutez une méta-description (70 à 160 caractères).'),
            $length < 70 => $add('description', 10, "Méta-description courte ({$length} caractères) : visez 70 à 160."),
            $length > 160 => $add('description', 10, "Méta-description longue ({$length} caractères) : Google la coupe après 160 environ."),
            default => $add('description', 20, "Méta-description de bonne longueur ({$length} caractères)."),
        };

        match (true) {
            $words >= 100 => $add('content', 20, "Contenu suffisant ({$words} mots)."),
            $words >= 30 => $add('content', 10, "Contenu court ({$words} mots) : visez au moins 100 mots."),
            default => $add('content', 0, "Contenu trop court ({$words} mots) : décrivez davantage (100 mots ou plus)."),
        };

        $keywords = array_values(array_unique(array_filter(self::words($title), fn ($w) => mb_strlen($w) >= 4)));
        if ($keywords === []) {
            $add('keyword', 15, 'Mots du titre : rien à vérifier.');
        } else {
            $haystack = array_flip(self::words($text.' '.$description));
            $found = count(array_filter($keywords, fn ($w) => isset($haystack[$w])));
            $ratio = $found / count($keywords);
            match (true) {
                $ratio >= 0.5 => $add('keyword', 15, 'Les mots du titre se retrouvent dans le contenu.'),
                $found > 0 => $add('keyword', 7, 'Peu de mots du titre dans le contenu : reprenez-les dans le texte.'),
                default => $add('keyword', 0, 'Les mots du titre n\'apparaissent pas dans le contenu.'),
            };
        }

        ($data['has_image'] ?? false)
            ? $add('image', 15, 'Image de partage présente.')
            : $add('image', 0, 'Ajoutez une image : elle s\'affiche dans Google Images et lors des partages.');

        match (true) {
            $slug === '' => $add('slug', 0, 'Ajoutez un identifiant d\'URL.'),
            mb_strlen($slug) > 60 => $add('slug', 5, 'URL longue : raccourcissez l\'identifiant (60 caractères max).'),
            ! preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug) => $add('slug', 5, 'URL avec des caractères à éviter : minuscules, chiffres et tirets.'),
            default => $add('slug', 10, 'URL courte et lisible.'),
        };

        return ['score' => array_sum(array_column($checks, 'points')), 'checks' => $checks];
    }

    public static function tone(int $score): string
    {
        return match (true) {
            $score >= 80 => 'success',
            $score >= 50 => 'attention',
            default => 'critical',
        };
    }

    /** Plain text of HTML content. */
    public static function text(string $html): string
    {
        $html = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $html) ?? $html;

        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
    }

    /** @return list<string> */
    public static function words(string $text): array
    {
        return array_values(array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text)) ?: [], fn ($w) => $w !== ''));
    }
}
