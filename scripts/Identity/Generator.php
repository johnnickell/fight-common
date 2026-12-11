<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\Identity;

use DOMElement;
use RuntimeException;

/**
 * Class Generator
 *
 * @phpstan-import-type Shape from Raster
 * @phpstan-type Components array{mark: list<Shape>, family: list<Shape>, descriptor: list<Shape>}
 */
final class Generator
{
    private const array PALETTE = [
        'canvas_dark'     => '#101619',
        'canvas_light'    => '#F4F6F7',
        'kiln_dark'       => '#FF7A45',
        'kiln_light'      => '#C2410C',
        'steel_dark'      => '#AAB7BD',
        'steel_light'     => '#7E8B91',
        'structure_dark'  => '#EEF2F3',
        'structure_light' => '#182126'
    ];
    private const array VARIANTS = [
        'light'           => [
            self::PALETTE['structure_light'], self::PALETTE['steel_light'], self::PALETTE['kiln_light']
        ],
        'dark'            => [
            self::PALETTE['structure_dark'], self::PALETTE['steel_dark'], self::PALETTE['kiln_dark']
        ],
        'one-color-light' => [
            self::PALETTE['structure_light'], self::PALETTE['structure_light'], self::PALETTE['structure_light']
        ],
        'one-color-dark'  => [
            self::PALETTE['structure_dark'], self::PALETTE['structure_dark'], self::PALETTE['structure_dark']
        ],
        'reversed'        => ['#FFFFFF', '#FFFFFF', '#FFFFFF']
    ];
    private const array ROLES = ['structure' => 0, 'steel' => 1, 'kiln' => 2];

    /**
     * Renders the complete asset family in memory before checking or writing
     *
     * @return array<string, string>
     */
    public function render(string $source): array
    {
        $data = AssetFiles::read($source);
        $components = ['mark' => [], 'family' => [], 'descriptor' => []];
        $this->loadComponents(AssetFiles::svgRoot($data, basename($source)), $components);
        foreach ($components as $shapes) {
            if ($shapes === []) {
                throw new RuntimeException('Source must contain mark, family, and descriptor polygon geometry');
            }
        }
        $outputs = [AssetFiles::SOURCE => $data];
        $markTitles = [
            'full-color'      => ['light', 'full-color mark'],
            'one-color-light' => ['one-color-light', 'one-color mark for light surfaces'],
            'one-color-dark'  => ['one-color-dark', 'one-color mark for dark surfaces'],
            'reversed'        => ['reversed', 'reversed mark'],
            'light'           => ['light', 'mark for light surfaces'],
            'dark'            => ['dark', 'mark for dark surfaces']
        ];
        $markDescription = 'A structural F with an inbound rail, active triangular port, ';
        $markDescription .= 'one upper ownership rail, and open lower counterspace.';
        foreach ($markTitles as $suffix => [$variant, $title]) {
            $outputs["fight-mark-$suffix.svg"] = $this->svg(
                128,
                128,
                "Fight Inward Port $title",
                $markDescription,
                $this->place($components['mark'], $variant)
            );
        }
        $horizontalTitles = [
            'light'           => 'horizontal lockup for light surfaces',
            'dark'            => 'horizontal lockup for dark surfaces',
            'one-color-light' => 'one-color horizontal lockup for light surfaces',
            'one-color-dark'  => 'one-color horizontal lockup for dark surfaces',
            'reversed'        => 'reversed horizontal lockup'
        ];
        foreach ($horizontalTitles as $variant => $title) {
            $outputs["fight-family-horizontal-$variant.svg"] = $this->horizontal(
                $components,
                $variant,
                false,
                500,
                "Fight family $title"
            );
            $outputs["fight-common-horizontal-$variant.svg"] = $this->horizontal(
                $components,
                $variant,
                true,
                500,
                "Fight Common $title"
            );
            $outputs["fight-common-stacked-$variant.svg"] = $this->svg(
                340,
                300,
                'Fight Common stacked lockup',
                'The Inward Port mark above the outlined FIGHT wordmark and independently outlined COMMON descriptor.',
                array_merge(
                    $this->place($components['mark'], $variant, 90, 12, 1.25),
                    $this->place($components['family'], $variant, 28, 158),
                    $this->place($components['descriptor'], $variant, 78, 164)
                )
            );
        }
        foreach (['light', 'dark'] as $variant) {
            $outputs["fight-common-readme-$variant.svg"] = $this->horizontal(
                $components,
                $variant,
                true,
                720,
                "Fight Common README lockup for $variant surfaces"
            );
        }
        $specimen = $this->specimen($components);
        $outputs['identity-specimen.svg'] = $this->svg(
            1440,
            1040,
            'Fight identity production specimen',
            'Full-color, one-color, reversed, dark-theme, and exact 64, 32, and 16 pixel identity treatments.',
            $specimen,
            self::PALETTE['canvas_light']
        );
        $outputs['favicon.svg'] = $this->svg(
            128,
            128,
            'Fight favicon',
            'The one-color Fight Inward Port mark on a carbon background.',
            $this->place($components['mark'], 'reversed', 8, 8, 0.875),
            self::PALETTE['canvas_dark']
        );
        $favicon16 = $this->rasterMark($components, 16, 0, 'reversed');
        $favicon32 = $this->rasterMark($components, 32, 0, 'dark');
        $outputs['favicon-16.png'] = $favicon16;
        $outputs['favicon-32.png'] = $favicon32;
        $outputs['favicon.ico'] = Raster::icon([16 => $favicon16, 32 => $favicon32]);
        $outputs['apple-touch-icon.png'] = $this->rasterMark($components, 180, 0.1, 'dark');
        $outputs['fight-avatar-512.png'] = $this->rasterMark($components, 512, 0.12, 'dark');
        $outputs['fight-common-social-1280x640.png'] = Raster::png(1280, 640, self::PALETTE['canvas_dark'], array_merge(
            $this->place($components['mark'], 'dark', 104, 192, 2),
            $this->place($components['family'], 'dark', 424, 204, 2),
            $this->place($components['descriptor'], 'dark', 424, 204, 2)
        ));
        $outputs['identity-specimen.png'] = Raster::png(1440, 1040, self::PALETTE['canvas_light'], $specimen);
        $outputs['manifest.json'] = $this->manifest(array_keys($outputs));

        return $outputs;
    }

    /**
     * Reports extra, missing, and changed assets without writing
     *
     * @phpstan-param array<string, string> $outputs
     * @phpstan-return list<string>
     */
    public function drift(string $directory, array $outputs): array
    {
        $actual = is_dir($directory) ? AssetFiles::entries($directory) : [];
        $expected = array_keys($outputs);
        $inventoryDrift = array_merge(array_diff($expected, $actual), array_diff($actual, $expected));
        sort($inventoryDrift, SORT_STRING);
        $common = array_values(array_intersect($actual, $expected));
        foreach ($common as $name) {
            $path = $directory.'/'.$name;
            if (is_link($path) || AssetFiles::read($path) !== $outputs[$name]) {
                $inventoryDrift[] = $name;
            }
        }

        return $inventoryDrift;
    }

    /**
     * Writes only generated assets under the selected directory
     *
     * @phpstan-param array<string, string> $outputs
     */
    public function write(string $directory, array $outputs): void
    {
        if (is_link($directory) || is_link($directory.'/source')) {
            throw new RuntimeException("Cannot generate identity assets through a symbolic link: $directory");
        }
        foreach (array_keys($outputs) as $name) {
            $path = $directory.'/'.$name;
            if (is_link($path)) {
                throw new RuntimeException("Cannot generate identity asset through a symbolic link: $path");
            }
        }
        foreach ($outputs as $name => $data) {
            $path = $directory.'/'.$name;
            $parent = dirname($path);
            if (!is_dir($parent) && !@mkdir($parent, 0o777, true) && !is_dir($parent)) {
                throw new RuntimeException("Cannot create identity asset directory: $parent");
            }
            if (@file_put_contents($path, $data) !== strlen($data)) {
                throw new RuntimeException("Cannot write identity asset: $path");
            }
        }
    }

    /**
     * Loads named components and color roles, offsetting the two wordmark origins
     *
     * @phpstan-param Components $components
     */
    private function loadComponents(
        DOMElement $node,
        array &$components,
        string $component = '',
        string $role = ''
    ): void {
        $component = $node->hasAttribute('data-component') ? $node->getAttribute('data-component') : $component;
        $role = $node->hasAttribute('data-color') ? $node->getAttribute('data-color') : $role;
        $element = $node->localName;
        if ($node->namespaceURI === AssetFiles::SVG_NAMESPACE && in_array($element, ['polygon', 'path'], true)) {
            if (!isset($components[$component], self::ROLES[$role])) {
                throw new RuntimeException('Every source shape must belong to a named component and color role');
            }
            if ($element === 'polygon') {
                $contours = [Geometry::polygon($node->getAttribute('points'))];
            } else {
                $contours = Geometry::path($node->getAttribute('d'));
            }
            $origin = $component === 'mark' ? 0.0 : 176.0;
            foreach ($contours as &$contour) {
                foreach ($contour as &$point) {
                    $point[0] -= $origin;
                }
                unset($point);
            }
            unset($contour);
            $components[$component][] = [$contours, $role];
        }
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $this->loadComponents($child, $components, $component, $role);
            }
        }
    }

    /**
     * Translates and scales shapes and assigns the selected color variant
     *
     * @phpstan-param list<Shape> $shapes
     * @phpstan-return list<Shape>
     */
    private function place(array $shapes, string $variant, float $x = 0, float $y = 0, float $scale = 1): array
    {
        $placed = [];
        foreach ($shapes as [$contours, $role]) {
            foreach ($contours as &$contour) {
                foreach ($contour as &$point) {
                    $point = [$x + $point[0] * $scale, $y + $point[1] * $scale];
                }
                unset($point);
            }
            unset($contour);
            $placed[] = [$contours, self::VARIANTS[$variant][self::ROLES[$role]]];
        }

        return $placed;
    }

    /**
     * Creates a horizontal lockup with or without the descriptor
     *
     * @phpstan-param Components $components
     */
    private function horizontal(
        array $components,
        string $variant,
        bool $includeDescriptor,
        int $width,
        string $title
    ): string {
        $shapes = array_merge(
            $this->place($components['mark'], $variant, 16, 16),
            $this->place($components['family'], $variant, 168, 16)
        );
        $description = 'The Inward Port mark beside the outlined FIGHT wordmark';
        if ($includeDescriptor) {
            array_push($shapes, ...$this->place($components['descriptor'], $variant, 168, 16));
            $description .= ' and independently outlined COMMON descriptor';
        }

        return $this->svg($width, 160, $title, $description.'.', $shapes);
    }

    /**
     * Creates the geometry for the specimen's swatches and exact-size marks
     *
     * @phpstan-param Components $components
     * @phpstan-return list<Shape>
     */
    private function specimen(array $components): array
    {
        $quiet = '#CBD3D7';
        $carbon = self::PALETTE['canvas_dark'];
        $shapes = array_merge(
            [
                [[[[40, 330], [1400, 330], [1400, 334], [40, 334]]], $quiet],
                [[[[40, 682], [1400, 682], [1400, 686], [40, 686]]], $quiet],
                [[[[720, 720], [1380, 720], [1380, 980], [720, 980]]], $carbon]
            ],
            $this->place($components['mark'], 'light', 64, 64, 1.5),
            $this->place($components['family'], 'light', 296, 79, 1.5),
            $this->place($components['descriptor'], 'light', 296, 79, 1.5),
            $this->place($components['mark'], 'one-color-light', 64, 410, 1.5),
            $this->place($components['family'], 'one-color-light', 296, 425, 1.5),
            $this->place($components['descriptor'], 'one-color-light', 296, 425, 1.5),
            [[[[[760, 374], [1380, 374], [1380, 638], [760, 638]]], $carbon]],
            $this->place($components['mark'], 'reversed', 808, 410, 1.5),
            $this->place($components['family'], 'reversed', 1040, 425, 0.9),
            $this->place($components['descriptor'], 'reversed', 1040, 425, 0.9)
        );
        foreach ([64 => 80, 32 => 248, 16 => 360] as $size => $x) {
            $right = $x + $size + 8;
            $bottom = 786 + $size + 8;
            $shapes[] = [[[[$x - 8, 778], [$right, 778], [$right, $bottom], [$x - 8, $bottom]]], $quiet];
            array_push($shapes, ...$this->place($components['mark'], 'one-color-light', $x, 786, $size / 128));
        }

        return array_merge(
            $shapes,
            $this->place($components['mark'], 'dark', 760, 754, 1.5),
            $this->place($components['family'], 'dark', 992, 769, 0.9),
            $this->place($components['descriptor'], 'dark', 992, 769, 0.9)
        );
    }

    /**
     * Serializes SVG with stable attribute and coordinate formatting
     *
     * @phpstan-param list<Shape> $shapes
     */
    private function svg(
        int $width,
        int $height,
        string $title,
        string $description,
        array $shapes,
        string $background = ''
    ): string {
        $namespace = AssetFiles::SVG_NAMESPACE;
        $size = "width=\"$width\" height=\"$height\" viewBox=\"0 0 $width $height\"";
        $lines = [
            "<svg xmlns=\"$namespace\" $size role=\"img\" aria-labelledby=\"asset-title asset-desc\">",
            "  <title id=\"asset-title\">$title</title>",
            "  <desc id=\"asset-desc\">$description</desc>"
        ];
        if ($background !== '') {
            $lines[] = "  <polygon fill=\"$background\" points=\"0,0 $width,0 $width,$height 0,$height\"/>";
        }
        $lines[] = '  <g id="artwork">';
        foreach ($shapes as [$contours, $color]) {
            if (count($contours) === 1) {
                $points = $this->coordinates($contours[0], ',', ' ');
                $lines[] = "    <polygon fill=\"$color\" points=\"$points\"/>";
                continue;
            }
            $paths = [];
            foreach ($contours as $contour) {
                $paths[] = 'M '.$this->coordinates($contour, ' ', ' L ').' Z';
            }
            $path = implode(' ', $paths);
            $lines[] = "    <path fill=\"$color\" fill-rule=\"evenodd\" d=\"$path\"/>";
        }

        return implode("\n", array_merge($lines, ['  </g>', '</svg>', '']));
    }

    /**
     * Formats SVG coordinate pairs without locale-dependent separators
     *
     * @param list<array{float, float}> $contour
     */
    private function coordinates(array $contour, string $axisSeparator, string $pointSeparator): string
    {
        $points = [];
        foreach ($contour as [$x, $y]) {
            $points[] = $this->number($x).$axisSeparator.$this->number($y);
        }

        return implode($pointSeparator, $points);
    }

    /**
     * Formats an SVG coordinate to four decimal places with no trailing zeros
     */
    private function number(float $value): string
    {
        if ($value === 0.0) {
            return '0';
        }

        return rtrim(rtrim(sprintf('%.4F', $value), '0'), '.');
    }

    /**
     * Renders a square mark on the carbon background
     *
     * @phpstan-param Components $components
     */
    private function rasterMark(array $components, int $size, float $paddingRatio, string $variant): string
    {
        $padding = $size * $paddingRatio;
        $shapes = $this->place($components['mark'], $variant, $padding, $padding, ($size - 2 * $padding) / 128);

        return Raster::png($size, $size, self::PALETTE['canvas_dark'], $shapes);
    }

    /**
     * Serializes the sorted manifest in its existing two-space format
     *
     * @phpstan-param list<string> $names
     */
    private function manifest(array $names): string
    {
        sort($names, SORT_STRING);
        $dimensions = [];
        foreach ($names as $name) {
            $dimensions[$name] = match (true) {
                $name === AssetFiles::SOURCE                     => [460, 128],
                $name === 'fight-common-social-1280x640.png'     => [1280, 640],
                $name === 'fight-avatar-512.png'                 => [512, 512],
                $name === 'apple-touch-icon.png'                 => [180, 180],
                $name === 'favicon-32.png'                       => [32, 32],
                $name === 'favicon-16.png'                       => [16, 16],
                $name === 'favicon.ico'                          => [[16, 16], [32, 32]],
                str_starts_with($name, 'identity-specimen.')     => [1440, 1040],
                str_contains($name, '-stacked-')                 => [340, 300],
                str_contains($name, '-readme-')                  => [720, 160],
                str_contains($name, '-horizontal-')             => [500, 160],
                default                                         => [128, 128],
            };
        }
        $manifest = json_encode([
            'files'     => $dimensions,
            'generator' => AssetFiles::GENERATOR,
            'palette'   => self::PALETTE,
            'schema'    => 1,
            'source'    => AssetFiles::SOURCE
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        $indent = static fn (array $match): string => str_repeat(' ', intdiv(strlen($match[0]), 2));

        return preg_replace_callback('/^ +/m', $indent, $manifest)."\n";
    }
}
