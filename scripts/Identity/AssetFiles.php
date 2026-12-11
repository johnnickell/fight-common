<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\Identity;

use DOMDocument;
use DOMElement;
use RuntimeException;

/**
 * Class AssetFiles
 */
final class AssetFiles
{
    public const string SOURCE = 'source/fight-identity-source.svg';
    public const string GENERATOR = 'scripts/generate_identity_assets.php';
    public const string SVG_NAMESPACE = 'http://www.w3.org/2000/svg';
    public const string PNG_SIGNATURE = "\x89PNG\r\n\x1a\n";

    /**
     * Reads an asset or reports the failed path
     */
    public static function read(string $path): string
    {
        $data = @file_get_contents($path);
        if ($data === false) {
            throw new RuntimeException("Cannot read identity asset: $path");
        }

        return $data;
    }

    /**
     * Parses SVG without loading external resources or accepting a document type
     */
    public static function svgRoot(string $data, string $name): DOMElement
    {
        // libxml can stop at a NUL and accept an otherwise valid SVG prefix.
        if ($data === '' || str_contains($data, "\0")) {
            throw new RuntimeException("Malformed SVG $name");
        }
        if (preg_match('//u', $data) !== 1) {
            throw new RuntimeException("Malformed SVG $name: expected UTF-8");
        }
        $document = new DOMDocument();
        $previousErrorMode = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            if (!$document->loadXML($data, LIBXML_NONET)) {
                throw new RuntimeException("Malformed SVG $name");
            }
            // A successful load can still report namespace errors.
            foreach (libxml_get_errors() as $error) {
                if ($error->level >= LIBXML_ERR_ERROR) {
                    throw new RuntimeException("Malformed SVG $name: ".trim($error->message));
                }
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorMode);
        }
        if ($document->doctype !== null) {
            throw new RuntimeException("SVG document type is prohibited in $name");
        }
        $root = $document->documentElement;
        if ($root === null || $root->localName !== 'svg' || $root->namespaceURI !== self::SVG_NAMESPACE) {
            throw new RuntimeException("Invalid SVG namespace in $name");
        }

        return $root;
    }

    /**
     * Returns file and symlink names relative to the supplied directory
     *
     * @return list<string>
     */
    public static function entries(string $directory, string $prefix = ''): array
    {
        $names = @scandir($directory.'/'.$prefix);
        if ($names === false) {
            throw new RuntimeException("Cannot list identity asset directory: $directory/$prefix");
        }
        $entries = [];
        foreach ($names as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $relative = $prefix.$name;
            $path = $directory.'/'.$relative;
            if (is_link($path) || is_file($path)) {
                $entries[] = $relative;
            } elseif (is_dir($path)) {
                array_push($entries, ...self::entries($directory, $relative.'/'));
            }
        }
        sort($entries, SORT_STRING);

        return $entries;
    }
}
