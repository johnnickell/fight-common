<?php

declare(strict_types=1);

namespace Fight\Test\Common\Application\Validation;

use Fight\Common\Application\Validation\RulesParser;
use Fight\Common\Domain\Exception\DomainException;
use Fight\Test\Common\TestCase\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;

#[CoversClass(RulesParser::class)]
class RulesParserTest extends UnitTestCase
{
    public function test_that_rule_with_no_arguments_is_parsed_correctly(): void
    {
        $result = RulesParser::parse([
            ['field' => 'email', 'label' => 'Email', 'rules' => 'email'],
        ]);

        self::assertSame([
            'email' => [
                ['type' => 'Email', 'args' => [], 'error' => 'Email must be a valid email address'],
            ],
        ], $result);
    }

    public function test_that_rule_with_single_argument_extracts_the_argument_correctly(): void
    {
        $result = RulesParser::parse([
            ['field' => 'name', 'label' => 'Name', 'rules' => 'min_length[5]'],
        ]);

        self::assertSame([
            'name' => [
                ['type' => 'MinLength', 'args' => ['5'], 'error' => 'Name must contain no less than 5 characters'],
            ],
        ], $result);
    }

    public function test_that_rule_with_multiple_arguments_extracts_all_arguments_correctly(): void
    {
        $result = RulesParser::parse([
            ['field' => 'name', 'label' => 'Name', 'rules' => 'range_length[3,10]'],
        ]);

        self::assertSame([
            'name' => [
                ['type' => 'RangeLength', 'args' => ['3', '10'], 'error' => 'Name must contain between 3 and 10 characters'],
            ],
        ], $result);
    }

    public function test_that_multiple_rules_on_a_single_field_are_all_parsed(): void
    {
        $result = RulesParser::parse([
            ['field' => 'email', 'label' => 'Email', 'rules' => 'required|email'],
        ]);

        self::assertSame([
            'email' => [
                ['type' => 'Required', 'args' => [], 'error' => 'Email is required'],
                ['type' => 'Email',    'args' => [], 'error' => 'Email must be a valid email address'],
            ],
        ], $result);
    }

    public function test_that_multiple_field_definitions_are_all_parsed(): void
    {
        $result = RulesParser::parse([
            ['field' => 'username', 'label' => 'Username', 'rules' => 'required'],
            ['field' => 'email',    'label' => 'Email',    'rules' => 'required'],
        ]);

        self::assertArrayHasKey('username', $result);
        self::assertArrayHasKey('email', $result);
        self::assertCount(1, $result['username']);
        self::assertCount(1, $result['email']);
    }

    public function test_that_date_format_rule_is_parsed_correctly(): void
    {
        $result = RulesParser::parse([
            ['field' => 'published_at', 'label' => 'Published At', 'rules' => 'date[Y-m-d]'],
        ]);

        self::assertSame([
            'published_at' => [
                ['type' => 'Date', 'args' => ['Y-m-d'], 'error' => 'Published At must be a valid date in format "Y-m-d"'],
            ],
        ], $result);
    }

    public function test_that_time_format_rule_is_parsed_correctly(): void
    {
        $result = RulesParser::parse([
            ['field' => 'start_time', 'label' => 'Start Time', 'rules' => 'time[H:i:s]'],
        ]);

        self::assertSame([
            'start_time' => [
                ['type' => 'Time', 'args' => ['H:i:s'], 'error' => 'Start Time must be a valid time in format "H:i:s"'],
            ],
        ], $result);
    }

    public function test_that_date_time_format_rule_is_parsed_correctly(): void
    {
        $result = RulesParser::parse([
            ['field' => 'created_at', 'label' => 'Created At', 'rules' => 'date_time[Y-m-d H:i:s]'],
        ]);

        self::assertSame([
            'created_at' => [
                ['type' => 'DateTime', 'args' => ['Y-m-d H:i:s'], 'error' => 'Created At must be a valid date/time in format "Y-m-d H:i:s"'],
            ],
        ], $result);
    }

    public function test_that_match_rule_with_regex_pattern_extracts_the_pattern_correctly(): void
    {
        $result = RulesParser::parse([
            ['field' => 'slug', 'label' => 'Slug', 'rules' => 'match[/[a-z0-9-]+/]'],
        ]);

        self::assertSame([
            'slug' => [
                ['type' => 'Match', 'args' => ['/[a-z0-9-]+/'], 'error' => 'Slug must match the regular expression "/[a-z0-9-]+/"'],
            ],
        ], $result);
    }

    public function test_that_custom_error_message_is_passed_through_for_the_correct_rule(): void
    {
        $result = RulesParser::parse([
            [
                'field'  => 'slug',
                'label'  => 'Slug',
                'rules'  => 'required',
                'errors' => ['required' => '%s cannot be left blank'],
            ],
        ]);

        self::assertSame('Slug cannot be left blank', $result['slug'][0]['error']);
    }

    public function test_that_field_definition_without_errors_key_uses_default_error_messages(): void
    {
        $result = RulesParser::parse([
            ['field' => 'username', 'label' => 'Username', 'rules' => 'required'],
        ]);

        self::assertSame('Username is required', $result['username'][0]['error']);
    }

    public function test_that_custom_error_for_one_rule_does_not_affect_other_rules_on_the_same_field(): void
    {
        $result = RulesParser::parse([
            [
                'field'  => 'email',
                'label'  => 'Email',
                'rules'  => 'required|email',
                'errors' => ['email' => '%s must be a proper email address'],
            ],
        ]);

        self::assertSame('Email is required',              $result['email'][0]['error']);
        self::assertSame('Email must be a proper email address', $result['email'][1]['error']);
    }

    public function test_that_missing_field_key_throws_domain_exception(): void
    {
        $this->expectException(DomainException::class);

        RulesParser::parse([
            ['label' => 'Email', 'rules' => 'required'],
        ]);
    }

    public function test_that_missing_label_key_throws_domain_exception(): void
    {
        $this->expectException(DomainException::class);

        RulesParser::parse([
            ['field' => 'email', 'rules' => 'required'],
        ]);
    }

    public function test_that_missing_rules_key_throws_domain_exception(): void
    {
        $this->expectException(DomainException::class);

        RulesParser::parse([
            ['field' => 'email', 'label' => 'Email'],
        ]);
    }

    public function test_that_non_string_field_key_throws_domain_exception(): void
    {
        $this->expectException(DomainException::class);

        RulesParser::parse([
            ['field' => ['not', 'a', 'string'], 'label' => 'Email', 'rules' => 'required'],
        ]);
    }

    public function test_that_unsupported_rule_name_throws_domain_exception(): void
    {
        $this->expectException(DomainException::class);

        RulesParser::parse([
            ['field' => 'email', 'label' => 'Email', 'rules' => 'unsupported_rule'],
        ]);
    }

    public function test_that_date_rule_with_missing_format_throws_domain_exception(): void
    {
        $this->expectException(DomainException::class);

        RulesParser::parse([
            ['field' => 'published_at', 'label' => 'Published At', 'rules' => 'date[]'],
        ]);
    }

    public function test_that_date_rule_with_invalid_format_throws_domain_exception(): void
    {
        $this->expectException(DomainException::class);

        RulesParser::parse([
            ['field' => 'published_at', 'label' => 'Published At', 'rules' => 'date[q]'],
        ]);
    }

    public function test_that_time_rule_with_missing_format_throws_domain_exception(): void
    {
        $this->expectException(DomainException::class);

        RulesParser::parse([
            ['field' => 'start_time', 'label' => 'Start Time', 'rules' => 'time[]'],
        ]);
    }

    public function test_that_time_rule_with_invalid_format_throws_domain_exception(): void
    {
        $this->expectException(DomainException::class);

        RulesParser::parse([
            ['field' => 'start_time', 'label' => 'Start Time', 'rules' => 'time[q]'],
        ]);
    }

    public function test_that_date_time_rule_with_missing_format_throws_domain_exception(): void
    {
        $this->expectException(DomainException::class);

        RulesParser::parse([
            ['field' => 'created_at', 'label' => 'Created At', 'rules' => 'date_time[]'],
        ]);
    }

    public function test_that_date_time_rule_with_invalid_format_throws_domain_exception(): void
    {
        $this->expectException(DomainException::class);

        RulesParser::parse([
            ['field' => 'created_at', 'label' => 'Created At', 'rules' => 'date_time[q]'],
        ]);
    }

    public function test_that_in_list_rule_generates_error_with_list_of_values(): void
    {
        $result = RulesParser::parse([
            ['field' => 'role', 'label' => 'Role', 'rules' => 'in_list[admin,user,guest]'],
        ]);

        self::assertSame('Role must be one of [admin,user,guest]', $result['role'][0]['error']);
    }

    #[TestWith(['match[/^([a-z]|red|blue)$/]|required|min_length[3]'])]
    #[TestWith(['|match[/^([a-z]|red|blue)$/]||required|min_length[3]|'])]
    public function test_that_match_rule_preserves_alternation_and_following_bare_and_bracketed_rules(string $rules): void
    {
        $result = RulesParser::parse([['field' => 'slug', 'label' => 'Slug', 'rules' => $rules]]);

        self::assertSame(['Required', 'MinLength', 'Match'], array_column($result['slug'], 'type'));
        self::assertSame([[], ['3'], ['/^([a-z]|red|blue)$/']], array_column($result['slug'], 'args'));
    }

    public function test_that_match_rule_leaves_an_identical_literal_in_a_later_rules_arguments(): void
    {
        $result = RulesParser::parse([
            ['field' => 'value', 'label' => 'Value', 'rules' => 'match[/x/]|required|in_list[match[/x/],y]'],
        ]);

        self::assertSame(['Required', 'InList', 'Match'], array_column($result['value'], 'type'));
        self::assertSame([[], ['match[/x/]', 'y'], ['/x/']], array_column($result['value'], 'args'));
    }

    #[TestWith(['/^(red|email[0-9])$/'])]
    #[TestWith(['/^(red]|email[0-9])$/'])]
    #[TestWith(['/^(red[0-9]|email[0-9]|blue)$/'])]
    public function test_that_match_rule_keeps_a_rule_like_regex_alternative(string $pattern): void
    {
        $result = RulesParser::parse([
            ['field' => 'value', 'label' => 'Value', 'rules' => 'match['.$pattern.']|required'],
        ]);

        self::assertSame(['Required', 'Match'], array_column($result['value'], 'type'));
        self::assertSame([[], [$pattern]], array_column($result['value'], 'args'));
    }

    public function test_that_a_second_match_rule_keeps_alternation_in_its_original_position(): void
    {
        $result = RulesParser::parse([
            ['field' => 'value', 'label' => 'Value', 'rules' => 'match[/red/]|match[/^(red|blue)$/]|required'],
        ]);

        self::assertSame(['Match', 'Required', 'Match'], array_column($result['value'], 'type'));
        self::assertSame([['/^(red|blue)$/'], [], ['/red/']], array_column($result['value'], 'args'));
    }

    #[TestWith(['match[/x]|in_list[/y,z]|required', ['InList', 'Required', 'Match'], [['/y', 'z'], [], ['/x']]])]
    #[TestWith(['match[/[x]|in_list[/y,z]|required', ['InList', 'Required', 'Match'], [['/y', 'z'], [], ['/[x']]])]
    #[TestWith([
        'match[/[x]|required|in_list[items[z],z]',
        ['Required', 'InList', 'Match'],
        [[], ['items[z]', 'z'], ['/[x']]
    ])]
    #[TestWith(['match[[x]|in_list[/y,z]|required', ['InList', 'Required', 'Match'], [['/y', 'z'], [], ['[x']]])]
    #[TestWith(['match[/x]||required|in_list[match[/y/],z]', ['Required', 'InList', 'Match'], [[], ['match[/y/]', 'z'], ['/x']]])]
    #[TestWith(['match[/x]|match[/^(red|blue)$/]', ['Match', 'Match'], [['/^(red|blue)$/'], ['/x']]])]
    #[TestWith(['match[|x]|min_length[3]', ['MinLength', 'Match'], [['3'], ['|x']]])]
    #[TestWith(['match[ |x ]|required|min_length[3]', ['Required', 'MinLength', 'Match'], [[], ['3'], ['|x']]])]
    #[TestWith([
        'match[/^(red|blue)\\]|required|in_list[z,/]|max_length[6]',
        ['Required', 'InList', 'MaxLength', 'Match'],
        [[], ['z', '/'], ['6'], ['/^(red|blue)\\']]
    ])]
    #[TestWith([
        'match[/red\\]|blue]|in_list[z,/]|max_length[6]',
        ['InList', 'MaxLength', 'Match'],
        [['z', '/'], ['6'], ['/red\\]|blue']]
    ])]
    public function test_that_a_malformed_match_rule_keeps_its_neighbors(
        string $rules,
        array $types,
        array $arguments
    ): void {
        $result = RulesParser::parse([['field' => 'value', 'label' => 'Value', 'rules' => $rules]]);

        self::assertSame($types, array_column($result['value'], 'type'));
        self::assertSame($arguments, array_column($result['value'], 'args'));
    }

    #[TestWith(['in_list[café,match[/x/]]', ['InList'], [['café', 'match[/x/]']]])]
    #[TestWith(['in_list[café,match[/x/]]|match[/x/]|required', ['InList', 'Required', 'Match'], [['café', 'match[/x/]'], [], ['/x/']]])]
    public function test_that_match_text_in_list_arguments_is_not_a_match_rule(
        string $rules,
        array $types,
        array $arguments
    ): void {
        $result = RulesParser::parse([['field' => 'value', 'label' => 'Value', 'rules' => $rules]]);

        self::assertSame($types, array_column($result['value'], 'type'));
        self::assertSame($arguments, array_column($result['value'], 'args'));
    }

    #[TestWith(['#^(red\\#|email[0-9])$#i'])]
    #[TestWith(['{^(r{1}|email[0-9])$}i'])]
    public function test_that_match_rule_preserves_escaped_and_paired_regex_delimiters(string $pattern): void
    {
        $result = RulesParser::parse([
            ['field' => 'value', 'label' => 'Value', 'rules' => 'match[ '.$pattern.' ]|required'],
        ]);

        self::assertSame(['Required', 'Match'], array_column($result['value'], 'type'));
        self::assertSame([[], [$pattern]], array_column($result['value'], 'args'));
    }

    public function test_that_match_preserves_loose_extra_arguments_and_the_next_rule(): void
    {
        $result = RulesParser::parse([
            ['field' => 'value', 'label' => 'Value', 'rules' => 'match[ /^(red|blue)$/i , extra[ ]|required'],
        ]);

        self::assertSame(['Required', 'Match'], array_column($result['value'], 'type'));
        self::assertSame([[], ['/^(red|blue)$/i', 'extra[']], array_column($result['value'], 'args'));
    }

    #[TestWith(['/^(red|blue)$]|min_length[3]|in_list[a]/'])]
    #[TestWith(['/^(red|blue)\\]|in_list[z]/'])]
    public function test_that_match_keeps_a_compiling_pattern_when_the_boundary_is_ambiguous(string $pattern): void
    {
        $result = RulesParser::parse([
            ['field' => 'value', 'label' => 'Value', 'rules' => 'match['.$pattern.']'],
        ]);

        self::assertSame(['Match'], array_column($result['value'], 'type'));
        self::assertSame([[$pattern]], array_column($result['value'], 'args'));
    }

    #[TestWith(['not_delimited'])]
    #[TestWith(['/x'])]
    #[TestWith(['/^(red|blue)$/q'])]
    #[TestWith(['/[|]|blue\\'])]
    public function test_that_parser_leaves_pattern_validity_to_the_validator(string $pattern): void
    {
        $result = RulesParser::parse([
            ['field' => 'value', 'label' => 'Value', 'rules' => 'match['.$pattern.']|required'],
        ]);

        self::assertSame(['Required', 'Match'], array_column($result['value'], 'type'));
        self::assertSame([[], [$pattern]], array_column($result['value'], 'args'));
    }

    public function test_that_unclosed_match_rule_still_throws_domain_exception(): void
    {
        $this->expectException(DomainException::class);

        RulesParser::parse([['field' => 'value', 'label' => 'Value', 'rules' => 'match[']]);
    }

    public function test_that_match_rule_with_known_bracketed_rule_parses_separately(): void
    {
        $result = RulesParser::parse([
            ['field' => 'slug', 'label' => 'Slug', 'rules' => 'match[/[a-z0-9-]+/]|min_length[5]'],
        ]);

        self::assertCount(2, $result['slug']);
        self::assertSame('MinLength', $result['slug'][0]['type']);
        self::assertSame(['5'], $result['slug'][0]['args']);
        self::assertSame('Match', $result['slug'][1]['type']);
        self::assertSame(['/[a-z0-9-]+/'], $result['slug'][1]['args']);
    }
}
