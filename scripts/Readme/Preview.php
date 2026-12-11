<?php

declare(strict_types=1);

namespace Fight\Common\Tooling\Readme;

use RuntimeException;

/**
 * Class Preview
 */
final class Preview
{
    /**
     * Writes the optional local preview without reserializing the rendered Markdown
     */
    public static function write(string $output, string $html, string $theme): void
    {
        $media = match ($theme) {
            'dark'  => 'all',
            'light' => 'not all',
            default => '(prefers-color-scheme: dark)',
        };
        $template = file_get_contents(__DIR__.'/preview.html');
        if ($template === false) {
            throw new RuntimeException('Cannot read README preview template');
        }
        $preview = strtr($template, [
            '{{theme}}'  => $theme === 'auto' ? '' : ' data-theme="'.$theme.'"',
            '{{readme}}' => str_replace('media="(prefers-color-scheme: dark)"', 'media="'.$media.'"', $html)
        ]);
        $directory = dirname($output);
        if ((!is_dir($directory) && !mkdir($directory, 0777, true)) || file_put_contents($output, $preview) === false) {
            throw new RuntimeException("Cannot write README preview: $output");
        }
    }
}
