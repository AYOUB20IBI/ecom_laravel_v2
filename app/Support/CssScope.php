<?php

namespace App\Support;

/**
 * Keeps the CSS of a builder part (en-tête, pied de page, page, section, modèle) inside that part:
 * every selector is prefixed with the part's wrapper (« .ce-footer .ce-ft__btn »), so its rules never
 * restyle the rest of the page. @media / @supports blocks are scoped too; @keyframes, @font-face… stay.
 */
class CssScope
{
    private const GROUP_AT_RULES = ['@media', '@supports', '@container', '@layer'];

    public static function scope(?string $css, string $scope): string
    {
        $css = preg_replace('#/\*.*?\*/#s', '', (string) $css);
        $out = '';
        $length = strlen($css);
        $i = 0;

        while ($i < $length) {
            $open = strpos($css, '{', $i);
            if ($open === false) {
                break;
            }
            $prelude = trim(substr($css, $i, $open - $i));
            $close = self::matchingBrace($css, $open);
            $block = substr($css, $open + 1, $close - $open - 1);
            $i = $close + 1;

            // A declaration-less statement before the rule (« @charset …; »): drop it.
            if (str_contains($prelude, ';')) {
                $prelude = trim(substr($prelude, strrpos($prelude, ';') + 1));
            }
            if ($prelude === '') {
                continue;
            }

            if ($prelude[0] === '@') {
                $name = strtolower(strtok($prelude, " \t\n("));
                $out .= in_array($name, self::GROUP_AT_RULES, true)
                    ? $prelude.'{'.self::scope($block, $scope).'}'
                    : $prelude.'{'.$block.'}';

                continue;
            }

            $out .= self::selectors($prelude, $scope).'{'.$block.'}';
        }

        return $out;
    }

    private static function selectors(string $prelude, string $scope): string
    {
        return implode(',', array_map(function (string $selector) use ($scope) {
            $selector = trim($selector);
            // Already scoped, or a rule on the part's own wrapper (« .ce-header.is-transparent … »).
            if ($selector === $scope || str_starts_with($selector, $scope.' ') || preg_match('/^'.preg_quote($scope, '/').'[.:#\[]/', $selector)) {
                return $selector;
            }
            if ($selector === '*') {
                return $scope.' *';
            }
            // html / body / :root become the wrapper; « body[data-page=home] .x » keeps its condition.
            if (preg_match('/^(html|body|:root)(\S*)(.*)$/i', $selector, $m)) {
                return $m[2] === '' ? $scope.$m[3] : $m[1].$m[2].' '.$scope.$m[3];
            }

            return $scope.' '.$selector;
        }, self::splitSelectors($prelude)));
    }

    /** Split on commas that are not inside () or [] (« :is(a, b) », « [title="a,b"] »). */
    private static function splitSelectors(string $prelude): array
    {
        $parts = [];
        $depth = 0;
        $current = '';
        foreach (str_split($prelude) as $char) {
            if ($char === '(' || $char === '[') {
                $depth++;
            } elseif ($char === ')' || $char === ']') {
                $depth = max(0, $depth - 1);
            }
            if ($char === ',' && $depth === 0) {
                $parts[] = $current;
                $current = '';

                continue;
            }
            $current .= $char;
        }
        $parts[] = $current;

        return array_values(array_filter($parts, fn ($p) => trim($p) !== ''));
    }

    private static function matchingBrace(string $css, int $open): int
    {
        $depth = 0;
        $length = strlen($css);
        for ($j = $open; $j < $length; $j++) {
            if ($css[$j] === '{') {
                $depth++;
            } elseif ($css[$j] === '}' && --$depth === 0) {
                return $j;
            }
        }

        return $length;
    }
}
