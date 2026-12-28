<?php

declare(strict_types=1);

namespace Fight\Common\Adapter\Validation;

use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Validation\Exception\ValidationException;
use Fight\Common\Application\Validation\RulesParser;
use Fight\Common\Domain\Exception\DomainException;
use Fight\Common\Domain\Value\Basic\StringObject;
use ReflectionClass;
use RuntimeException;

/**
 * Class SchemaProjection
 *
 * @internal
 * @phpstan-type PublicRule array{type: string, args: list<string>, message: string, depends_on: list<string>}
 * @phpstan-type PublicField array{client_field: string, rules: list<PublicRule>}
 */
final class SchemaProjection
{
    public const string FILE_SUFFIX = '.validations.json';

    /**
     * Generates canonical JSON files for named declarations on the supplied Actions
     *
     * @phpstan-param iterable<class-string> $actions
     *
     * @return array<string, string>
     */
    public static function generate(iterable $actions): array
    {
        $forms = [];
        foreach ($actions as $action) {
            foreach ((new ReflectionClass($action))->getMethods() as $method) {
                foreach ($method->getAttributes(Validation::class) as $attribute) {
                    $validation = $attribute->newInstance();
                    $formName = $validation->formName();
                    if ($formName === null) {
                        continue;
                    }
                    if (!self::identifier($formName)) {
                        throw new RuntimeException(sprintf('Invalid public form name "%s".', $formName));
                    }
                    if (isset($forms[$formName])) {
                        throw new RuntimeException(sprintf('Duplicate public form name "%s".', $formName));
                    }
                    $forms[$formName] = ['fields' => self::fields($formName, $validation)];
                }
            }
        }
        ksort($forms, SORT_STRING);

        $revision = hash('sha256', self::encode(['schema_version' => 1, 'forms' => (object) $forms]));
        $files = [];
        foreach ($forms as $formName => $form) {
            $files[$formName.self::FILE_SUFFIX] = self::encode([
                'schema_version' => 1,
                'revision'       => $revision,
                'form_name'      => $formName,
                'fields'         => $form['fields']
            ])."\n";
        }

        return $files;
    }

    /**
     * Creates a public failure when only safe, exportable rule messages are present
     */
    public static function publicFailure(
        Validation $validation,
        ValidationException $failure
    ): ?PublicFormValidationFailed {
        $formName = $validation->formName();
        if (!$failure->hasOnlyPublicRuleFailures() || $formName === null || !self::identifier($formName)) {
            return null;
        }

        try {
            $fields = self::fields($formName, $validation);
        } catch (RuntimeException) {
            // A form that cannot be exported cannot supply public failure details.
            return null;
        }

        $errors = $failure->getErrors();
        $publicErrors = [];
        foreach ($errors as $field => $messages) {
            $publicErrors[$field] = array_intersect($messages, array_column($fields[$field]['rules'] ?? [], 'message'));
        }

        return $publicErrors === $errors && $errors !== [] ? PublicFormValidationFailed::fromErrors($errors) : null;
    }

    /**
     * Checks a canonical bounded public identifier
     */
    public static function identifier(string $name): bool
    {
        return (bool) preg_match('/\A[a-z][a-z0-9_]{0,63}\z/D', $name);
    }

    /**
     * Returns browser-safe fields and rules for a named declaration
     *
     * @return array<string, PublicField>
     */
    private static function fields(string $formName, Validation $validation): array
    {
        $definitions = array_filter(
            $validation->rules(),
            static fn (array $rule): bool => !($rule['serverOnly'] ?? false)
        );
        try {
            $parsed = RulesParser::parse($definitions);
        } catch (DomainException $exception) {
            throw new RuntimeException(
                sprintf('Invalid rules for public form "%s": %s', $formName, $exception->getMessage()),
                0,
                $exception
            );
        }
        if ($parsed === [] || count($parsed) > 64) {
            throw new RuntimeException(sprintf('Public form "%s" requires 1–64 public fields.', $formName));
        }

        $clientFields = [];
        foreach (array_keys($parsed) as $field) {
            if (!self::identifier((string) $field)) {
                throw new RuntimeException(sprintf('Invalid public field "%s" on form "%s".', $field, $formName));
            }
            $clientFields[$field] = StringObject::create($field)->toCamelCase()->toString();
        }
        if (count(array_unique($clientFields)) !== count($clientFields)) {
            throw new RuntimeException(sprintf('Ambiguous client field names on public form "%s".', $formName));
        }

        $fields = [];
        foreach ($parsed as $field => $parsedRules) {
            if ($parsedRules === [] || count($parsedRules) > 16) {
                throw new RuntimeException(sprintf('Public field "%s.%s" requires 1–16 rules.', $formName, $field));
            }
            $rules = [];
            foreach ($parsedRules as $rule) {
                $rules[] = self::rule($formName.'.'.$field, $rule, $clientFields);
            }
            $fields[$field] = ['client_field' => $clientFields[$field], 'rules' => $rules];
        }
        ksort($fields, SORT_STRING);

        return $fields;
    }

    /**
     * Projects one parsed rule and its client-side comparison dependencies
     *
     * @phpstan-param array{type: string, args: string[], error: string} $rule
     * @phpstan-param array<string, string> $clientFields
     *
     * @return PublicRule
     */
    private static function rule(string $field, array $rule, array $clientFields): array
    {
        $type = $rule['type'];
        $arguments = array_values($rule['args']);
        $dependsOn = [];
        $supported = match ($type) {
            'Required'               => $arguments === [],
            'Type'                   => $arguments === ['string'],
            'MinLength', 'MaxLength' => count($arguments) === 1
                && preg_match('/\A(?:0|[1-9][0-9]{0,3})\z/D', $arguments[0]) === 1,
            'Same'                   => count($arguments) === 1 && isset($clientFields[$arguments[0]]),
            default                  => false
        };
        if (!$supported) {
            throw new RuntimeException(sprintf('Unsupported public rule "%s" or arguments on "%s".', $type, $field));
        }
        if ($type === 'Same') {
            $dependsOn[] = $clientFields[$arguments[0]];
        }

        $message = $rule['error'];
        if (
            $message === '' || strlen($message) > 200 || preg_match('//u', $message) !== 1
            || preg_match('/[\x00-\x1f\x7f<>]/', $message) === 1
        ) {
            throw new RuntimeException(
                sprintf('Public rule "%s" on "%s" needs a short plain-text message.', $type, $field)
            );
        }

        return [
            'type'       => $type,
            'args'       => $arguments,
            'message'    => $message,
            'depends_on' => $dependsOn
        ];
    }

    /**
     * Encodes the versioned wire representation
     *
     * @param array<string, mixed> $payload
     */
    private static function encode(array $payload): string
    {
        return json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
