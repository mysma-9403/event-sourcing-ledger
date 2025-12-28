# Event Sourcing Transaction Ledger

A demonstration project showcasing **Event Sourcing** and **CQRS** patterns in PHP 8.3, designed to illustrate enterprise-grade architectural patterns commonly used in financial systems.

## Overview

This project implements a simplified banking ledger that stores all account operations as immutable events. Instead of storing only the current state, we store the complete history of changes, enabling:

- **Complete audit trail** - Every transaction is preserved forever
- **Time travel** - Rebuild account state at any point in time
- **Event replay** - Reconstruct read models from events
- **Optimistic locking** - Prevent concurrent modification conflicts

## Architecture

```
┌─────────────────────────────────────────────────────────────────┐
│                        Presentation Layer                        │
│                     (REST API Controller)                        │
└─────────────────────────────────────────────────────────────────┘
                                │
                ┌───────────────┴───────────────┐
                ▼                               ▼
┌───────────────────────────┐   ┌───────────────────────────┐
│    Application Layer      │   │    Application Layer      │
│   (Command Handlers)      │   │   (Query Service)         │
│                           │   │                           │
│  - OpenAccountCommand     │   │  - AccountQueryService    │
│  - DepositMoneyCommand    │   │                           │
│  - WithdrawMoneyCommand   │   │                           │
│  - TransferMoneyCommand   │   │                           │
└───────────────────────────┘   └───────────────────────────┘
                │                               │
                ▼                               ▼
┌───────────────────────────┐   ┌───────────────────────────┐
│      Domain Layer         │   │    Infrastructure Layer   │
│                           │   │      (Projections)        │
│  - Account (Aggregate)    │   │                           │
│  - AccountId (Value Obj)  │   │  - AccountBalanceProj.    │
│  - Money (Value Object)   │   │  - TransactionHistoryProj │
│  - Currency (Enum)        │   │                           │
└───────────────────────────┘   └───────────────────────────┘
                │                               │
                ▼                               ▼
┌─────────────────────────────────────────────────────────────────┐
│                    Infrastructure Layer                          │
│                        (Event Store)                             │
│                                                                  │
│   - InMemoryEventStore (for testing)                            │
│   - SqliteEventStore (for persistence)                          │
│   - Optimistic Locking (version checking)                       │
└─────────────────────────────────────────────────────────────────┘
```

## Key Patterns Demonstrated

### Event Sourcing
Every state change is captured as an immutable event:
- `AccountOpenedEvent`
- `MoneyDepositedEvent`
- `MoneyWithdrawnEvent`
- `TransferInitiatedEvent`

### CQRS (Command Query Responsibility Segregation)
- **Commands** modify state through the aggregate
- **Queries** read from projections built from events

### Domain-Driven Design
- **Aggregates**: `Account` enforces business rules
- **Value Objects**: `Money`, `AccountId`, `Currency`
- **Domain Events**: Capture what happened in the domain

### Optimistic Locking
Prevents concurrent modifications by checking expected version before appending events.

## Requirements

- PHP 8.3+
- Composer
- SQLite extension (for persistence)

## Installation

```bash
git clone https://github.com/mysma-9403/event-sourcing-ledger.git
cd event-sourcing-ledger
composer install
```

## Running the Application

```bash
# Start PHP built-in server
php -S localhost:8000 -t public

# The API is now available at http://localhost:8000
```

## API Endpoints

### Account Management

| Method | Endpoint | Description |
|--------|----------|-------------|
| `GET` | `/accounts` | List all accounts |
| `POST` | `/accounts` | Open a new account |
| `GET` | `/accounts/{id}` | Get account details |
| `GET` | `/accounts/{id}/history` | Get transaction history |

### Transactions

| Method | Endpoint | Description |
|--------|----------|-------------|
| `POST` | `/accounts/{id}/deposit` | Deposit money |
| `POST` | `/accounts/{id}/withdraw` | Withdraw money |
| `POST` | `/transfers` | Transfer between accounts |

### Statistics

| Method | Endpoint | Description |
|--------|----------|-------------|
| `GET` | `/stats/balances` | Total balances by currency |

## Usage Examples

### Open an Account
```bash
curl -X POST http://localhost:8000/accounts \
  -H "Content-Type: application/json" \
  -d '{"owner_name": "Jan Kowalski", "currency": "PLN", "initial_balance_cents": 100000}'
```

### Deposit Money
```bash
curl -X POST http://localhost:8000/accounts/{account_id}/deposit \
  -H "Content-Type: application/json" \
  -d '{"amount_cents": 50000, "description": "Salary"}'
```

### Withdraw Money
```bash
curl -X POST http://localhost:8000/accounts/{account_id}/withdraw \
  -H "Content-Type: application/json" \
  -d '{"amount_cents": 20000, "description": "ATM withdrawal"}'
```

### Transfer Between Accounts
```bash
curl -X POST http://localhost:8000/transfers \
  -H "Content-Type: application/json" \
  -d '{
    "source_account_id": "uuid-source",
    "target_account_id": "uuid-target",
    "amount_cents": 10000
  }'
```

### View Transaction History
```bash
curl http://localhost:8000/accounts/{account_id}/history
```

## Running Tests

```bash
# Run all tests
composer test

# Run with coverage
./vendor/bin/phpunit --coverage-html coverage

# Static analysis
composer analyse
```

## Project Structure

```
src/
├── Application/
│   ├── Command/           # Command DTOs
│   ├── Handler/           # Command handlers
│   └── Query/             # Query services
├── Domain/
│   ├── Account/           # Account aggregate & value objects
│   └── Event/             # Domain events
├── Infrastructure/
│   ├── EventStore/        # Event persistence
│   ├── Projection/        # Read model projections
│   └── Repository/        # Aggregate repositories
└── Presentation/
    └── Api/               # REST API controller
```

## Why Event Sourcing for Banking?

1. **Audit Compliance**: Financial regulations require complete transaction history
2. **Debugging**: Replay events to understand exactly what happened
3. **Analytics**: Build multiple read models from the same event stream
4. **Recovery**: Rebuild state from events after data corruption
5. **Temporal Queries**: Answer questions like "What was the balance on Jan 1st?"

## Extending the Project

### Adding New Events
1. Create a new event class in `src/Domain/Event/`
2. Add handling in `Account::applyEvent()`
3. Update projections to handle the new event
4. Add hydration logic in `SqliteEventStore::hydrateEvent()`

### Adding New Projections
1. Create a new projection class in `src/Infrastructure/Projection/`
2. Implement `project(DomainEvent $event)` method
3. Register in `AccountQueryService`

## Technical Highlights

- **PHP 8.3**: Readonly classes, enums, named arguments, match expressions
- **Immutable Events**: All events are readonly with value semantics
- **Type Safety**: Strict types throughout, PHPStan level 8 compatible
- **SOLID Principles**: Single responsibility, dependency injection
- **Clean Architecture**: Clear separation of concerns

## Author

**Maciej Myszkiewicz**
- Email: mmyszkiewicz@bwcoders.com
- GitHub: [@mysma-9403](https://github.com/mysma-9403)

## License

MIT License - feel free to use this project for learning or as a starting point for your own implementations.
