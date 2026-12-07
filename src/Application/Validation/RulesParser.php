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

            $matchString = null;
            if (StringObject::create($rule['rules'])->contains('match[')) {
                [$rulesString, $matchString] = static::extractMatchString(
                    $rule['rules']
                );
                $rule['rules'] = $rulesString;
            }

            $validations = explode('|', $rule['rules']);

            if ($matchString !== null) {
                $validations[] = $matchString;
            }

            foreach ($validations as $validation) {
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
     * Extracts the match rule so it can still run after the other rules
     *
     * @return array{string, ?string}
     */
    private static function extractMatchString(string $rulesString): array
    {
        if (preg_match('/(?:^|\|)\Kmatch\[/', $rulesString, $matchStart, PREG_OFFSET_CAPTURE) !== 1) {
            return [$rulesString, null];
        }

        [$matchPrefix, $matchStartOffset] = $matchStart[0];
        $argumentOffset = $matchStartOffset + strlen($matchPrefix);
        $delimiterOffset = $argumentOffset + strspn($rulesString, " \t\n\r\f\v", $argumentOffset);
        $patternEndOffset = static::findPatternEnd($rulesString, $delimiterOffset) ?? $argumentOffset;
        if (preg_match('/\G[^|]*\]\s*(?=\||\z)/', $rulesString, $matchTail, 0, $patternEndOffset) !== 1) {
            return [$rulesString, null];
        }

        $matchLength = $patternEndOffset + strlen($matchTail[0]) - $matchStartOffset;

        return [
            substr_replace($rulesString, '', $matchStartOffset, $matchLength),
            substr($rulesString, $matchStartOffset, $matchLength)
        ];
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
            } elseif ($character === $closingDelimiter) {
                if (--$depth === 0) {
                    return $offset + 1;
                }
            } elseif ($character === $openingDelimiter) {
                $depth++;
            }
        }

        return null;
    }
}
