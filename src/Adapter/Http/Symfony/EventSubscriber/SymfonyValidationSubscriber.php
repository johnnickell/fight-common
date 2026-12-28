<?php

declare(strict_types=1);

namespace Fight\Common\Adapter\Http\Symfony\EventSubscriber;

use Fight\Common\Adapter\Validation\SchemaProjection;
use Fight\Common\Application\Attribute\JsonBody;
use Fight\Common\Application\Attribute\Validation;
use Fight\Common\Application\Validation\Data\JsonObjectDecoder;
use Fight\Common\Application\Validation\Exception\ValidationException;
use Fight\Common\Application\Validation\ValidationService;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Class SymfonyValidationSubscriber
 */
readonly class SymfonyValidationSubscriber implements EventSubscriberInterface
{
    /**
     * Constructs SymfonyValidationSubscriber
     */
    public function __construct(private ValidationService $validationService)
    {
    }

    /**
     * @inheritDoc
     */
    public static function getSubscribedEvents(): array
    {
        // In Symfony 8.1, controller argument attributes including IsGranted run at -10000.
        return [KernelEvents::CONTROLLER_ARGUMENTS => ['validateControllerInput', -10001]];
    }

    /**
     * Validates the resolved Action's declared input after Symfony's permission checks
     */
    public function validateControllerInput(ControllerArgumentsEvent $event): void
    {
        $validation = $event->getAttributes(Validation::class)[0] ?? null;
        if ($validation === null) {
            return;
        }

        $request = $event->getRequest();
        try {
            if ($event->getAttributes(JsonBody::class) !== []) {
                $input = JsonObjectDecoder::decode($request->getContent());
                $data = $this->validationService->validateDeclared($input, $validation);
                $request->request->replace($data->toArray());

                return;
            }

            $input = $request->isMethodSafe() ? $request->query->all() : $request->request->all();
            $this->validationService->validate($input, $validation->rules(), $validation->formName() !== null);
        } catch (ValidationException $failure) {
            throw SchemaProjection::publicFailure($validation, $failure) ?? $failure;
        }
    }
}
