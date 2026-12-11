<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\DocsArtifact;

use RuntimeException;

/**
 * Class Stylesheet
 */
final readonly class Stylesheet
{
    /**
     * @var list<array{list<string>, array<string, string>}>
     */
    private array $rules;

    /**
     * Constructs Stylesheet
     */
    public function __construct(string $source)
    {
        $tokens = preg_split(
            '~(/\*.*?\*/|"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'|\\\\.|[{}();,:\[\]])~s',
            $source,
            flags: PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY
        );
        if ($tokens === false) {
            throw new RuntimeException('Generated stylesheet cannot be tokenized');
        }
        $position = 0;
        $this->rules = self::parseRules($tokens, $position);
    }

    /**
     * Checks control dimensions, footer rules and contrast in both palettes
     */
    public function validate(): void
    {
        if (!$this->hasRule([Contract::COPY_CONTROL_SELECTOR], Contract::COPY_CONTROL_DECLARATIONS)) {
            throw new RuntimeException('Generated stylesheet is missing approved copy control sizing');
        }
        if (!$this->hasRule(Contract::NATIVE_CONTROL_SELECTORS, Contract::NATIVE_CONTROL_DECLARATIONS)) {
            throw new RuntimeException(
                'Generated stylesheet is missing 44px native control targets across reviewed viewports'
            );
        }
        foreach (Contract::FOOTER_RULES as [$selectors, $declarations]) {
            if (!$this->hasRule($selectors, $declarations)) {
                throw new RuntimeException('Generated stylesheet is missing footer-local dark-surface styles');
            }
        }
        $materialSpecificity = self::specificity(Contract::MATERIAL_FOOTER_LINK_SELECTOR);
        if (self::specificity(Contract::FOOTER_LINK_SELECTOR) <= $materialSpecificity) {
            throw new RuntimeException(
                'Generated stylesheet footer link selector does not outrank pinned Material selector'
            );
        }
        if (!$this->hasRule([Contract::FOOTER_LINK_SELECTOR], ['color' => 'var(--fight-footer-link)'])) {
            throw new RuntimeException('Generated stylesheet is missing a footer link rule that outranks Material');
        }
        $focus = ['outline-color' => 'var(--fight-footer-focus)'];
        if (!$this->hasRule(Contract::FOCUSED_FOOTER_LINK_SELECTORS, $focus)) {
            throw new RuntimeException(
                'Generated stylesheet is missing a focused footer link rule that outranks Material'
            );
        }
        foreach ([Contract::FOOTER_DEFAULT_TOKEN_SELECTORS, Contract::FOOTER_SLATE_TOKEN_SELECTORS] as $selectors) {
            $tokens = $this->footerTokens($selectors);
            $surface = $tokens['--fight-footer-surface'];
            if (self::contrast($tokens['--fight-footer-link'], $surface) < 4.5) {
                throw new RuntimeException('Generated stylesheet footer link contrast is below 4.5:1');
            }
            if (self::contrast($tokens['--fight-footer-focus'], $surface) < 3) {
                throw new RuntimeException('Generated stylesheet footer focus contrast is below 3:1');
            }
        }
    }

    /**
     * Reads the generated stylesheet's rules without counting conditional declarations as global rules
     *
     * @phpstan-param list<string> $tokens
     * @phpstan-return list<array{list<string>, array<string, string>}>
     */
    private static function parseRules(array $tokens, int &$position, bool $nested = false): array
    {
        $rules = [];
        while (isset($tokens[$position])) {
            $selectors = self::readList($tokens, $position, ',', ['{', '}', ';']);
            $delimiter = $tokens[$position] ?? null;
            if ($selectors === [''] && ($delimiter === null || ($nested && $delimiter === '}'))) {
                break;
            }
            if (str_starts_with($selectors[0], '@')) {
                self::parseAtRule($tokens, $position, $selectors);
                continue;
            }
            if ($delimiter !== '{' || in_array('', $selectors, true)) {
                throw new RuntimeException('Generated stylesheet contains a malformed rule');
            }
            $position++;
            $rules[] = [$selectors, self::declarations($tokens, $position)];
            if (($tokens[$position] ?? null) !== '}') {
                throw new RuntimeException('Generated stylesheet contains an unterminated rule');
            }
            $position++;
        }

        return $rules;
    }

    /**
     * Checks at-rule structure without returning any nested declarations as top-level styles
     *
     * @phpstan-param list<string> $tokens
     * @phpstan-param non-empty-list<string> $prelude
     */
    private static function parseAtRule(array $tokens, int &$position, array $prelude): void
    {
        if (preg_match('/\A@(-?[a-z_][a-z0-9_-]*)/i', $prelude[0], $match) !== 1 || in_array('', $prelude, true)) {
            throw new RuntimeException('Generated stylesheet contains a malformed at-rule');
        }
        $name = strtolower($match[1]);
        $group = in_array($name, [
            'media', 'supports', 'layer', 'container', 'scope', 'starting-style', 'keyframes', '-webkit-keyframes'
        ], true);
        $declarationBlock = in_array($name, ['font-face', 'property', 'counter-style', 'font-palette-values'], true);
        $delimiter = $tokens[$position] ?? null;
        if ($delimiter === ';' && (!$group || $name === 'layer') && !$declarationBlock) {
            $position++;

            return;
        }
        if (
            $delimiter !== '{'
            || ($name === 'font-face' && (count($prelude) !== 1 || strcasecmp($prelude[0], '@font-face') !== 0))
            || (in_array($name, ['media', 'supports'], true) && strcasecmp($prelude[0], '@'.$name) === 0)
        ) {
            throw new RuntimeException('Generated stylesheet contains a malformed at-rule');
        }
        $position++;
        if ($group) {
            self::parseRules($tokens, $position, true);
        } elseif ($declarationBlock) {
            self::declarations($tokens, $position);
        } else {
            // Other at-rules have their own grammar; check balanced component values only.
            self::readList($tokens, $position, '', ['}'], true);
        }
        if (($tokens[$position] ?? null) !== '}') {
            throw new RuntimeException('Generated stylesheet contains an unterminated rule');
        }
        $position++;
    }

    /**
     * Reads declarations and keeps the last value for each name
     *
     * @phpstan-param list<string> $tokens
     * @phpstan-return array<string, string>
     */
    private static function declarations(array $tokens, int &$position): array
    {
        $declarations = [];
        foreach (self::readList($tokens, $position, ';', ['}']) as $declaration) {
            if ($declaration === '') {
                continue;
            }
            $pair = explode(':', $declaration, 2);
            if (count($pair) !== 2 || preg_match('/\A-?[a-z-][a-z0-9-]*\z/i', trim($pair[0])) !== 1) {
                throw new RuntimeException('Generated stylesheet contains a malformed declaration');
            }
            $declarations[trim($pair[0])] = trim($pair[1]);
        }

        return $declarations;
    }

    /**
     * Reads tokens only at the current nesting level, not inside strings, functions or attributes
     *
     * @phpstan-param list<string> $tokens
     * @phpstan-param list<string> $end
     * @phpstan-return non-empty-list<string>
     */
    private static function readList(
        array $tokens,
        int &$position,
        string $separator,
        array $end,
        bool $componentBlock = false
    ): array {
        $items = [];
        $stack = [];
        $value = '';
        while (isset($tokens[$position])) {
            $token = $tokens[$position];
            if ($stack === [] && in_array($token, $end, true)) {
                break;
            }
            $position++;
            if (str_starts_with($token, '/*') && str_ends_with($token, '*/')) {
                continue;
            }
            if ($stack === [] && $token === $separator) {
                $items[] = self::normalize($value, $separator);
                $value = '';
                continue;
            }
            if ($componentBlock && $token === '{') {
                $stack[] = '}';
            } elseif ($token === '(' || $token === '[') {
                $stack[] = $token === '(' ? ')' : ']';
            } elseif ($token === ')' || $token === ']' || ($componentBlock && $token === '}')) {
                if (array_pop($stack) !== $token) {
                    throw new RuntimeException('Generated stylesheet contains unbalanced syntax');
                }
            } elseif ($token === '{' || $token === '}' || self::hasBrokenToken($token)) {
                throw new RuntimeException('Generated stylesheet contains unbalanced syntax');
            }
            $value .= $token;
        }
        if ($stack !== []) {
            throw new RuntimeException('Generated stylesheet contains unbalanced syntax');
        }
        $items[] = self::normalize($value, $separator);

        return $items;
    }

    /**
     * Rejects the unterminated comments and strings left behind by tokenization
     */
    private static function hasBrokenToken(string $token): bool
    {
        $first = $token[0];
        if ($first === '"' || $first === "'") {
            return strlen($token) < 2 || !str_ends_with($token, $first);
        }
        if ($first === '\\' && strlen($token) === 2) {
            return false;
        }

        return str_contains($token, '/*') || str_contains($token, '"') || str_contains($token, "'");
    }

    /**
     * Normalizes selector whitespace while preserving declaration values
     */
    private static function normalize(string $value, string $separator): string
    {
        return trim($separator === ',' ? (preg_replace('/\s+/u', ' ', $value) ?? '') : $value);
    }

    /**
     * Counts ID, class/attribute/pseudo-class and type components of fixed footer selectors
     *
     * @return array{int, int, int}
     */
    private static function specificity(string $selector): array
    {
        return [
            (int) preg_match_all('/#[A-Za-z_][A-Za-z0-9_-]*/', $selector),
            (int) preg_match_all('/\.[A-Za-z_][A-Za-z0-9_-]*|\[[^]]+\]|:(?!:)[A-Za-z_][A-Za-z0-9_-]*/', $selector),
            (int) preg_match_all('/(?<![.#\w-])[A-Za-z][A-Za-z0-9-]*/', $selector)
        ];
    }

    /**
     * Computes the contrast ratio from the two relative luminances
     */
    private static function contrast(string $foreground, string $background): float
    {
        $first = self::luminance($foreground);
        $second = self::luminance($background);

        return (max($first, $second) + 0.05) / (min($first, $second) + 0.05);
    }

    /**
     * Converts a six-digit sRGB color to relative luminance
     */
    private static function luminance(string $color): float
    {
        if (preg_match('/\A#[0-9a-f]{6}\z/i', $color) !== 1) {
            throw new RuntimeException("Generated stylesheet footer token is not a six-digit color: $color");
        }
        $luminance = 0.0;
        foreach ([1 => 0.2126, 3 => 0.7152, 5 => 0.0722] as $offset => $weight) {
            $channel = hexdec(substr($color, $offset, 2)) / 255;
            $linear = $channel <= 0.04045 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
            $luminance += $linear * $weight;
        }

        return $luminance;
    }

    /**
     * Checks for a single rule with all required selectors and declarations
     *
     * @phpstan-param list<string> $selectors
     * @phpstan-param array<string, string> $declarations
     */
    private function hasRule(array $selectors, array $declarations): bool
    {
        foreach ($this->rules as [$actualSelectors, $actualDeclarations]) {
            if (
                array_diff($selectors, $actualSelectors) === []
                && array_diff_assoc($declarations, $actualDeclarations) === []
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns the four footer tokens from one matching rule
     *
     * @phpstan-param list<string> $selectors
     * @phpstan-return array<string, string>
     */
    private function footerTokens(array $selectors): array
    {
        $required = array_fill_keys(Contract::FOOTER_TOKEN_NAMES, true);
        foreach ($this->rules as [$actualSelectors, $declarations]) {
            $tokens = array_intersect_key($declarations, $required);
            if (array_diff($selectors, $actualSelectors) === [] && count($tokens) === count($required)) {
                return $tokens;
            }
        }

        throw new RuntimeException('Generated stylesheet is missing footer-local dark-surface tokens');
    }
}
