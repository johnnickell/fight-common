<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\EventSubscriber;

use Fight\Common\Adapter\Http\Symfony\EventSubscriber\SymfonyValidationSubscriber;
use Fight\Common\Adapter\Validation\SchemaProjection;
use Fight\Common\Application\Attribute\JsonBody;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Validation\Exception\ValidationException;
use Fight\Common\Application\Validation\RulesParser;
use Fight\Common\Application\Validation\ValidationCoordinator;
use Fight\Common\Application\Validation\ValidationResult;
use Fight\Common\Application\Validation\ValidationService;
use Fight\Test\Common\TestCase\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

#[CoversClass(SymfonyValidationSubscriber::class)]
#[CoversClass(SchemaProjection::class)]
#[CoversClass(RulesParser::class)]
#[CoversClass(ValidationCoordinator::class)]
#[CoversClass(ValidationResult::class)]
#[CoversClass(ValidationService::class)]
#[CoversClass(ValidationException::class)]
final class SymfonyValidationSubscriberTest extends UnitTestCase
{
    public function test_that_query_and_form_use_their_original_input_bags(): void
    {
        $controller = new class {
            #[Validation(rules: [['field' => 'name', 'label' => 'Name', 'rules' => 'required|alpha']])]
            public function __invoke(): void {}
        };
        $subscriber = new SymfonyValidationSubscriber(new ValidationService());
        $query = new Request(['name' => 'Alice', 'page' => '2'], ['name' => '123']);
        $form = new Request(['name' => '123'], ['name' => 'Alice', 'submit' => 'send'], server: ['REQUEST_METHOD' => 'POST']);

        $subscriber->validateControllerArguments($this->event($controller, $query));
        $subscriber->validateControllerArguments($this->event($controller, $form));

        self::assertSame(['name' => 'Alice', 'page' => '2'], $query->query->all());
        self::assertSame(['name' => 'Alice', 'submit' => 'send'], $form->request->all());
    }

    public function test_that_explicit_controller_event_calls_validate_the_form(): void
    {
        $controller = new class {
            #[Validation(rules: [['field' => 'name', 'label' => 'Name', 'rules' => 'required|alpha']])]
            public function __invoke(): void {}
        };
        $request = Request::create('/submit?name=Alice', 'POST', ['name' => '123']);
        $subscriber = new SymfonyValidationSubscriber(new ValidationService());
        $event = new ControllerEvent(
            $this->createStub(HttpKernelInterface::class),
            $controller,
            $request,
            HttpKernelInterface::MAIN_REQUEST
        );

        $this->expectException(ValidationException::class);

        $subscriber->validateControllerInput($event);
    }

    public function test_that_json_without_a_validation_declaration_leaves_the_request_alone(): void
    {
        $controller = new class {
            #[JsonBody]
            public function __invoke(): void {}
        };
        $request = Request::create('/submit', 'POST', ['original' => 'value'], content: '{');
        $subscriber = new SymfonyValidationSubscriber(new ValidationService());

        $subscriber->validateControllerArguments($this->event($controller, $request));

        self::assertSame(['original' => 'value'], $request->request->all());
    }

    public function test_that_named_nonexportable_form_keeps_the_original_validation_failure(): void
    {
        $controller = new class {
            #[JsonBody]
            #[Validation(formName: 'email', rules: [['field' => 'email', 'label' => 'Email', 'rules' => 'email']])]
            public function __invoke(): void {}
        };
        $request = Request::create('/submit', 'POST', content: '{"email":"not an email"}');
        $subscriber = new SymfonyValidationSubscriber(new ValidationService());

        try {
            $subscriber->validateControllerArguments($this->event($controller, $request));
            self::fail('Expected the declared email rule to fail.');
        } catch (ValidationException $failure) {
            self::assertSame(ValidationException::class, $failure::class);
            self::assertArrayHasKey('email', $failure->getErrors());
        }
    }

    private function event(callable $controller, Request $request): ControllerArgumentsEvent
    {
        return new ControllerArgumentsEvent(
            $this->createStub(HttpKernelInterface::class),
            $controller,
            [],
            $request,
            HttpKernelInterface::MAIN_REQUEST
        );
    }
}
