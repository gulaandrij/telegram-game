# Project Guidelines

## Project Overview
This is a Symfony 7.4 application following the **Command Query Responsibility Segregation (CQRS)** architecture pattern. The project aims for clear separation of concerns between write operations (Commands) and read operations (Queries).

## Architecture & Design Patterns

### CQRS (Command Query Responsibility Segregation)
The project uses Symfony Messenger to implement two distinct buses:
- **Command Bus**: For operations that change state (Write). These are wrapped in database transactions by default.
- **Query Bus**: For operations that retrieve data (Read). These are synchronous and return values.

For detailed implementation details, refer to `CQRS.md`.

### Key Interfaces
- `App\CQRS\Command\CommandInterface`: Marker for commands.
- `App\CQRS\Command\CommandHandlerInterface`: Interface for command handlers.
- `App\CQRS\Query\QueryInterface`: Marker for queries.
- `App\CQRS\Query\QueryHandlerInterface`: Interface for query handlers.
- `App\CQRS\Bus\CommandBusInterface`: Service for dispatching commands.
- `App\CQRS\Bus\QueryBusInterface`: Service for asking queries.

## Project Structure

- `src/CQRS/`: Core CQRS interfaces and bus implementations.
- `src/Command/`: Command messages and their respective handlers.
- `src/Query/`: Query messages and their respective handlers.
- `src/Service/`: Business logic services (used by Command Handlers).
- `src/Controller/`: Web controllers (should delegate work to buses).
- `src/Entity/`: Doctrine ORM entities.
- `src/Repository/`: Doctrine repositories (all queries should be placed here).
- `config/`: Application configuration (Messenger, Doctrine, etc.).
- `tests/`: Automated tests (PHPUnit).

## Coding Standards
- **PHP Version**: 8.2 or higher.
- **Style**: Follow Symfony coding standards (PSR-12 based).
- **Naming**: Use descriptive names for Commands (e.g., `CreateUserCommand`) and Queries (e.g., `GetUserByIdQuery`).
- **Handlers**: Use `#[AsMessageHandler(bus: 'command.bus')]` or `#[AsMessageHandler(bus: 'query.bus')]` attributes.
- **Business Logic**: All business logic must be placed in **Services** (`src/Service/`). Command handlers should orchestrate services.
- **Data Access**: All read operations (Queries) should be implemented in **Repositories** (`src/Repository/`). Query handlers should delegate to repository methods.

## Testing & Verification
- **Testing Framework**: PHPUnit.
- **How to Run Tests**: Run `./vendor/bin/phpunit` from the project root.
- **Strategy**: 
    - Always ensure your changes don't break existing tests.
    - Write unit or integration tests for new business logic introduced in command/query handlers.
    - Verify command/query flow using the respective buses.

## Development Workflow
- Before submitting changes, ensure the project builds and all tests pass.
- Maintain consistency with the existing CQRS structure when adding new features.
