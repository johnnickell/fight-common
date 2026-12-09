<?php

declare(strict_types=1);

namespace Fight\Test\Common\Adapter\Http\Symfony;

use Fight\Common\Adapter\Http\Symfony\EventSubscriber\SymfonyValidationSubscriber;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Validation\Exception\ValidationException;
use Fight\Common\Application\Validation\ValidationService;
use Fight\Test\Common\TestCase\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\EventDispatcher\DependencyInjection\CompileListenersPass;
use Symfony\Component\EventDispatcher\DependencyInjection\RegisterListenersPass;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;

#[CoversNothing]
final class SymfonyValidationAutoconfigurationTest extends UnitTestCase
{
    public function test_that_autoconfiguration_validates_a_successful_controller_event_once(): void
    {
        $eventDispatcher = $this->compileEventDispatcher();
        $request = new class (['email' => 'alice@example.test']) extends Request {
            public int $validationInputReads = 0;

            public function isMethodSafe(): bool
            {
                ++$this->validationInputReads;

                return parent::isMethodSafe();
            }
        };

        $eventDispatcher->dispatch($this->controllerEvent($request), KernelEvents::CONTROLLER);

        self::assertSame(1, $request->validationInputReads);
        $listener = $eventDispatcher->getListeners(KernelEvents::CONTROLLER)[0];
        self::assertSame(0, $eventDispatcher->getListenerPriority(KernelEvents::CONTROLLER, $listener));
    }

    public function test_that_autoconfigured_subscriber_rejects_invalid_input(): void
    {
        $eventDispatcher = $this->compileEventDispatcher();
        $request = Request::create('/submit', 'POST', ['email' => 'not-an-email']);

        $this->expectException(ValidationException::class);

        $eventDispatcher->dispatch($this->controllerEvent($request), KernelEvents::CONTROLLER);
    }

    private function compileEventDispatcher(): EventDispatcherInterface
    {
        $container = new ContainerBuilder();
        // Enable both event autoconfiguration routes, as Symfony does for application services.
        $container->registerForAutoconfiguration(EventSubscriberInterface::class)->addTag('kernel.event_subscriber');
        $container->registerAttributeForAutoconfiguration(
            AsEventListener::class,
            static function (ChildDefinition $definition, AsEventListener $attribute): void {
                $definition->addTag('kernel.event_listener', get_object_vars($attribute));
            }
        );
        $container->addCompilerPass(new RegisterListenersPass(), PassConfig::TYPE_BEFORE_REMOVING);
        $container->addCompilerPass(new CompileListenersPass(), PassConfig::TYPE_AFTER_REMOVING);
        $container->register('event_dispatcher', EventDispatcher::class)->addTag('event_dispatcher.dispatcher')
            ->setPublic(true);
        $container->register(ValidationService::class);
        $container->register(SymfonyValidationSubscriber::class)->setAutowired(true)->setAutoconfigured(true);
        $container->compile();

        return $container->get('event_dispatcher');
    }

    private function controllerEvent(Request $request): ControllerEvent
    {
        $controller = new class {
            #[Validation(rules: [['field' => 'email', 'label' => 'Email', 'rules' => 'required|email']])]
            public function submit(): void {}
        };

        return new ControllerEvent(
            $this->createStub(HttpKernelInterface::class),
            [$controller, 'submit'],
            $request,
            HttpKernelInterface::MAIN_REQUEST
        );
    }
}
