<?php

declare(strict_types=1);

namespace Fight\Common\Adapter\Routing\Symfony;

use Fight\Common\Application\Routing\Exception\InvalidParameterException;
use Fight\Common\Application\Routing\Exception\MissingParametersException;
use Fight\Common\Application\Routing\Exception\RouteNotFoundException;
use Fight\Common\Application\Routing\Exception\UrlGenerationException;
use Fight\Common\Application\Routing\UrlGenerator;
use Symfony\Component\Routing\Exception\InvalidParameterException as ParameterException;
use Symfony\Component\Routing\Exception\MissingMandatoryParametersException as MissingException;
use Symfony\Component\Routing\Exception\RouteNotFoundException as RouteException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Throwable;

/**
 * Class SymfonyUrlGenerator
 */
readonly class SymfonyUrlGenerator implements UrlGenerator
{
    /**
     * Constructs SymfonyUrlGenerator
     */
    public function __construct(private UrlGeneratorInterface $urlGenerator)
    {
    }

    /**
     * @inheritDoc
     */
    public function generate(string $name, array $parameters = [], array $query = [], bool $absolute = false): string
    {
        try {
            if ($absolute) {
                $referenceType = UrlGeneratorInterface::ABSOLUTE_URL;
            } else {
                $referenceType = UrlGeneratorInterface::ABSOLUTE_PATH;
            }

            $url = $this->urlGenerator->generate(
                $name,
                $parameters,
                $referenceType
            );

            if (!empty($query)) {
                $urlParts = explode('#', $url, 2);
                $separator = str_contains($urlParts[0], '?') ? '&' : '?';
                $urlParts[0] .= $separator.http_build_query($query);
                $url = implode('#', $urlParts);
            }

            return $url;
        } catch (RouteException $exception) {
            throw new RouteNotFoundException(
                $exception->getMessage(),
                $exception->getCode(),
                $exception
            );
        } catch (MissingException $exception) {
            throw new MissingParametersException(
                $exception->getMessage(),
                $exception->getCode(),
                $exception
            );
        } catch (ParameterException $exception) {
            throw new InvalidParameterException(
                $exception->getMessage(),
                $exception->getCode(),
                $exception
            );
        } catch (Throwable $exception) {
            throw new UrlGenerationException(
                $exception->getMessage(),
                $exception->getCode(),
                $exception
            );
        }
    }
}
