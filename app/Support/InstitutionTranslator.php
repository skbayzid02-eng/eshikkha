<?php

namespace App\Support;

use Carbon\Carbon;

class InstitutionTranslator
{
    /**
     * Cached Bangla -> English dictionary (phrases + complete word map).
     *
     * @var array<string, string>|null
     */
    private static ?array $toEnglishMap = null;

    /**
     * Cached compiled PCRE pattern for Bangla -> English replacement.
     */
    private static ?string $toEnglishPattern = null;

    /**
     * Cached English -> Bangla dictionary.
     *
     * @var array<string, string>|null
     */
    private static ?array $toBanglaMap = null;

    /**
     * Cached compiled PCRE pattern for English -> Bangla replacement.
     */
    private static ?string $toBanglaPattern = null;

    /**
     * Bangla to English digit map.
     *
     * @var array<string, string>
     */
    private const BANGLA_TO_ENGLISH_DIGITS = [
        '০' => '0',
        '১' => '1',
        '২' => '2',
        '৩' => '3',
        '৪' => '4',
        '৫' => '5',
        '৬' => '6',
        '৭' => '7',
        '৮' => '8',
        '৯' => '9',
    ];

    /**
     * Format a number according to the active institution locale (Bangla digits for 'bn', ASCII for 'en').
     */
    public static function formatNumber(int|float|string $value, string $locale = 'bn', int $decimals = 0): string
    {
        $formatted = is_numeric($value)
            ? number_format((float) $value, $decimals)
            : (string) $value;

        if ($locale === 'bn') {
            return strtr($formatted, array_flip(self::BANGLA_TO_ENGLISH_DIGITS));
        }

        return strtr($formatted, self::BANGLA_TO_ENGLISH_DIGITS);
    }

    /**
     * Format a date according to the active institution locale.
     */
    public static function formatDate(\DateTimeInterface|string $date, string $locale = 'bn', string $format = 'd M Y'): string
    {
        $carbon = $date instanceof \DateTimeInterface
            ? Carbon::instance($date)
            : Carbon::parse($date);

        $formatted = $carbon->copy()->locale($locale)->translatedFormat($format);

        if ($locale === 'bn') {
            return strtr($formatted, array_flip(self::BANGLA_TO_ENGLISH_DIGITS));
        }

        return strtr($formatted, self::BANGLA_TO_ENGLISH_DIGITS);
    }

    /**
     * Translate rendered HTML into strict English (no Bangla) or strict Bangla (no English).
     */
    public static function translateHtml(string $html, string $locale = 'en'): string
    {
        if ($html === '') {
            return $html;
        }

        if ($locale === 'en' && ! preg_match('/[\x{0980}-\x{09FF}]/u', $html)) {
            return $html;
        }

        if ($locale === 'bn' && ! preg_match('/[A-Za-z]/', $html)) {
            return $html;
        }

        // Split into raw-text blocks (<script>, <style>, <textarea>), HTML tags, and text nodes.
        $tokens = preg_split(
            '/(<(?:script|style|textarea)\b[^>]*>.*?<\/(?:script|style|textarea)>|<[^>]+>)/is',
            $html,
            -1,
            PREG_SPLIT_DELIM_CAPTURE
        );

        if ($tokens === false) {
            return $html;
        }

        $result = '';
        $skipDepth = 0;

        foreach ($tokens as $token) {
            if ($token === '') {
                continue;
            }

            if ($token[0] === '<') {
                // Never modify script, style, or textarea blocks.
                if (preg_match('/^<(?:script|style|textarea)\b/i', $token)) {
                    $result .= $token;

                    continue;
                }

                $isClosing = str_starts_with($token, '</');
                $isSelfClosing = str_ends_with($token, '/>') || preg_match('/^<(?:area|base|br|col|embed|hr|img|input|link|meta|param|source|track|wbr|!)/i', $token);

                if ($skipDepth > 0) {
                    if ($isClosing) {
                        $skipDepth--;
                    } elseif (! $isSelfClosing) {
                        $skipDepth++;
                    }
                    $result .= $token;

                    continue;
                }

                if (! $isClosing && ! $isSelfClosing && preg_match('/\bdata-no-translate\b/i', $token)) {
                    $skipDepth = 1;
                    $result .= $token;

                    continue;
                }

                // Translate only safe display attributes inside HTML tags.
                $shouldTranslateAttr = $locale === 'en'
                    ? (bool) preg_match('/[\x{0980}-\x{09FF}]/u', $token)
                    : (bool) preg_match('/[A-Za-z]/', $token);

                if ($shouldTranslateAttr) {
                    $token = preg_replace_callback(
                        '/\b(placeholder|title|aria-label|alt)="([^"]*)"/u',
                        static function (array $matches) use ($locale): string {
                            $decoded = html_entity_decode($matches[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                            $translated = $locale === 'en'
                                ? self::translateToEnglishText($decoded)
                                : self::translateToBanglaText($decoded);

                            return $matches[1].'="'.htmlspecialchars($translated, ENT_QUOTES | ENT_HTML5, 'UTF-8').'"';
                        },
                        $token
                    ) ?? $token;
                }

                $result .= $token;

                continue;
            }

            if ($skipDepth > 0) {
                $result .= $token;

                continue;
            }

            // Regular HTML text node.
            if ($locale === 'en') {
                if (preg_match('/[\x{0980}-\x{09FF}]/u', $token)) {
                    $result .= self::translateToEnglishHtmlNode($token);
                } else {
                    $result .= $token;
                }
            } else {
                if (preg_match('/[A-Za-z]/', $token)) {
                    $result .= self::translateToBanglaHtmlNode($token);
                } else {
                    $result .= $token;
                }
            }
        }

        return $result;
    }

    /**
     * Translate plain text from Bangla to English.
     */
    public static function translateToEnglishText(string $text): string
    {
        $map = self::toEnglishMap();
        $pattern = self::toEnglishPattern();

        if ($pattern !== null && $map !== []) {
            $text = preg_replace_callback(
                $pattern,
                static fn (array $matches): string => $map[$matches[0]] ?? $matches[0],
                $text
            ) ?? $text;
        }

        $text = strtr($text, self::BANGLA_TO_ENGLISH_DIGITS);
        $text = str_replace('৳', 'BDT ', $text);

        return preg_replace('/ {2,}/', ' ', $text) ?? $text;
    }

    /**
     * Translate plain text from English UI strings to pure Bangla.
     */
    public static function translateToBanglaText(string $text): string
    {
        // 1. Strip redundant English parenthetical hints immediately after Bangla text, e.g. "ভর্তি ব্যবস্থাপনা (Admission)"
        $text = preg_replace(
            '/(?<=[\x{0980}-\x{09FF}])\s*\([A-Za-z][A-Za-z0-9\s&\/\-.,]*\)/u',
            '',
            $text
        ) ?? $text;

        // 2. Replace English UI phrases and acronyms while preserving emails and URLs.
        $map = self::toBanglaMap();
        $pattern = self::toBanglaPattern();

        if ($pattern !== null && $map !== []) {
            $text = preg_replace_callback(
                $pattern,
                static fn (array $matches): string => $map[$matches[0]] ?? $matches[0],
                $text
            ) ?? $text;
        }

        return $text;
    }

    /**
     * Reset cached dictionaries and compiled patterns (useful in tests).
     */
    public static function clearCache(): void
    {
        self::$toEnglishMap = null;
        self::$toEnglishPattern = null;
        self::$toBanglaMap = null;
        self::$toBanglaPattern = null;
    }

    /**
     * Translate an HTML text node to English while preserving HTML entities.
     */
    private static function translateToEnglishHtmlNode(string $textNode): string
    {
        $map = self::toEnglishMap();
        $pattern = self::toEnglishPattern();

        if ($pattern !== null && $map !== []) {
            $textNode = preg_replace_callback(
                $pattern,
                static function (array $matches) use ($map): string {
                    $replacement = $map[$matches[0]] ?? $matches[0];

                    return htmlspecialchars($replacement, ENT_NOQUOTES | ENT_HTML5, 'UTF-8');
                },
                $textNode
            ) ?? $textNode;
        }

        $textNode = strtr($textNode, self::BANGLA_TO_ENGLISH_DIGITS);
        $textNode = str_replace('৳', 'BDT ', $textNode);

        return preg_replace('/ {2,}/', ' ', $textNode) ?? $textNode;
    }

    /**
     * Translate an HTML text node to Bangla while preserving HTML entities (&amp;, &bull;, etc.).
     */
    private static function translateToBanglaHtmlNode(string $textNode): string
    {
        // Split out HTML entities so &amp;, &bull;, &nbsp;, &rarr; are never touched.
        $parts = preg_split('/(&(?:#[0-9]+|#x[0-9a-fA-F]+|[A-Za-z][A-Za-z0-9]+);)/', $textNode, -1, PREG_SPLIT_DELIM_CAPTURE);

        if ($parts === false) {
            return $textNode;
        }

        $out = '';

        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }

            if ($part[0] === '&' && str_ends_with($part, ';')) {
                $out .= $part;

                continue;
            }

            $out .= self::translateToBanglaText($part);
        }

        return $out;
    }

    /**
     * Load merged Bangla -> English phrase and word dictionary sorted longest-first.
     *
     * @return array<string, string>
     */
    private static function toEnglishMap(): array
    {
        if (self::$toEnglishMap !== null) {
            return self::$toEnglishMap;
        }

        $merged = [];

        // Load word dictionary first, then overlay phrase dictionary so phrases take precedence.
        foreach ([lang_path('en/institution_words.php'), lang_path('en/institution_phrases.php')] as $path) {
            if (! is_file($path)) {
                continue;
            }

            /** @var mixed $loaded */
            $loaded = require $path;

            if (! is_array($loaded)) {
                continue;
            }

            foreach ($loaded as $key => $value) {
                if (is_string($key) && is_string($value) && $key !== '') {
                    $merged[$key] = $value;
                }
            }
        }

        uksort($merged, static fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        self::$toEnglishMap = $merged;

        return self::$toEnglishMap;
    }

    /**
     * Build a boundary-safe PCRE alternation for Bangla -> English replacement.
     */
    private static function toEnglishPattern(): ?string
    {
        if (self::$toEnglishPattern !== null) {
            return self::$toEnglishPattern;
        }

        $map = self::toEnglishMap();

        if ($map === []) {
            return null;
        }

        $escaped = array_map(
            static fn (string $phrase): string => preg_quote($phrase, '/'),
            array_keys($map)
        );

        // Exclude Bangla letters/vowel signs (0980-09E5, 09F0-09FF) on boundaries while allowing digits and punctuation.
        self::$toEnglishPattern = '/(?<![\x{0980}-\x{09E5}\x{09F0}-\x{09FF}])(?:'.implode('|', $escaped).')(?![\x{0980}-\x{09E5}\x{09F0}-\x{09FF}])/u';

        return self::$toEnglishPattern;
    }

    /**
     * Load English -> Bangla dictionary sorted longest-first.
     *
     * @return array<string, string>
     */
    private static function toBanglaMap(): array
    {
        if (self::$toBanglaMap !== null) {
            return self::$toBanglaMap;
        }

        $path = lang_path('bn/institution_phrases.php');
        $phrases = [];

        if (is_file($path)) {
            /** @var mixed $loaded */
            $loaded = require $path;

            if (is_array($loaded)) {
                foreach ($loaded as $key => $value) {
                    if (is_string($key) && is_string($value) && $key !== '') {
                        $phrases[$key] = $value;
                    }
                }
            }
        }

        uksort($phrases, static fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        self::$toBanglaMap = $phrases;

        return self::$toBanglaMap;
    }

    /**
     * Build a boundary-safe PCRE alternation for English -> Bangla replacement.
     * Protects emails, URLs, and hyphenated codes (e.g. RCS-303).
     */
    private static function toBanglaPattern(): ?string
    {
        if (self::$toBanglaPattern !== null) {
            return self::$toBanglaPattern;
        }

        $map = self::toBanglaMap();

        if ($map === []) {
            return null;
        }

        $escaped = array_map(
            static fn (string $phrase): string => preg_quote($phrase, '/'),
            array_keys($map)
        );

        self::$toBanglaPattern = '/(?<![A-Za-z0-9_@.-])(?:'.implode('|', $escaped).')(?![A-Za-z0-9_@.-])/u';

        return self::$toBanglaPattern;
    }
}
