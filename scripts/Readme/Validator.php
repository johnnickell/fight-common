<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\Readme;

use Dom\Element;
use Dom\HTMLDocument;
use RuntimeException;

/**
 * Class Validator
 */
final class Validator
{
    private const string SITE = 'https://johnnickell.github.io/fight-common/';
    private const string REPOSITORY = 'https://github.com/johnnickell/fight-common';
    private const string TEST_WORKFLOW = self::REPOSITORY.'/actions/workflows/tests.yml';
    private const string RELEASE_API = 'https://api.github.com/repos/johnnickell/fight-common/releases/latest';
    private const string PHP_BADGE = 'https://img.shields.io/badge/php-8.5%2B-8892BF.svg?logo=php&logoColor=white';
    private const array BADGES = [
        ['Tests', self::TEST_WORKFLOW.'/badge.svg?branch=main', self::TEST_WORKFLOW],
        ['PHP 8.5+', self::PHP_BADGE, 'https://www.php.net/'],
        ['License: MIT', 'https://img.shields.io/badge/license-MIT-blue.svg', 'LICENSE']
    ];
    private const string DARK = 'docs/assets/identity/fight-common-readme-dark.svg';
    private const string LIGHT = 'docs/assets/identity/fight-common-readme-light.svg';
    private const array ROUTES = [
        'Quick Start'              => self::SITE.'quick-start/',
        'Architecture'             => self::SITE.'architecture/',
        'Components'               => self::SITE.'#component-atlas',
        'Frameworks'               => self::SITE.'frameworks/framework-support/',
        'JSend compatibility'      => self::SITE.'components/validation/',
        'MCP foundation migration' => 'docs/maintenance/mcp-foundation-namespaces.md',
        'MCP aggregate migration'  => 'docs/mcp-namespaces.md#approved-aggregate-alignment-target',
        'Contributing'             => self::SITE.'maintenance/contributing/',
        'Repository'               => self::REPOSITORY,
        'Source'                   => self::REPOSITORY.'/tree/main/src',
        'Changelog'                => 'CHANGELOG.md',
        'License'                  => 'LICENSE'
    ];
    private const array ROUTE_SOURCES = [
        self::SITE.'quick-start/'                  => 'docs/quick-start/index.md',
        self::SITE.'architecture/'                 => 'docs/architecture/index.md',
        self::SITE.'#component-atlas'              => 'docs/README.md',
        self::SITE.'frameworks/framework-support/' => 'docs/frameworks/framework-support/index.md',
        self::SITE.'maintenance/contributing/'     => 'docs/maintenance/contributing/index.md',
        self::SITE.'components/validation/'        => 'docs/components/validation/index.md'
    ];

    /**
     * Validates repository inputs and returns the checked README HTML
     */
    public function validate(string $directory): string
    {
        $root = realpath($directory);
        if ($root === false || !is_file($root.'/README.md')) {
            throw new RuntimeException('Repository is missing README.md');
        }
        $source = $this->read($root.'/README.md');
        $this->validateRawHtml($source);
        $html = Markdown::render($root.'/README.md');
        $document = Markdown::document($html);
        $this->validateIdentity($root, $document, $html);
        $this->validateBadges($source, $document);
        $targets = $this->validateTargets($root, $document);
        $this->validateContent($root, $source, $targets);

        return $html;
    }

    /**
     * Reads a local repository input as UTF-8
     */
    private function read(string $path): string
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException("Cannot read README validation input: $path");
        }
        $source = file_get_contents($path);
        if ($source === false || preg_match('//u', $source) !== 1) {
            throw new RuntimeException("Cannot read README validation input as UTF-8: $path");
        }

        return str_replace(["\r\n", "\r"], "\n", $source);
    }

    /**
     * Checks the raw HTML allowlist separately from the rendered content
     */
    private function validateRawHtml(string $source): void
    {
        preg_match_all('/<\s*\/?\s*([A-Za-z][A-Za-z0-9-]*)\b[^>]*>/', $source, $matches);
        $unsupported = array_unique(array_diff(array_map(strtolower(...), $matches[1]), ['picture', 'source', 'img']));
        sort($unsupported, SORT_STRING);
        if ($unsupported !== []) {
            $tags = implode(', ', $unsupported);
            throw new RuntimeException("README raw HTML is limited to picture, source, and img; found: $tags");
        }
        if (preg_match_all('/<\s*picture\b/i', $source) !== 1) {
            throw new RuntimeException('README must contain exactly one themed identity picture');
        }
        if (preg_match_all('/<\s*source\b/i', $source) !== 1 || preg_match_all('/<\s*img\b/i', $source) !== 1) {
            throw new RuntimeException('README themed identity picture must contain one source and one fallback image');
        }
        if (preg_match('/<picture([^>]*)>/i', $source, $picture) !== 1 || trim($picture[1]) !== '') {
            throw new RuntimeException('README identity picture does not allow presentation attributes');
        }
        $this->validateRawIdentityAttributes($source);
    }

    /**
     * Rejects conflicting identity attributes before the DOM discards duplicate values
     */
    private function validateRawIdentityAttributes(string $source): void
    {
        preg_match_all('/<(?:source|img)(?=[ \t\n\f\/>])/i', $source, $identityTags, PREG_OFFSET_CAPTURE);
        // Walk each start tag in order so quoted values cannot be mistaken for attributes or tag endings.
        $attributePattern = <<<'REGEX'
            ~\G [ \t\n\f/]* (=?[^ \t\n\f/>=]+)
            (?: [ \t\n\f]* = [ \t\n\f]* (?: "([^"]*)" | '([^']*)' | ([^ \t\n\f>]*) ) )?~x
            REGEX;
        foreach ($identityTags[0] as [$openingTag, $offset]) {
            preg_match_all(
                $attributePattern,
                $source,
                $attributes,
                PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL,
                $offset + strlen($openingTag)
            );
            $values = [];
            foreach ($attributes as [, $name, $doubleQuoted, $singleQuoted, $unquoted]) {
                $name = strtolower($name);
                $value = html_entity_decode(
                    $doubleQuoted ?? $singleQuoted ?? $unquoted ?? '',
                    ENT_QUOTES | ENT_HTML5,
                    'UTF-8'
                );
                if (isset($values[$name]) && $values[$name] !== $value) {
                    $tag = strtolower(substr($openingTag, 1));
                    throw new RuntimeException("README $tag has conflicting duplicate attribute: $name");
                }
                $values[$name] = $value;
            }
        }
    }

    /**
     * Validates the rendered picture, source and accessible fallback
     */
    private function validateIdentity(string $root, HTMLDocument $document, string $html): void
    {
        $picture = $document->getElementsByTagName('picture')->item(0);
        $themeSource = $document->getElementsByTagName('source')->item(0);
        if (
            $picture === null || $themeSource === null || $themeSource->parentElement !== $picture
            || $themeSource->getAttribute('media') !== '(prefers-color-scheme: dark)'
            || $themeSource->getAttribute('srcset') !== self::DARK
        ) {
            throw new RuntimeException('README dark-theme identity source must be '.self::DARK);
        }
        $this->validateAttributes($themeSource, ['media', 'srcset'], 'dark-theme identity source');
        $fallbackImages = [];
        foreach ($document->getElementsByTagName('img') as $image) {
            if (in_array($image->getAttribute('src'), [self::LIGHT, self::DARK], true)) {
                $fallbackImages[] = $image;
            }
        }
        if (
            count($fallbackImages) !== 1 || $fallbackImages[0]->parentElement !== $picture
            || $fallbackImages[0]->getAttribute('src') !== self::LIGHT
        ) {
            throw new RuntimeException('README fallback identity image must be '.self::LIGHT);
        }
        $fallback = $fallbackImages[0];
        $alternative = $this->fallbackAlternative($fallback, $html);
        // Match Python str.strip(): Unicode separators, ASCII whitespace and the extra control separators.
        $whitespace = '[\p{Z}\x{0009}-\x{000D}\x{001C}-\x{001F}\x{0085}]';
        $alternative = preg_replace("/\A$whitespace+|$whitespace+\z/u", '', $alternative) ?? '';
        if (preg_match('/^.{20}/us', $alternative) !== 1 || !str_contains($alternative, 'Fight Common')) {
            throw new RuntimeException('README identity fallback needs meaningful alternative text');
        }
        if ($fallback->getAttribute('width') !== '720') {
            throw new RuntimeException('README identity fallback must preserve the canonical 720px intrinsic width');
        }
        $this->validateAttributes($fallback, ['alt', 'src', 'width'], 'identity fallback');
        foreach ([self::DARK, self::LIGHT] as $asset) {
            if (!is_file($root.'/'.$asset)) {
                throw new RuntimeException("README identity asset does not exist: $asset");
            }
        }
    }

    /**
     * Returns the DOM alternative text with numeric references discarded by Python excluded
     */
    private function fallbackAlternative(Element $fallback, string $html): string
    {
        $alternative = $fallback->getAttribute('alt') ?? '';
        if (!str_contains($html, '&#')) {
            return $alternative;
        }
        // Leave a marker until after parsing: deleting a reference early could join its neighbors into another one.
        $markerBody = '!';
        while (str_contains($alternative, '~'.$markerBody.'+')) {
            $markerBody .= '!';
        }
        $marker = '~'.$markerBody.'+';
        $probe = preg_replace_callback(
            <<<'REGEX'
                ~<img(?=[ \t\r\n\f/>])(?:[^"'<>]++|"[^"]*"|'[^']*')*+(?:>|(?=<))~i
                REGEX,
            fn (array $tag): string => preg_replace_callback(
                '/&#(?:x[\da-f]+|\d+);?/i',
                fn (array $ref): string => $this->discardsNumericReference($ref[0]) ? $marker : $ref[0],
                $tag[0]
            ) ?? $tag[0],
            $html
        );
        if ($probe === null || $probe === $html) {
            return $alternative;
        }
        $image = Markdown::document($probe)->querySelector('picture img[src="'.self::LIGHT.'"]');

        return str_replace($marker, '', $image?->getAttribute('alt') ?? '');
    }

    /**
     * Identifies numeric references that Python html.unescape drops rather than maps or replaces
     */
    private function discardsNumericReference(string $reference): bool
    {
        $digits = substr($reference, 2);
        $codepoint = strtolower($digits[0]) === 'x' ? intval(substr($digits, 1), 16) : intval($digits, 10);

        return ($codepoint >= 1 && $codepoint <= 8) || $codepoint === 11
            || ($codepoint >= 14 && $codepoint <= 31) || $codepoint === 127
            || ($codepoint >= 0xFDD0 && $codepoint <= 0xFDEF)
            || ($codepoint <= 0x10FFFF && ($codepoint & 0xFFFF) >= 0xFFFE);
    }

    /**
     * Checks the exact allowed attributes regardless of their source order
     *
     * @phpstan-param list<string> $expected
     */
    private function validateAttributes(Element $element, array $expected, string $label): void
    {
        $attributes = $element->getAttributeNames();
        sort($attributes, SORT_STRING);
        if ($attributes !== $expected) {
            throw new RuntimeException("README $label has unsupported attributes");
        }
    }

    /**
     * Validates badge Markdown and its actual rendered image links
     */
    private function validateBadges(string $source, HTMLDocument $document): void
    {
        $images = $document->getElementsByTagName('img');
        // Follow GitHub's selected stable release rather than ordering releases independently.
        $stableBadge = 'https://img.shields.io/badge/dynamic/json?url='.rawurlencode(self::RELEASE_API);
        $stableBadge .= '&query=%24.tag_name&label=Stable%20release';
        $badges = [...self::BADGES, ['Stable release', $stableBadge, self::REPOSITORY.'/releases/latest']];
        foreach ($badges as [$alternative, $imageUrl, $target]) {
            $matches = 0;
            foreach ($images as $image) {
                if (
                    $image->getAttribute('alt') === $alternative && $image->getAttribute('src') === $imageUrl
                    && $image->closest('a')?->getAttribute('href') === $target
                ) {
                    $matches++;
                }
            }
            if (substr_count($source, "[![$alternative]($imageUrl)]($target)") !== 1 || $matches !== 1) {
                throw new RuntimeException("README must contain exactly one correctly linked $alternative badge");
            }
        }
        if ($images->length !== count($badges) + 1 || substr_count($source, '![') !== count($badges)) {
            $badgeNames = 'Tests, PHP 8.5+, MIT, and Stable release';
            throw new RuntimeException("README must contain only the $badgeNames badges plus its identity image");
        }
    }

    /**
     * Checks rendered link targets and image references without accessing the network
     *
     * @phpstan-return list<string>
     */
    private function validateTargets(string $root, HTMLDocument $document): array
    {
        $targets = [];
        foreach ($document->getElementsByTagName('a') as $link) {
            $target = $link->getAttribute('href') ?? '';
            $targets[] = $target;
            $this->validateHttpsAuthority($target);
            $url = parse_url($target);
            if (
                $url === false || (isset($url['scheme']) && strtolower($url['scheme']) !== 'https')
                || str_starts_with($target, '/')
            ) {
                throw new RuntimeException('README links must use HTTPS or repository-relative targets');
            }
            if (isset($url['scheme'])) {
                continue;
            }
            $path = rawurldecode($url['path'] ?? '');
            $fragment = $url['fragment'] ?? '';
            $headingIds = [];
            if ($path === '') {
                $headingIds = Markdown::headingIds($document);
            } else {
                $resolved = $this->resolveLocalTarget($root, $path, $target);
                if ($fragment !== '') {
                    $headingIds = Markdown::fileHeadingIds($resolved);
                }
            }
            if ($fragment !== '' && !in_array($fragment, $headingIds, true)) {
                throw new RuntimeException("README link fragment does not exist: $target");
            }
        }
        foreach ($document->getElementsByTagName('img') as $image) {
            $source = $image->getAttribute('src') ?? '';
            $url = parse_url($source);
            if ($url === false || (isset($url['scheme']) && strtolower($url['scheme']) !== 'https')) {
                throw new RuntimeException('README images must use HTTPS or repository-relative targets');
            }
            if (!isset($url['scheme']) && !is_file($root.'/'.rawurldecode($url['path'] ?? ''))) {
                throw new RuntimeException("README image target does not exist: $source");
            }
        }

        return $targets;
    }

    /**
     * Resolves a decoded local link path within the repository
     */
    private function resolveLocalTarget(string $root, string $path, string $target): string
    {
        if (str_contains($path, "\0")) {
            throw new RuntimeException("README link target does not exist: $path");
        }
        if (str_starts_with($path, '/')) {
            throw new RuntimeException("README link escapes the repository: $target");
        }
        // Resolve URL dot segments before asking the filesystem about the remaining path.
        $segments = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                if ($segments === []) {
                    throw new RuntimeException("README link escapes the repository: $target");
                }
                array_pop($segments);
                continue;
            }
            $segments[] = $segment;
        }
        $resolved = realpath($root.'/'.implode('/', $segments));
        if ($resolved === false) {
            throw new RuntimeException("README link target does not exist: $path");
        }
        if ($resolved !== $root && !str_starts_with($resolved, $root.'/')) {
            throw new RuntimeException("README link escapes the repository: $target");
        }

        return $resolved;
    }

    /**
     * Validates the raw HTTPS link authority before parsing the URL
     */
    private function validateHttpsAuthority(string $target): void
    {
        // parse_url() can lose brackets or reject the URL before exposing its host.
        if (preg_match('~\Ahttps://([^/?#]*)~i', $target, $authority) !== 1) {
            return;
        }
        // These non-ASCII characters introduce / ? # @ or : under NFKC, changing how the authority is split.
        $delimiters = '/
            [\x{2047}-\x{2049}\x{2100}\x{2101}\x{2105}\x{2106}\x{2A74}]
            |[\x{FE13}\x{FE16}\x{FE55}\x{FE56}\x{FE5F}\x{FE6B}\x{FF03}\x{FF0F}\x{FF1A}\x{FF1F}\x{FF20}]
        /ux';
        if (preg_match($delimiters, $authority[1]) === 1) {
            throw new RuntimeException("README link has an invalid HTTPS authority: $target");
        }
        $hostAndPort = $authority[1];
        $userInfoEnd = strrpos($hostAndPort, '@');
        if ($userInfoEnd !== false) {
            $hostAndPort = substr($hostAndPort, $userInfoEnd + 1);
        }
        if (strpbrk($hostAndPort, '[]') === false) {
            return;
        }
        if (preg_match('/\A\[([^\[\]]+)\](?::[^\[\]]*)?\z/', $hostAndPort, $host) === 1) {
            $literal = $host[1];
            if (preg_match('/\Av[0-9a-f]+\.[a-z0-9._~!$&\'()*+,;=:\-]+\z/i', $literal) === 1) {
                return;
            }
            $addressAndZone = explode('%', $literal);
            if (
                count($addressAndZone) <= 2 && ($addressAndZone[1] ?? null) !== ''
                && filter_var($addressAndZone[0], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false
            ) {
                return;
            }
        }

        throw new RuntimeException("README link has an invalid bracketed HTTPS host: $target");
    }

    /**
     * Checks canonical content and mirrored documentation inputs
     *
     * @phpstan-param list<string> $targets
     */
    private function validateContent(string $root, string $source, array $targets): void
    {
        $package = json_decode($this->read($root.'/composer.json'), true, flags: JSON_THROW_ON_ERROR);
        if (
            !is_array($package) || ($package['name'] ?? null) !== 'johnnickell/fight-common'
            || ($package['require']['php'] ?? null) !== '>=8.5'
        ) {
            throw new RuntimeException('README package identity must agree with composer.json');
        }
        if (!str_contains($this->read($root.'/mkdocs.yml'), 'site_url: '.self::SITE)) {
            throw new RuntimeException('README production routes must agree with mkdocs.yml');
        }
        $heading = strpos($source, '# Fight Common');
        if (
            !str_starts_with($source, '<picture>') || $heading === false
            || preg_match('/^.{0,500}$/us', substr($source, 0, $heading)) !== 1
        ) {
            throw new RuntimeException('README must identify Fight Common immediately');
        }
        if (substr_count($source, 'composer require johnnickell/fight-common') !== 1) {
            throw new RuntimeException('README must contain the exact shortest Composer installation command once');
        }
        if (!str_contains($source, 'Adapter → Application → Domain')) {
            $direction = 'Adapter → Application → Domain';
            throw new RuntimeException("README must explain the inward $direction dependency direction");
        }
        foreach (self::ROUTES as $label => $route) {
            if (!in_array($route, $targets, true)) {
                throw new RuntimeException("README is missing the canonical $label route");
            }
        }
        if (!str_contains($source, '[MIT License](LICENSE)')) {
            throw new RuntimeException('README is missing the canonical License route');
        }
        foreach (self::ROUTE_SOURCES as $route => $path) {
            if (!is_file($root.'/'.$path)) {
                throw new RuntimeException("README production route has no canonical documentation source: $route");
            }
        }
        if (!in_array('component-atlas', Markdown::fileHeadingIds($root.'/docs/README.md'), true)) {
            throw new RuntimeException('README Component Atlas route has no canonical documentation fragment');
        }
        if (
            str_contains($source, 'DoctrineTransactionalUnitOfWork')
            || str_contains($source, 'deprecated 1.x compatibility')
        ) {
            throw new RuntimeException('README duplicates detailed repository-guide semantics');
        }
        if (!str_contains($source, 'Copyright © 2026 John Nickell')) {
            throw new RuntimeException('README is missing its copyright signal');
        }
    }
}
