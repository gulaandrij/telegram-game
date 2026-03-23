# CQRS Documentation

This project implements the Command Query Responsibility Segregation (CQRS) pattern using the Symfony Messenger component. This pattern separates state-modifying operations (Commands) from data-retrieval operations (Queries), improving maintainability and scalability.

## Architecture Overview

The implementation consists of two dedicated buses:
1. **Command Bus**: Used for all write operations. It is configured with the `doctrine_transaction` middleware to ensure all commands are executed within a database transaction.
2. **Query Bus**: Used for all read operations. It is configured to return values synchronously using Symfony's `HandleTrait`.

### Asynchronous Processing

Commands can be processed asynchronously by routing them to a transport (e.g., `async`). This is useful for long-running tasks that shouldn't block the user's request.
Configuration for asynchronous routing is handled in `config/packages/messenger.yaml`.

### Core Interfaces

- `App\CQRS\Command\CommandInterface`: Marker interface for all Command messages.
- `App\CQRS\Command\CommandHandlerInterface`: Interface for Command handlers.
- `App\CQRS\Query\QueryInterface`: Marker interface for all Query messages.
- `App\CQRS\Query\QueryHandlerInterface`: Interface for Query handlers.

### Bus Interfaces

To decouple the application logic from the Messenger component, we use the following bus abstractions:
- `App\CQRS\Bus\CommandBusInterface`: Dispatches commands.
- `App\CQRS\Bus\QueryBusInterface`: Asks (handles) queries and returns results.

---

## Usage Guide

### 1. Creating a Command

A **Command** should represent a specific intent to change the state of the system.

```php
namespace App\Command;

use App\CQRS\Command\CommandInterface;

final readonly class CreateUserCommand implements CommandInterface
{
    public function __construct(
        public string $email,
        public string $plainPassword,
    ) {}
}
```

### 2. Creating a Command Handler

A **Command Handler** orchestrates the execution of a Command by calling one or more **Services**. All business logic should be contained within Services, not the handler itself.

```php
namespace App\Command;

use App\CQRS\Command\CommandHandlerInterface;
use App\Service\UserRegistrationService;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final class CreateUserHandler implements CommandHandlerInterface
{
    public function __construct(
        private UserRegistrationService $registrationService
    ) {}

    public function __invoke(CreateUserCommand $command): void
    {
        // Delegate business logic to the service
        $this->registrationService->register($command->email, $command->plainPassword);
    }
}
```

### 3. Business Logic in Services

Services (located in `src/Service/`) should contain the core business rules and logic of the application. They are reused by Command Handlers and other services.

```php
namespace App\Service;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final readonly class UserRegistrationService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserPasswordHasherInterface $passwordHasher
    ) {}

    public function register(string $email, string $plainPassword): void
    {
        $user = new User($email);
        $user->setPassword($this->passwordHasher->hashPassword($user, $plainPassword));

        $this->entityManager->persist($user);
    }
}
```

### 4. Creating a Query

A **Query** represents a request for data. It should not modify any state.

```php
namespace App\Query;

use App\CQRS\Query\QueryInterface;

final readonly class GetUserByEmailQuery implements QueryInterface
{
    public function __construct(
        public string $email,
    ) {}
}
```

### 5. Creating a Query Handler

A **Query Handler** fetches and returns the requested data by delegating to a **Repository**. All read operations should be implemented as methods within Doctrine repositories.

```php
namespace App\Query;

use App\CQRS\Query\QueryHandlerInterface;
use App\Repository\UserRepository;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'query.bus')]
final class GetUserByEmailHandler implements QueryHandlerInterface
{
    public function __construct(
        private UserRepository $userRepository
    ) {}

    public function __invoke(GetUserByEmailQuery $query): UserView
    {
        // Delegate data retrieval to the repository
        return $this->userRepository->findViewByEmail($query->email);
    }
}
```

### 6. Read Operations in Repositories

Repositories (located in `src/Repository/`) are responsible for fetching data from the database. For CQRS, you should implement specialized methods that return specific View models or DTOs if needed.

```php
namespace App\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<User>
 */
final class UserRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    public function findViewByEmail(string $email): UserView
    {
        // Implementation of specialized query...
    }
}
```

### 7. Using Buses in Controllers

Inject the bus interfaces into your services or controllers to dispatch commands or ask queries.

```php
namespace App\Controller;

use App\CQRS\Bus\CommandBusInterface;
use App\CQRS\Bus\QueryBusInterface;
use App\Command\CreateUserCommand;
use App\Query\GetUserByEmailQuery;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;

class UserController extends AbstractController
{
    public function __construct(
        private CommandBusInterface $commandBus,
        private QueryBusInterface $queryBus,
    ) {}

    public function create(): Response
    {
        $this->commandBus->dispatch(new CreateUserCommand('user@example.com', 'secret123'));
        
        return new Response('User created');
    }

    public function show(string $email): Response
    {
        $user = $this->queryBus->ask(new GetUserByEmailQuery($email));
        
        return $this->json($user);
    }
}
```

---

## Asynchronous Commands

To make a command asynchronous, you need to route it to a transport in `config/packages/messenger.yaml`.

### 1. Define the Command and Handler
Just like a regular command, but intended for async processing.

```php
// src/Command/LongRunningTaskCommand.php
final readonly class LongRunningTaskCommand implements CommandInterface
{
    public function __construct(public int $taskId) {}
}

// src/Command/LongRunningTaskHandler.php
#[AsMessageHandler(bus: 'command.bus')]
final class LongRunningTaskHandler implements CommandHandlerInterface
{
    public function __invoke(LongRunningTaskCommand $command): void
    {
        // Long running logic here...
    }
}
```

### 2. Configure Routing
In `config/packages/messenger.yaml`:

```yaml
framework:
    messenger:
        routing:
            'App\Command\LongRunningTaskCommand': async
```

### 3. Run the Worker
To process asynchronous messages, you need to start the Messenger worker:

```bash
php bin/console messenger:consume async -vv
```

---

## Configuration Details

### Messenger Configuration (`config/packages/messenger.yaml`)

The buses are defined as follows:

```yaml
framework:
    messenger:
        default_bus: command.bus
        buses:
            command.bus:
                middleware:
                    - doctrine_transaction
            query.bus: []
```

### Service Configuration (`config/services.yaml`)

Handlers are registered using the `#[AsMessageHandler]` attribute directly on the classes.

The concrete bus implementations are explicitly wired to the respective Messenger buses:

```yaml
services:
    App\CQRS\Bus\CommandBus:
        arguments:
            $commandBus: '@command.bus'

    App\CQRS\Bus\QueryBus:
        arguments:
            $queryBus: '@query.bus'
```

---

## How to Run

### Running the Example

1. **Start the Symfony server**:
   ```bash
   symfony serve
   ```
   (Alternatively, use your local web server configured for the project).

2. **Test the Command Bus (Ping)**:
   Dispatches a command that logs a message to the error log.
   ```bash
   curl http://localhost:8000/example/ping?message=HelloCQRS
   ```
   Check your server logs or `var/log/dev.log` to see the message.

3. **Test the Query Bus (Status)**:
   Asks a query that returns the system status.
   ```bash
   curl http://localhost:8000/example/status
   ```

4. **Test Asynchronous Processing**:
   Dispatches a command that is routed to the `async` transport.
   ```bash
   curl http://localhost:8000/example/async-ping?message=AsyncHello
   ```
   To process this command, run the worker:
   ```bash
   php bin/console messenger:consume async -vv
   ```

### Running Tests

When writing integration tests for CQRS components, you can use the kernel to get the buses and verify message handling.

Example test case:
`tests/Integration/CQRS/CQRSEvaluationTest.php`

To run tests:
```bash
vendor/bin/phpunit tests/Integration/CQRS
```

> **Tip**: Ensure `.env.test` is configured with a database (e.g., SQLite) that supports transactions if you are testing commands with the `doctrine_transaction` middleware.
