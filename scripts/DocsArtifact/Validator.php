<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\DocsArtifact;

use DOMElement;
use RuntimeException;
use stdClass;

/**
 * Class Validator
 */
final class Validator
{
    /**
     * @var array<string, Document>
     */
    private array $documents = [];

    /**
     * Constructs Validator
     */
    public function __construct(private readonly Artifact $artifact)
    {
    }

    /**
     * Validates the generated site without writing to it
     */
    public function validate(): void
    {
        $files = $this->artifact->files();
        foreach (Contract::REQUIRED_FILES as $file) {
            if (!in_array($file, $files, true)) {
                throw new RuntimeException("Generated artifact is missing required file: $file");
            }
        }
        foreach (Contract::REQUIRED_LOCAL_ASSETS as $file) {
            if (!in_array($file, $files, true)) {
                throw new RuntimeException("Generated artifact is missing required local asset: $file");
            }
            if (str_ends_with($file, '.svg')) {
                $root = $this->artifact->xml($file, 'Generated identity SVG')->documentElement;
                if (
                    !$root instanceof DOMElement || $root->localName !== 'svg'
                    || $root->namespaceURI !== 'http://www.w3.org/2000/svg'
                ) {
                    throw new RuntimeException("Generated identity SVG has an invalid root: $file");
                }
            }
        }
        Fonts::validate($this->artifact);
        new Stylesheet($this->artifact->read('stylesheets/extra.css'))->validate();
        $routes = $this->publishedRoutes($files);
        $canonical = array_map(
            static fn(string $route): string => Artifact::ROOT.$route,
            ['', ...Contract::CANONICAL_ROUTES]
        );
        foreach ($canonical as $route) {
            if (!isset($routes[$route])) {
                $relative = substr($route, strlen(Artifact::ROOT));
                throw new RuntimeException("Generated artifact is missing canonical route: $relative");
            }
        }
        $this->sitemap($routes);
        $locations = $this->search($routes);
        $descriptions = [];
        foreach ($routes as $route => $file) {
            $document = $this->document($file);
            $this->links($document, $file, $route);
            if (in_array($route, $canonical, true)) {
                $description = $this->metadata($document, $file);
                if ($description === Contract::GENERIC_SITE_DESCRIPTION || isset($descriptions[$description])) {
                    throw new RuntimeException("Generated document description must be page-specific: $file");
                }
                $descriptions[$description] = true;
            }
        }
        $articles = new Articles($this->artifact);
        $articles->notFound($this->document('404.html'));
        $articles->homepage($this->document('index.html'));
        $articles->mail($this->document('components/mail/index.html'));
        $articles->quickStart($this->document('quick-start/index.html'), $locations);
    }

    /**
     * Resolves the page part of a search or sitemap location to a production URL
     */
    private static function publishedLocation(string $location): string
    {
        $parts = Artifact::urlParts($location);
        $path = $parts['path'] ?? '';
        if (isset($parts['scheme']) || isset($parts['host'])) {
            return Artifact::origin($parts).$path;
        }
        if (str_starts_with($path, '/')) {
            return 'https://johnnickell.github.io'.$path;
        }

        return Artifact::ROOT.$path;
    }

    /**
     * Returns published routes indexed by URL
     *
     * @phpstan-param list<string> $files
     * @phpstan-return array<string, string>
     */
    private function publishedRoutes(array $files): array
    {
        $routes = [];
        foreach ($files as $file) {
            if (str_ends_with($file, '.html')) {
                $route = basename($file) === 'index.html' ? substr($file, 0, -strlen('index.html')) : $file;
                $routes[Artifact::ROOT.$route] = $file;
            }
        }

        return $routes;
    }

    /**
     * Checks that sitemap locations resolve to generated production pages
     *
     * @param array<string, string> $routes
     */
    private function sitemap(array $routes): void
    {
        $sitemap = $this->artifact->xml('sitemap.xml', 'Generated sitemap')->documentElement;
        $locations = $sitemap?->getElementsByTagNameNS('*', 'loc');
        if ($locations === null || $locations->length === 0) {
            throw new RuntimeException('Generated sitemap is empty');
        }
        $rootFound = false;
        foreach ($locations as $node) {
            if ($node->childElementCount !== 0) {
                throw new RuntimeException('Generated sitemap location must contain text, not nested elements');
            }
            $location = $node->textContent;
            if (!str_starts_with($location, Artifact::ROOT)) {
                throw new RuntimeException("Generated sitemap location is outside production docs root: $location");
            }
            if (!isset($routes[self::publishedLocation($location)])) {
                throw new RuntimeException("Generated sitemap location does not resolve to output: $location");
            }
            $rootFound = $rootFound || $location === Artifact::ROOT;
        }
        if (!$rootFound) {
            throw new RuntimeException('Generated sitemap is missing the production docs root');
        }
    }

    /**
     * Checks that search index entries resolve to pages and optional IDs
     *
     * @phpstan-param array<string, string> $routes
     * @phpstan-return list<string>
     */
    private function search(array $routes): array
    {
        $search = $this->artifact->json('search/search_index.json', 'Generated search index');
        $entries = $search->docs ?? null;
        if (!is_array($entries) || $entries === []) {
            throw new RuntimeException('Generated search index is empty or malformed');
        }
        $locations = [];
        foreach ($entries as $entry) {
            if (!$entry instanceof stdClass || !is_string($entry->location ?? null)) {
                throw new RuntimeException('Generated search index is empty or malformed');
            }
            $location = $entry->location;
            $file = $routes[self::publishedLocation($location)] ?? null;
            if ($file === null) {
                throw new RuntimeException("Generated search location does not resolve to output: $location");
            }
            $parts = Artifact::urlParts($location);
            $fragment = rawurldecode($parts['fragment'] ?? '');
            if ($fragment !== '' && $this->document($file)->id($fragment) === null) {
                throw new RuntimeException("Generated search location does not resolve to output fragment: $location");
            }
            $locations[] = $location;
        }

        return $locations;
    }

    /**
     * Checks canonical links, local asset paths, hyperlinks and target fragments
     */
    private function links(Document $document, string $file, string $route): void
    {
        $canonical = [];
        $static = $document->attributes('[src]', 'src');
        foreach ($document->elements('link[href][rel]') as $link) {
            $url = $link->getAttribute('href') ?? '';
            $rel = preg_split('/\s+/', $link->getAttribute('rel') ?? '') ?: [];
            if (in_array('canonical', $rel, true)) {
                $canonical[] = $url;
            } elseif (array_intersect(['stylesheet', 'icon', 'preload', 'manifest'], $rel) !== []) {
                $static[] = $url;
            }
        }
        if (basename($file) !== '404.html' && $canonical !== [$route]) {
            $message = 'Generated document must have exactly one route-derived production canonical';
            throw new RuntimeException("$message: $file");
        }
        $urls = [...$document->attributes('[href]', 'href'), ...$document->attributes('[src]', 'src')];
        foreach ($urls as $url) {
            if (
                str_starts_with($url, '/') && !str_starts_with($url, '//')
                && !str_starts_with($url, '/fight-common/')
            ) {
                $message = 'Generated document has root-relative URL outside docs base';
                throw new RuntimeException("$message: $file: $url");
            }
        }
        foreach ($static as $url) {
            $asset = $this->artifact->reference($file, $url, false);
            if ($asset !== null && !is_file($this->artifact->path($asset[0]))) {
                $message = 'Generated document references missing local static asset';
                throw new RuntimeException("$message: $file: $url");
            }
        }
        foreach ($document->attributes('a[href], area[href]', 'href') as $url) {
            $target = $this->artifact->reference($file, $url, true);
            if ($target === null) {
                continue;
            }
            [$page, $fragment] = $target;
            if (!is_file($this->artifact->path($page))) {
                throw new RuntimeException("Generated document links to missing local output: $file: $url");
            }
            if ($fragment !== '' && str_ends_with($page, '.html') && $this->document($page)->id($fragment) === null) {
                throw new RuntimeException("Generated document links to missing local fragment: $file: $url");
            }
        }
    }

    /**
     * Checks page-specific metadata and returns the description for site-wide uniqueness
     */
    private function metadata(Document $document, string $file): string
    {
        $fields = [];
        foreach ($document->elements('meta[content]') as $meta) {
            $name = $meta->getAttribute('name');
            if ($name === null || $name === '') {
                $name = $meta->getAttribute('property');
            }
            if ($name !== null) {
                $fields[$name][] = $meta->getAttribute('content') ?? '';
            }
        }
        foreach (['description', 'og:description', 'og:title', 'og:image', 'twitter:card', 'twitter:image'] as $name) {
            $values = $fields[$name] ?? [];
            if (count($values) !== 1 || preg_match('/\S/u', $values[0]) !== 1) {
                $message = 'Generated document must have exactly one non-empty metadata value';
                throw new RuntimeException("$message: $file: $name");
            }
        }
        $description = $fields['description'][0];
        if ($fields['og:description'][0] !== $description) {
            throw new RuntimeException("Generated document Open Graph description differs from its description: $file");
        }
        $image = Artifact::ROOT.'assets/identity/fight-common-social-1280x640.png';
        if ($fields['og:image'][0] !== $image || $fields['twitter:image'][0] !== $image) {
            throw new RuntimeException("Generated document must use the canonical Fight Common social card: $file");
        }
        if ($fields['twitter:card'][0] !== 'summary_large_image') {
            throw new RuntimeException("Generated document must use a large-image Twitter card: $file");
        }

        return $description;
    }

    /**
     * Parses each referenced document at most once
     */
    private function document(string $file): Document
    {
        return $this->documents[$file] ??= new Document($this->artifact->read($file), $file);
    }
}
