A lightweight PSR-11-compatible Application container for explicit composition roots. It is not an
Adapter or framework configuration layer: a consumer using Symfony or another framework should
make its own composition choice and keep that framework's bindings at its boundary.

```
Application\Service
├── Container                     (implements PSR-11 ContainerInterface + ArrayAccess)
└── Exception\NotFoundException   (implements PSR-11 NotFoundExceptionInterface)
```

---

## Table of Contents

1. [When to Use This Container](#when-to-use-this-container)
2. [PSR-11 Compliance](#psr-11-compliance)
3. [Services (Shared)](#services-shared)
4. [Factories (Prototype)](#factories-prototype)
5. [Parameters](#parameters)
6. [ArrayAccess](#arrayaccess)
7. [Complete Example](#complete-example)
8. [NotFoundException](#notfoundexception)

---

## When to Use This Container

- Stand-alone CLI scripts or daemons that need simple, explicit wiring
- Small application roots that choose not to use a framework container
- Test or integration composition where direct factories make dependencies clear
- **Not a replacement for consumer-owned framework configuration** — a framework application may use its own container instead

---

## PSR-11 Compliance

`Fight\Common\Application\Service\Container` implements `Psr\Container\ContainerInterface`:

```php-inline
public function get(string $id): mixed;
public function has(string $id): bool;
```

`get()` throws `NotFoundException` (implements `Psr\Container\NotFoundExceptionInterface`) when the requested service ID has not been registered.

---

## Services (Shared)

`set(string $id, callable $factory): void`

The factory receives the container as its only argument. The first successful result is cached, even if it is `null`. If the factory throws, `get($id)` propagates the exception and the next lookup retries the factory.

```php-inline
use Fight\Common\Application\Service\Container;

$container = new Container();

$container->set('logger', function (Container $container): LoggerInterface {
    return new Monolog\Logger('app');
});

$logger = $container->get('logger');      // same instance every time
```

Use `set()` for objects that should be singletons within the container: database connections, repositories, routers, mailers, etc.

---

## Factories (Prototype)

`factory(string $id, callable $factory): void`

Same signature as `set()`, but the factory is invoked **fresh on every `get()` call**.

```php-inline
$container->factory('request', fn ($container) => Request::fromGlobals());

$firstRequest = $container->get('request');   // new instance
$secondRequest = $container->get('request');   // different instance
```

Use `factory()` for objects that must not be shared: request objects, command instances, or any stateful value that should be created anew each time.

---

## Parameters

Simple key-value store completely separate from services. Parameters do not overlap with `get()`/`has()`.

```php-inline
$container->setParameter('db.host', 'localhost');
$container->setParameter('db.name', 'myapp');
$container->setParameter('db.port', 3306);

$container->getParameter('db.host');              // 'localhost'
$container->getParameter('db.port', 5432);        // 3306 (default unused)
$container->getParameter('db.user', 'root');      // 'root' (no such parameter)
$container->hasParameter('db.host');              // true
$container->removeParameter('db.host');
```

---

## ArrayAccess

`Container` implements `ArrayAccess`, which delegates to the parameter store:

```php-inline
$container['db.host'] = 'localhost';

echo $container['db.host'];                       // 'localhost'
isset($container['db.host']);                     // true
unset($container['db.host']);
```

This is a convenience shorthand for parameter access — it does **not** interact with `set()`/`get()` services.

---

## Complete Example

A stand-alone application wired through the container:

```php-inline
use Fight\Common\Application\Service\Container;

$container = new Container();

// --- Parameters ---
$container->setParameter('db.host', 'localhost');
$container->setParameter('db.name', 'myapp');
$container->setParameter('db.user', 'root');
$container->setParameter('db.pass', 'secret');

// --- Shared services ---
$container->set('pdo', function (Container $container): PDO {
    return new PDO(
        sprintf(
            'mysql:host=%s;dbname=%s',
            $container->getParameter('db.host'),
            $container->getParameter('db.name')
        ),
        $container->getParameter('db.user'),
        $container->getParameter('db.pass')
    );
});

$container->set('user_repository', function (Container $container): UserRepository {
    return new UserRepository($container->get('pdo'));
});

$container->set('mailer', function (Container $container): MailerInterface {
    return new SmtpMailer('smtp.example.com', 587);
});

// --- Prototype factories ---
$container->factory('request', fn (Container $container) => Request::fromGlobals());

// --- Usage ---
$userRepository = $container->get('user_repository');
$users = $userRepository->findAll();

$mailer = $container->get('mailer');
$mailer->send(new WelcomeEmail($users[0]));
```

---

## NotFoundException

`Fight\Common\Application\Service\Exception\NotFoundException`

Extends `\Exception` and implements `Psr\Container\NotFoundExceptionInterface`. Thrown when `get()` is called with a service ID that has not been registered via `set()` or `factory()`.

```php-inline
use Fight\Common\Application\Service\Exception\NotFoundException;

try {
    $container->get('nonexistent');
} catch (NotFoundException $e) {
    echo $e->getMessage();       // "Service 'nonexistent' not found."
}
```

Note that `getParameter()` does **not** throw — it returns the provided default (or `null`) for missing keys.
