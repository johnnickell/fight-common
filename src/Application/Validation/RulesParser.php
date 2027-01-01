<?php

declare(strict_types=1);

namespace Fight\Common\Application\Validation;

use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Domain\Exception\DomainException;
use Fight\Common\Domain\Value\Basic\StringObject;

/**
 * Class RulesParser
 *
 * @phpstan-import-type ValidationRule from Validation
 * @phpstan-type ParsedRule array{type: string, args: string[], error: string}
 * @phpstan-type TrackedRule array{type: string, args: string[], error: string, serverOnly: bool}
 */
final class RulesParser
{
    /**
     * Parses validation rules
     *
     * Optional visibility data describes browser export, not submission failures.
     *
     * @param array<int, ValidationRule> $rules
     *
     * @return array<string, array<int, array{type: string, args: string[], error: string, serverOnly?: bool}>>
     * @phpstan-return ($includeVisibility is true ? array<string, list<TrackedRule>> : array<string, list<ParsedRule>>)
     *
     * @throws DomainException When rules are formatted incorrectly
     */
    public static function parse(array $rules, bool $includeVisibility = false): array
    {
        $output = [];

        /**
         * @var ValidationRule $rule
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

                    $parsedRule = [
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

                    $parsedRule = [
                        'type'  => $ruleName->toPascalCase()->toString(),
                        'args'  => $ruleArguments,
                        'error' => $errorMessage
                    ];
                }
                if ($includeVisibility) {
                    $parsedRule['serverOnly'] = $rule['serverOnly'] ?? false;
                }
                $output[$fieldName][] = $parsedRule;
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
      * @phpstan-param ValidationRule $rule
      * @phpstan-param string[] $ruleArguments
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
        $rulesLength = strlen($rulesString);
        for ($offset = 0; $offset < $rulesLength; $offset = $endOffset + 1) {
            $ruleNameLength = strcspn($rulesString, '[|', $offset);
            $ruleNameEnd = $offset + $ruleNameLength;
            $ruleName = substr($rulesString, $offset, $ruleNameLength);
            if (StringObject::create($ruleName)->toUpperUnderscored()->toString() === 'MATCH') {
                if (($rulesString[$ruleNameEnd] ?? '') !== '[') {
                    throw new DomainException('Invalid match pattern: provide a delimited PHP regex inside match[...]');
                }

                $endOffset = static::findMatchEnd($rulesString, $ruleNameEnd + 1);
                $validation = substr($rulesString, $offset, $endOffset - $offset);
                // Only the first exact lowercase match has historically been deferred.
                if ($ruleName === 'match' && $firstMatch === null) {
                    $firstMatch = $validation;
                } else {
                    $validations[] = $validation;
                }

                continue;
            }

            $separator = strpos($rulesString, '|', $ruleNameEnd);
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
    private static function findMatchEnd(string $rulesString, int $argumentOffset): int
    {
        $delimiterOffset = $argumentOffset + strspn($rulesString, " \t\n\r\f\v", $argumentOffset);
        $patternEnd = static::findPatternEnd($rulesString, $delimiterOffset);
        $ruleTail = '/\G([^|,\]]*)(?:,[^|]*)?\]\s*(?=\||\z)/';
        if ($patternEnd !== null && preg_match($ruleTail, $rulesString, $tail, 0, $patternEnd) === 1) {
            $pattern = substr($rulesString, $delimiterOffset, $patternEnd - $delimiterOffset).rtrim($tail[1]);
            if (!str_contains($pattern, ',') && static::canCompilePattern($pattern)) {
                return $patternEnd + strlen($tail[0]);
            }
        }

        throw new DomainException('Invalid match pattern: provide a delimited PHP regex inside match[...]');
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
     * Checks candidate regex syntax without matching any inputs
     */
    private static function canCompilePattern(string $pattern): bool
    {
        // Check syntax without matching input or emitting a PHP warning.
        set_error_handler(static fn (): bool => true, E_WARNING);

        try {
            return preg_grep($pattern, []) !== false;
        } finally {
            restore_error_handler();
        }
    }
}
