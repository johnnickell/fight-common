<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\DocsArtifact;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;
use RuntimeException;

/**
 * Class Document
 */
final readonly class Document
{
    public HTMLDocument $html;

    /**
     * Constructs Document
     */
    public function __construct(string $source, string $file)
    {
        if ($source === '') {
            throw new RuntimeException("Generated document is empty: $file");
        }
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            $this->html = HTMLDocument::createFromString($source, overrideEncoding: 'UTF-8');
            $errors = libxml_get_errors();
            if ($errors !== []) {
                $error = $errors[0];
                throw new RuntimeException("Generated document has malformed HTML: $file: ".trim($error->message));
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * Returns text nodes without including comments or heading permalink glyphs
     */
    public static function text(Node $node, bool $skipPermalink = false): string
    {
        if ($node instanceof Text) {
            return $node->data;
        }
        if ($skipPermalink && $node instanceof Element && $node->classList->contains('headerlink')) {
            return '';
        }
        $text = '';
        foreach ($node->childNodes as $child) {
            $text .= self::text($child, $skipPermalink);
        }

        return $text;
    }

    /**
     * Normalizes runs of whitespace in rendered labels
     */
    public static function label(Node $node, bool $skipPermalink = false): string
    {
        return trim(preg_replace('/\s+/u', ' ', self::text($node, $skipPermalink)) ?? '');
    }

    /**
     * Returns an element with the given identifier
     */
    public function id(string $id): ?Element
    {
        return $this->html->getElementById($id);
    }

    /**
     * Returns the matching elements in document order
     *
     * @return iterable<Element>
     */
    public function elements(string $selector): iterable
    {
        yield from $this->html->querySelectorAll($selector);
    }

    /**
     * Returns the requested attributes of matching elements that have the attribute
     *
     * @return list<string>
     */
    public function attributes(string $selector, string $attribute): array
    {
        $values = [];
        foreach ($this->elements($selector) as $element) {
            $value = $element->getAttribute($attribute);
            if ($value !== null) {
                $values[] = $value;
            }
        }

        return $values;
    }
}
