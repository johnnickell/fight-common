<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\DocsArtifact;

use Dom\Element;
use RuntimeException;

/**
 * Class Articles
 */
final readonly class Articles
{
    /**
     * Constructs Articles
     */
    public function __construct(private Artifact $artifact)
    {
    }

    /**
     * Checks the 404 return and dark-surface identity
     */
    public function notFound(Document $document): void
    {
        if (!in_array(Artifact::ROOT, $document->attributes('a[href]', 'href'), true)) {
            throw new RuntimeException('Generated 404 page is missing a return link to the production docs root');
        }
        $this->identity($document, '404.html', 'img.atlas-not-found__mark', 'dark', '404 page');
    }

    /**
     * Checks homepage content, route links, ownership rails and identity placement
     */
    public function homepage(Document $document): void
    {
        foreach (['light', 'dark'] as $surface) {
            $mark = "img.atlas-header__mark--$surface";
            $this->identity($document, 'index.html', ".md-header__button.md-logo $mark", $surface, 'homepage header');
            $this->identity($document, 'index.html', ".md-nav__button.md-logo $mark", $surface, 'homepage drawer');
        }
        $this->identity($document, 'index.html', 'footer img.atlas-footer__mark', 'dark', 'homepage footer');
        self::requireText($document, 'homepage', Contract::HOMEPAGE_TEXT);
        $links = $document->attributes('a[href]', 'href');
        $routes = ['architecture/', 'quick-start/', '#component-atlas'];
        array_push($routes, ...array_column(Contract::HOMEPAGE_OWNERSHIP_RAILS, 0));
        foreach ($routes as $route) {
            if (!in_array($route, $links, true)) {
                throw new RuntimeException("Generated homepage is missing direct component route: $route");
            }
        }
        foreach (Contract::HOMEPAGE_OWNERSHIP_RAILS as [$route, $component, $ownership]) {
            if (!$this->ownershipRail($document, $route, $component, $ownership)) {
                throw new RuntimeException("Generated homepage is missing complete ownership rail: $component");
            }
        }
    }

    /**
     * Checks the required Mail shell, headings, local navigation and configuration controls
     */
    public function mail(Document $document): void
    {
        self::requireText($document, 'Mail article', Contract::MAIL_ARTICLE_TEXT);
        foreach (Contract::MAIL_ARTICLE_CLASSES as $class) {
            if ($document->html->querySelector('.'.$class) === null) {
                throw new RuntimeException("Generated Mail article is missing required shell element: $class");
            }
        }
        foreach (Contract::MAIL_ARTICLE_ANCHORS as $anchor) {
            if ($document->id($anchor) === null) {
                throw new RuntimeException("Generated Mail article is missing required article anchor: #$anchor");
            }
        }
        $this->mailTitleOrder($document);
        $this->mailHeadings($document);
        $script = $this->artifact->read('javascripts/atlas-article-accessibility.js');
        if ($document->html->querySelector('h1#mail[data-atlas-article-start][tabindex="-1"]') === null) {
            throw new RuntimeException('Generated Mail skip navigation must target the focusable article start');
        }
        $required = [
            '[data-atlas-article-start]',
            '[data-md-component="skip"] .md-skip',
            'skip.href = `#${articleStart.id}`',
            'articleStart.focus()'
        ];
        foreach ($required as $behavior) {
            if (!str_contains($script, $behavior)) {
                throw new RuntimeException('Generated Mail skip navigation must target the focusable article start');
            }
        }
        $this->mailTabs($document);
    }

    /**
     * Checks Quick Start copy configuration, executable examples and navigation
     *
     * @phpstan-param list<string> $searchLocations
     */
    public function quickStart(Document $document, array $searchLocations): void
    {
        self::requireText($document, 'Quick Start article', [
            Contract::QUICK_START_INSTALLATION_COMMAND,
            Contract::QUICK_START_EXPECTED_OUTPUT
        ]);
        if (!str_contains(Document::text($document->html), 'still being prepared for that release')) {
            throw new RuntimeException(
                'Generated Quick Start article must identify the starter repositories as pre-1.0 previews'
            );
        }
        $links = $document->attributes('a[href], area[href]', 'href');
        foreach (Contract::QUICK_START_FRAMEWORK_REPOSITORIES as $repository) {
            if (!in_array($repository, $links, true)) {
                $message = 'Generated Quick Start article is missing framework starter route';
                throw new RuntimeException("$message: $repository");
            }
        }
        foreach (Contract::QUICK_START_ARTICLE_ANCHORS as $anchor) {
            if ($document->id($anchor) === null) {
                $message = 'Generated Quick Start article is missing required article anchor';
                throw new RuntimeException("$message: #$anchor");
            }
        }
        $articleLinks = $document->attributes('a[href]', 'href');
        foreach (Contract::QUICK_START_NEXT_PATHS as $route) {
            if (!in_array($route, $articleLinks, true)) {
                throw new RuntimeException("Generated Quick Start article is missing required next path: $route");
            }
        }
        foreach (Contract::QUICK_START_EXECUTABLE_ANCHORS as $anchor) {
            $surface = $document->html->querySelector("div#$anchor.highlight");
            if (!$surface instanceof Element) {
                $message = 'Generated Quick Start article is missing syntax highlighting for executable surface';
                throw new RuntimeException("$message: #$anchor");
            }
            $nonempty = false;
            foreach ($surface->querySelectorAll('pre') as $block) {
                if (Document::label($block) !== '') {
                    $nonempty = true;
                    break;
                }
            }
            if (!$nonempty) {
                $message = 'Generated Quick Start article is missing nonempty executable PHP code surface';
                throw new RuntimeException("$message: #$anchor");
            }
        }
        $configs = iterator_to_array($document->elements('script#__config[type="application/json"]'), false);
        if (count($configs) !== 1) {
            throw new RuntimeException('Generated Quick Start article is missing Material runtime configuration');
        }
        $config = Artifact::jsonObject(
            Document::text($configs[0]),
            'Generated Quick Start article Material runtime configuration'
        );
        $features = $config->features ?? null;
        if (!is_array($features) || !in_array(Contract::QUICK_START_COPY_FEATURE, $features, true)) {
            throw new RuntimeException(
                "Generated Quick Start article must enable Material's runtime code-copy controls"
            );
        }
        if (!in_array('quick-start/', $searchLocations, true)) {
            throw new RuntimeException('Generated search index is missing the Quick Start entry');
        }
    }

    /**
     * Checks the required fragments of rendered document text
     *
     * @phpstan-param list<string> $required
     */
    private static function requireText(Document $document, string $description, array $required): void
    {
        $text = Document::text($document->html);
        foreach ($required as $fragment) {
            if (!str_contains($text, $fragment)) {
                throw new RuntimeException("Generated $description is missing required content: $fragment");
            }
        }
    }

    /**
     * Checks an image selected by role and placement against the resolved asset path
     */
    private function identity(Document $document, string $file, string $selector, string $surface, string $label): void
    {
        foreach ($document->attributes($selector, 'src') as $source) {
            $resolved = $this->artifact->reference($file, $source, false);
            if (($resolved[0] ?? null) === "assets/identity/fight-mark-$surface.svg") {
                return;
            }
        }

        throw new RuntimeException("Generated $label is missing the $surface-surface identity variant");
    }

    /**
     * Checks the inline ownership rail and the accepted legacy sibling structure
     */
    private function ownershipRail(Document $document, string $route, string $component, string $ownership): bool
    {
        foreach ($document->elements('a[href="'.$route.'"]') as $link) {
            $label = $link->firstElementChild;
            $rail = $label?->nextElementSibling;
            if (
                $label?->localName === 'span' && $rail?->matches('small.atlas-ownership-rail') === true
                && Document::label($label) === $component && Document::label($rail) === $ownership
            ) {
                return true;
            }
            $legacy = $link->nextElementSibling;
            $legacyOwnership = $component === 'Scheduler' ? 'Application · Adapter' : $ownership;
            if (
                $legacy !== null && $legacy->matches('span.atlas-ownership-rail')
                && Document::label($link) === $component && Document::label($legacy) === "Ownership: $legacyOwnership"
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Checks that the title precedes its supporting shell affordances
     */
    private function mailTitleOrder(Document $document): void
    {
        $supporting = [
            'dl.atlas-article-metadata',
            'figure.atlas-relationship-diagram',
            'aside.atlas-consequential-callout'
        ];
        $first = $document->html->querySelector('h1#mail, '.implode(', ', $supporting));
        $message = 'Generated Mail article must render its title before supporting shell affordances';
        if (!$first instanceof Element || !$first->matches('h1#mail')) {
            throw new RuntimeException($message);
        }
        foreach ($supporting as $selector) {
            if ($document->html->querySelector($selector) === null) {
                throw new RuntimeException($message);
            }
        }
    }

    /**
     * Checks heading levels, required labels and matching local contents links
     */
    private function mailHeadings(Document $document): void
    {
        $headings = [];
        foreach ($document->elements('h1, h2, h3, h4, h5, h6') as $element) {
            $headings[] = [(int) substr($element->localName, 1), $element->id, Document::label($element, true)];
        }
        $expected = Contract::MAIL_ARTICLE_HEADINGS;
        if (($headings[0] ?? null) !== $expected[0]) {
            throw new RuntimeException('Generated Mail article must begin with one logical H1: Mail');
        }
        $previous = 0;
        foreach ($headings as $index => [$level]) {
            if ($level === 1 && $index !== 0) {
                throw new RuntimeException('Generated Mail article must contain exactly one logical H1: Mail');
            }
            if ($level > $previous + 1) {
                throw new RuntimeException('Generated Mail article has an invalid heading hierarchy');
            }
            $previous = $level;
        }
        $expectedLinks = [];
        foreach (array_slice($expected, 1) as $heading) {
            if (!in_array($heading, $headings, true)) {
                throw new RuntimeException('Generated Mail article is missing required semantic heading: '.$heading[2]);
            }
            $expectedLinks[] = ['#'.$heading[1], $heading[2]];
        }
        $links = [];
        foreach ($document->elements('.atlas-local-contents a[href]') as $link) {
            $links[] = [$link->getAttribute('href'), Document::label($link)];
        }
        if ($links !== $expectedLinks) {
            throw new RuntimeException('Generated Mail article local contents must link to its semantic H2 sections');
        }
    }

    /**
     * Checks selected tab state and copy controls inside the corresponding format panels
     */
    private function mailTabs(Document $document): void
    {
        $message = 'Generated Mail article is missing semantic configuration tab and copy controls';
        if (
            $document->html->querySelector('section[data-atlas-format-tabs]') === null
            || $document->html->querySelector('div[role="tablist"][aria-label="Configuration format"]') === null
        ) {
            throw new RuntimeException($message);
        }
        $status = 'span[data-atlas-copy-status][role="status"][aria-live="polite"][aria-atomic="true"]';
        if ($document->html->querySelector($status) === null) {
            throw new RuntimeException('Generated Mail article is missing an accessible copy status announcement');
        }
        foreach (Contract::MAIL_CONFIGURATION_FORMATS as $position => [$name, $label, $file]) {
            $tab = "atlas-mail-config-$name-tab";
            $panel = "atlas-mail-config-$name-panel";
            $selected = $position === 0 ? 'true' : 'false';
            $tabIndex = $position === 0 ? '0' : '-1';
            $hidden = $position === 0 ? ':not([hidden])' : '[hidden]';
            $tabSelector = "button#{$tab}[role=tab][data-atlas-format=$name][aria-controls=$panel]";
            $tabSelector .= "[aria-selected=$selected][tabindex=\"$tabIndex\"]";
            $panelSelector = "section#{$panel}[role=tabpanel][data-atlas-format-panel=$name]";
            $panelSelector .= "[aria-labelledby=$tab]$hidden";
            $panelElement = $document->html->querySelector($panelSelector);
            $copy = "button[data-atlas-copy][aria-label=\"Copy $label configuration\"]";
            if (
                $document->html->querySelector($tabSelector) === null || !$panelElement instanceof Element
                || $panelElement->querySelector("code[data-atlas-filename=\"$file\"]") === null
                || $panelElement->querySelector($copy) === null
            ) {
                throw new RuntimeException("$message: $label");
            }
        }
    }
}
