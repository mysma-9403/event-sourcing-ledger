<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use EventSourcingLedger\Application\Handler\AccountCommandHandler;
use EventSourcingLedger\Application\Query\AccountQueryService;
use EventSourcingLedger\Infrastructure\EventStore\SqliteEventStore;
use EventSourcingLedger\Infrastructure\Repository\AccountRepository;
use EventSourcingLedger\Presentation\Api\ApiController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

// Bootstrap
$databasePath = __DIR__ . '/../var/ledger.db';

if (!is_dir(dirname($databasePath))) {
    mkdir(dirname($databasePath), 0755, true);
}

$eventStore = new SqliteEventStore($databasePath);
$repository = new AccountRepository($eventStore);
$commandHandler = new AccountCommandHandler($repository);
$queryService = new AccountQueryService($eventStore);
$controller = new ApiController($commandHandler, $queryService);

// Handle request
$request = Request::createFromGlobals();
$method = $request->getMethod();
$path = $request->getPathInfo();

// Simple routing
$response = match (true) {
    // Accounts
    $method === 'GET' && $path === '/accounts' => $controller->listAccounts(),
    $method === 'POST' && $path === '/accounts' => $controller->openAccount($request),
    $method === 'GET' && preg_match('#^/accounts/([a-f0-9-]+)$#', $path, $m) => $controller->getAccount($m[1]),
    $method === 'GET' && preg_match('#^/accounts/([a-f0-9-]+)/history$#', $path, $m) => $controller->getAccountHistory($m[1]),

    // Transactions
    $method === 'POST' && preg_match('#^/accounts/([a-f0-9-]+)/deposit$#', $path, $m) => $controller->deposit($m[1], $request),
    $method === 'POST' && preg_match('#^/accounts/([a-f0-9-]+)/withdraw$#', $path, $m) => $controller->withdraw($m[1], $request),
    $method === 'POST' && $path === '/transfers' => $controller->transfer($request),

    // Stats
    $method === 'GET' && $path === '/stats/balances' => $controller->getTotalBalances(),

    // API Info
    $method === 'GET' && $path === '/' => new JsonResponse([
        'name' => 'Event Sourcing Transaction Ledger',
        'version' => '1.0.0',
        'description' => 'A demo project showcasing Event Sourcing and CQRS patterns in PHP 8.3',
        'endpoints' => [
            'GET /' => 'API information',
            'GET /accounts' => 'List all accounts',
            'POST /accounts' => 'Open a new account',
            'GET /accounts/{id}' => 'Get account details',
            'GET /accounts/{id}/history' => 'Get transaction history',
            'POST /accounts/{id}/deposit' => 'Deposit money',
            'POST /accounts/{id}/withdraw' => 'Withdraw money',
            'POST /transfers' => 'Transfer between accounts',
            'GET /stats/balances' => 'Get total balances by currency',
        ],
        'author' => 'Maciej Myszkiewicz',
        'repository' => 'https://github.com/mysma-9403/event-sourcing-ledger',
    ]),

    default => new JsonResponse([
        'success' => false,
        'error' => 'Not Found',
        'path' => $path,
        'method' => $method,
    ], Response::HTTP_NOT_FOUND),
};

$response->headers->set('Content-Type', 'application/json');
$response->send();
