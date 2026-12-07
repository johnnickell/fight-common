<?php

declare(strict_types=1);

namespace Fight\Common\Application\Validation;

use Fight\Common\Domain\Exception\DomainException;
use Fight\Common\Domain\Value\Basic\StringObject;

/**
 * Class RulesParser
 */
final class RulesParser
{
    /**
     * Parses validation rules
     *
     * @param array<int, array{field: string, label: string, rules: string, errors?: array<string, string>}> $rules
     *
     * @return array<string, array<int, array{type: string, args: string[], error: string}>>
     *
     * @throws DomainException When rules are formatted incorrectly
     */
    public static function parse(array $rules): array
    {
        $output = [];

        /**
         * @var array{field: string, label: string, rules: string, errors?: array<string, string>} $rule
         */
        foreach ($rules as $rule) {
            // @phpstan-ignore isset.offset
            if (!isset($rule['field'])) {
                throw new DomainException('Rule definition is missing required key: field');
            }

            if (!is_string($rule['field'])) { // @phpstan-ignore booleanNot.alwaysFalse
                throw new DomainException('Rule definition key "field" must be a string');
            }

            // @phpstan-ignore isset.offset
            if (!isset($rule['label'])) {
                throw new DomainException('Rule definition is missing required key: label');
            }

            // @phpstan-ignore isset.offset
            if (!isset($rule['rules'])) {
                throw new DomainException('Rule definition is missing required key: rules');
            }

            $fieldName = $rule['field'];
            $label = $rule['label'];

            $output[$fieldName] ??= [];

            foreach (static::splitValidations($rule['rules']) as $validation) {
                if (empty($validation)) {
                    continue;
                }

                $validation = StringObject::create($validation);

                if (!$validation->contains('[')) {
                    $ruleName = $validation;

                    $errorMessage = static::getErrorMessage(
                        $rule,
                        $ruleName->toString(),
                        $label
                    );

                    $output[$fieldName][] = [
                        'type'  => $ruleName->toPascalCase()->toString(),
                        'args'  => [],
                        'error' => $errorMessage
                    ];
                } else {
                    $ruleName = $validation->substr(
                        0,
                        $validation->indexOf('[')
                    );

                    $ruleArgs = $validation->slice(
                        $validation->indexOf('[') + 1,
                        $validation->lastIndexOf(']')
                    );
                    $ruleArguments = array_map(trim(...), explode(',', $ruleArgs->toString()));

                    // validate date/time formats
                    $dateTimeRules = ['date', 'time', 'date_time'];
                    if (in_array($ruleName->toString(), $dateTimeRules, true)) {
                        if (empty($ruleArguments[0])) {
                            $message = sprintf('%s validation requires format', $ruleName->toString());
                            throw new DomainException($message);
                        }

                        $format = $ruleArguments[0];
                        static::validateDateTimeFormat(
                            $ruleName->toString(),
                            $format
                        );
                    }

                    $errorMessage = static::getErrorMessage(
                        $rule,
                        $ruleName->toString(),
                        $label,
                        $ruleArguments
                    );

                    $output[$fieldName][] = [
                        'type'  => $ruleName->toPascalCase()->toString(),
                        'args'  => $ruleArguments,
                        'error' => $errorMessage
                    ];
                }
            }
        }

        return $output;
    }

    /**
     * Validates date/time format
     *
     * @throws DomainException When the format is invalid
     */
    private static function validateDateTimeFormat(string $ruleName, string $format): void
    {
        $unreservedChars = '\s+-_.:;,\/\[\]\(\)\|';
        $dateFormats = 'dDjlNSwzWFmMntLoYy';
        $timeFormats = 'aABgGhHisuveIOPTZ';
        $dateTimeFormats = sprintf('crU%s%s', $dateFormats, $timeFormats);
        $regexFormat = '/^([%s%s]+|[\\\\]{1}.{1})+$/';

        switch ($ruleName) {
            case 'date':
                $pattern = sprintf(
                    $regexFormat,
                    $dateFormats,
                    $unreservedChars
                );
                if (!preg_match($pattern, $format)) {
                    $message = sprintf('Invalid date format "%s"', $format);
                    throw new DomainException($message);
                }

                break;
            case 'time':
                $pattern = sprintf(
                    $regexFormat,
                    $timeFormats,
                    $unreservedChars
                );
                if (!preg_match($pattern, $format)) {
                    $message = sprintf('Invalid time format "%s"', $format);
                    throw new DomainException($message);
                }

                break;
            case 'date_time':
                $pattern = sprintf(
                    $regexFormat,
                    $dateTimeFormats,
                    $unreservedChars
                );
                if (!preg_match($pattern, $format)) {
                    $message = sprintf('Invalid date/time format "%s"', $format);
                    throw new DomainException($message);
                }

                break;
        }
    }

     /**
      * Retrieves the error message for a rule
      *
      * @param array{field: string, label: string, rules: string, errors?: array<string, string>} $rule
      * @param string $ruleName
      * @param string $label
      * @param string[] $ruleArguments
      *
      * @throws DomainException When rules are formatted incorrectly
      */
    private static function getErrorMessage(
        array $rule,
        string $ruleName,
        string $label,
        array $ruleArguments = []
    ): string {
        $errorKey = StringObject::create($ruleName)
            ->toUpperUnderscored()
            ->toString();

        if (!defined(sprintf('%s::%s', ErrorMessages::class, $errorKey))) {
            $message = sprintf('Unsupported rule name: %s', $ruleName);
            throw new DomainException($message);
        }

        $format = ErrorMessages::{$errorKey};

        if (isset($rule['errors'][$ruleName])) {
            $format = $rule['errors'][$ruleName];
        }

        if ($ruleName === 'in_list') {
            $listFormat = sprintf(
                '[%s]',
                rtrim(str_repeat('%s,', count($ruleArguments)), ',')
            );
            $format = str_replace('{{list}}', $listFormat, $format);
        }

        return call_user_func_array(
            sprintf(...),
            array_merge([$format, $label], $ruleArguments)
        );
    }

    /**
     * Returns validation rules with regex alternation intact
     *
     * @return list<string>
     */
    private static function splitValidations(string $rulesString): array
    {
        $validations = [];
        $firstMatch = null;
        $matchPrefix = 'match[';
        $rulesLength = strlen($rulesString);
        for ($offset = 0; $offset < $rulesLength; $offset = $endOffset + 1) {
            if (substr($rulesString, $offset, strlen($matchPrefix)) === $matchPrefix) {
                $matchEnd = static::findMatchEnd($rulesString, $offset + strlen($matchPrefix));
                if ($matchEnd !== null) {
                    $endOffset = $matchEnd;
                    $validation = substr($rulesString, $offset, $endOffset - $offset);
                    // Keep the established order: defer only the first match, not the later ones.
                    if ($firstMatch === null) {
                        $firstMatch = $validation;
                    } else {
                        $validations[] = $validation;
                    }

                    continue;
                }
            }

            $separator = strpos($rulesString, '|', $offset);
            $endOffset = $separator === false ? $rulesLength : $separator;
            $validations[] = substr($rulesString, $offset, $endOffset - $offset);
        }

        if ($firstMatch !== null) {
            $validations[] = $firstMatch;
        }

        return $validations;
    }

    /**
     * Finds the offset just after a match rule
     */
    private static function findMatchEnd(string $rulesString, int $argumentOffset): ?int
    {
        $delimiterOffset = $argumentOffset + strspn($rulesString, " \t\n\r\f\v", $argumentOffset);
        $patternEnd = static::findPatternEnd($rulesString, $delimiterOffset);
        $tailPattern = '/\G[^|]*\]\s*(?=\||\z)/';
        if ($patternEnd !== null && preg_match($tailPattern, $rulesString, $matchTail, 0, $patternEnd) === 1) {
            $tail = $matchTail[0];
            // A pipe between closed rules is not a regex delimiter when the tail starts another bracketed rule.
            if (
                $rulesString[$delimiterOffset] === '|'
                && preg_match('/\A\w+\[/', $tail) === 1
                && preg_match($tailPattern, $rulesString, $ruleTail, 0, $delimiterOffset + 1) === 1
            ) {
                return $delimiterOffset + 1 + strlen($ruleTail[0]);
            }

            $successorBoundary = static::findBracketedSuccessorBoundary(
                $rulesString,
                $argumentOffset,
                $delimiterOffset,
                $patternEnd
            );
            if ($successorBoundary === null) {
                return $patternEnd + strlen($tail);
            }

            // Only ask PCRE to resolve an ambiguous boundary, never to admit a rule.
            $suffixPattern = '/\A([imsxADSUXJunr \r\n]*\s*)(?:,[^|]*)?\]\s*\z/';
            if (preg_match($suffixPattern, $tail, $suffix) === 1) {
                $pattern = substr($rulesString, $delimiterOffset, $patternEnd - $delimiterOffset);
                if (!str_contains($pattern, ',') && static::canCompilePattern($pattern.rtrim($suffix[1]))) {
                    return $patternEnd + strlen($tail);
                }
            }

            return $successorBoundary;
        }

        // Without a usable regex end, look for the rule's own bracket, not the first pipe in its argument.
        $delimiter = $rulesString[$delimiterOffset] ?? '';
        $tailOffset = $delimiter === '|' ? $delimiterOffset + 1 : $argumentOffset;
        $looseEnd = null;
        if (preg_match($tailPattern, $rulesString, $matchTail, 0, $tailOffset) === 1) {
            $looseEnd = $tailOffset + strlen($matchTail[0]);
            // Keep the earlier split if a closing bracket can also introduce another bracketed rule.
            if (preg_match('/\G\|(?:\w*\|)*+\w+\[/', $rulesString, offset: $looseEnd) === 1) {
                return $looseEnd;
            }
        }

        if ($delimiter === '') {
            return $looseEnd;
        }

        $bodyOffset = $delimiterOffset + 1;
        $argumentEnd = static::findMatchArgumentEnd($rulesString, $bodyOffset) ?? $looseEnd;

        // A malformed argument can end in a lone backslash before its rule bracket.
        return $argumentEnd ?? static::findMatchArgumentEnd($rulesString, $bodyOffset, allowTrailingEscape: true);
    }

    /**
     * Finds the rule bracket without treating complete character classes as rule text
     */
    private static function findMatchArgumentEnd(
        string $rulesString,
        int $bodyOffset,
        bool $allowTrailingEscape = false
    ): ?int {
        $escapedCharacter = '\\\\.';
        if ($allowTrailingEscape) {
            $escapedCharacter = '\\\\(?=\]\s*(?:\||\z)) | '.$escapedCharacter;
        }

        $argumentPattern = '~\G(?:'.$escapedCharacter.<<<'REGEX'
                | \[ \^?+ \]?+                       # complete character class
                  (?: \\. | \[:[a-z]+:\] | [^\\\]] )*+ \]
                | (?! \]\s*(?:\||\z) ) [^\\]         # ordinary text, including pipes
            )*+
            \]\s*(?=\||\z)
            ~xs
            REGEX;
        if (preg_match($argumentPattern, $rulesString, $matchTail, 0, $bodyOffset) === 1) {
            return $bodyOffset + strlen($matchTail[0]);
        }

        return null;
    }

    /**
     * Finds the offset just after the closing PHP regex delimiter
     */
    private static function findPatternEnd(string $rulesString, int $delimiterOffset): ?int
    {
        $openingDelimiter = $rulesString[$delimiterOffset] ?? '';
        if ($openingDelimiter === '' || $openingDelimiter === '\\' || ctype_alnum($openingDelimiter)) {
            return null;
        }

        $closingDelimiter = ['(' => ')', '[' => ']', '{' => '}', '<' => '>'][$openingDelimiter] ?? $openingDelimiter;
        $depth = 1;
        $rulesLength = strlen($rulesString);
        for ($offset = $delimiterOffset + 1; $offset < $rulesLength; $offset++) {
            $character = $rulesString[$offset];
            if ($character === '\\') {
                $offset++;

                continue;
            }

            if ($character === $closingDelimiter) {
                if (--$depth === 0) {
                    return $offset + 1;
                }
            } elseif ($character === $openingDelimiter) {
                $depth++;
            }
        }

        return null;
    }

    /**
     * Finds a rule boundary when the delimiter could belong to a following rule
     */
    private static function findBracketedSuccessorBoundary(
        string $rulesString,
        int $argumentOffset,
        int $delimiterOffset,
        int $patternEnd
    ): ?int {
        $beforePatternEnd = substr($rulesString, $argumentOffset, $patternEnd - $argumentOffset - 1);

        // Cross complete rules without balancing brackets: list values can contain literal brackets.
        $successor = '\|(?:\w*\||\w+\[[^|]*\]\s*\|)*+\w+\[[^|]*\z';
        if (preg_match('/\A[^|]*\]\s*(?='.$successor.')/', $beforePatternEnd, $argumentTail) === 1) {
            return $argumentOffset + strlen($argumentTail[0]);
        }

        $bodyOffset = $delimiterOffset - $argumentOffset + 1;
        // Prefer an unescaped bracket; a lone backslash can instead be the last byte of a malformed argument.
        foreach ([false, true] as $allowTrailingEscape) {
            $argumentEnd = static::findMatchArgumentEnd($beforePatternEnd, $bodyOffset, $allowTrailingEscape);
            if (
                $argumentEnd !== null
                && preg_match('/\G'.$successor.'/', $beforePatternEnd, offset: $argumentEnd) === 1
            ) {
                return $argumentOffset + $argumentEnd;
            }
        }

        return null;
    }

    /**
     * Checks candidate regex syntax without matching any inputs
     */
    private static function canCompilePattern(string $pattern): bool
    {
        // An empty subject list only compiles the pattern; the validator owns diagnostics.
        set_error_handler(static fn (): bool => true, E_WARNING);

        try {
            return preg_grep($pattern, []) !== false;
        } finally {
            restore_error_handler();
        }
    }
}
