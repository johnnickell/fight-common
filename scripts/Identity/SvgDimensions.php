<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\Identity;

use DomainException;
use DOMElement;
use DOMText;
use RuntimeException;

/**
 * Class SvgDimensions
 */
final class SvgDimensions
{
    private const array ALLOWED_ATTRIBUTES = [
        'svg'     => ['width', 'height', 'viewBox', 'role', 'aria-labelledby'],
        'title'   => ['id'],
        'desc'    => ['id'],
        'g'       => ['id', 'data-component', 'data-origin', 'data-color', 'fill'],
        'polygon' => ['points', 'fill'],
        'path'    => ['d', 'fill', 'fill-rule']
    ];
    private const array SOURCE_IDS = [
        'mark', 'structural-f', 'approach-rail', 'active-port', 'ownership-rail',
        'family-wordmark', 'product-descriptor'
    ];

    /**
     * Checks the SVG safety, accessibility and geometry contracts
     *
     * @phpstan-param list<string> $approvedColors
     * @phpstan-return array{int, int}
     */
    public static function read(string $raw, string $name, array $approvedColors): array
    {
        $lowered = strtolower($raw);
        if (str_contains($lowered, 'lower-rail') || str_contains($lowered, 'lower_rail')) {
            throw new RuntimeException("Unapproved lower rail in $name");
        }
        if (str_contains($lowered, '<script')) {
            throw new RuntimeException("Script content is prohibited in $name");
        }
        if (
            str_contains($lowered, '<filter') || str_contains($lowered, '<lineargradient')
            || str_contains($lowered, '<radialgradient')
        ) {
            throw new RuntimeException("Effect content is prohibited in $name");
        }
        if (str_contains($lowered, '<text') || str_contains($lowered, '<tspan')) {
            throw new RuntimeException("Text dependency is prohibited in $name");
        }
        $withoutNamespace = str_replace('xmlns="'.AssetFiles::SVG_NAMESPACE.'"', '', $lowered);
        if (
            str_contains($lowered, '<image') || str_contains($withoutNamespace, 'http://')
            || str_contains($lowered, 'https://')
        ) {
            throw new RuntimeException("External reference is prohibited in $name");
        }
        $root = AssetFiles::svgRoot($raw, $name);
        $width = self::positiveNumber($root->getAttribute('width'), 'width', $name);
        $height = self::positiveNumber($root->getAttribute('height'), 'height', $name);
        $viewBox = Geometry::words($root->getAttribute('viewBox'));
        if (count($viewBox) !== 4) {
            throw new RuntimeException("Missing viewBox in $name");
        }
        $viewWidth = self::positiveNumber($viewBox[2], 'viewBox', $name);
        $viewHeight = self::positiveNumber($viewBox[3], 'viewBox', $name);
        if (
            !is_numeric($viewBox[0]) || !is_numeric($viewBox[1])
            || (float) $viewBox[0] !== 0.0 || (float) $viewBox[1] !== 0.0
            || $viewWidth !== $width || $viewHeight !== $height
        ) {
            throw new RuntimeException("Intrinsic dimensions and viewBox disagree in $name");
        }
        self::validateLabels($root, $name);
        $ids = [];
        self::validateNode($root, $name, $approvedColors, $ids);
        if ($name === basename(AssetFiles::SOURCE) && array_diff(self::SOURCE_IDS, array_keys($ids)) !== []) {
            throw new RuntimeException('Editable source is missing separately identified identity components');
        }

        return [(int) $width, (int) $height];
    }

    /**
     * Parses a positive finite dimension
     */
    private static function positiveNumber(string $value, string $field, string $name): float
    {
        if (!is_numeric($value) || !is_finite((float) $value) || (float) $value <= 0) {
            throw new RuntimeException("Invalid $field in $name");
        }

        return (float) $value;
    }

    /**
     * Checks that accessible labels exist and the root references both
     */
    private static function validateLabels(DOMElement $root, string $name): void
    {
        if ($root->getAttribute('role') !== 'img') {
            throw new RuntimeException("Accessible image role is missing in $name");
        }
        $titles = [];
        $descriptions = [];
        foreach ($root->childNodes as $child) {
            if (!$child instanceof DOMElement) {
                continue;
            }
            if ($child->localName === 'title') {
                $titles[] = $child;
            } elseif ($child->localName === 'desc') {
                $descriptions[] = $child;
            }
        }
        if (
            count($titles) !== 1 || count($descriptions) !== 1
            || !self::hasLabelText($titles[0]) || !self::hasLabelText($descriptions[0])
        ) {
            throw new RuntimeException("Accessible title and description are missing or empty in $name");
        }
        $labels = Geometry::words($root->getAttribute('aria-labelledby'));
        if ($labels !== [$titles[0]->getAttribute('id'), $descriptions[0]->getAttribute('id')]) {
            throw new RuntimeException("Accessible title and description references are invalid in $name");
        }
    }

    /**
     * Checks direct text before any nested element
     */
    private static function hasLabelText(DOMElement $label): bool
    {
        $text = '';
        foreach ($label->childNodes as $child) {
            if ($child instanceof DOMElement) {
                break;
            }
            if ($child instanceof DOMText) {
                $text .= $child->data;
            }
        }

        return Geometry::words($text) !== [];
    }

    /**
     * Checks permitted SVG elements, attributes and geometry recursively
     *
     * @phpstan-param list<string> $approvedColors
     * @phpstan-param array<string, true> $ids
     */
    private static function validateNode(DOMElement $node, string $name, array $approvedColors, array &$ids): void
    {
        $element = $node->localName;
        if ($node->namespaceURI !== AssetFiles::SVG_NAMESPACE) {
            throw new RuntimeException("Foreign namespace is prohibited in $name: $element");
        }
        if (!isset(self::ALLOWED_ATTRIBUTES[$element])) {
            throw new RuntimeException("Prohibited $element element in $name");
        }
        $unexpected = [];
        foreach ($node->attributes as $attribute) {
            if (
                $attribute->namespaceURI !== null
                || !in_array($attribute->nodeName, self::ALLOWED_ATTRIBUTES[$element], true)
            ) {
                $unexpected[] = $attribute->nodeName;
            }
        }
        if ($unexpected !== []) {
            sort($unexpected, SORT_STRING);
            $attributes = implode(', ', $unexpected);
            throw new RuntimeException("Prohibited distortion or effect attribute in $name: $attributes");
        }
        $identifier = $node->getAttribute('id');
        if ($identifier !== '') {
            if (isset($ids[$identifier])) {
                throw new RuntimeException("Duplicate SVG identifier $identifier in $name");
            }
            $ids[$identifier] = true;
        }
        foreach ($node->attributes as $attribute) {
            $value = strtolower($attribute->value);
            if (str_contains($value, 'url(') || str_contains($value, 'javascript:')) {
                throw new RuntimeException("External reference is prohibited in $name");
            }
        }
        $fill = $node->getAttribute('fill');
        if ($fill !== '' && !in_array(strtoupper($fill), $approvedColors, true)) {
            throw new RuntimeException("Unapproved color $fill in $name");
        }
        self::validateGeometry($node, $element, $name);
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement) {
                self::validateNode($child, $name, $approvedColors, $ids);
            }
        }
    }

    /**
     * Checks geometry with the same parser used for generation
     */
    private static function validateGeometry(DOMElement $node, string $element, string $name): void
    {
        if ($element === 'path' && $node->getAttribute('fill-rule') !== 'evenodd') {
            throw new RuntimeException("Outlined path must use evenodd fill in $name");
        }
        try {
            if ($element === 'polygon') {
                Geometry::polygon($node->getAttribute('points'));
            } elseif ($element === 'path') {
                Geometry::path($node->getAttribute('d'));
            }
        } catch (DomainException $domainException) {
            throw new RuntimeException("Invalid $element geometry in $name", previous: $domainException);
        }
    }
}
