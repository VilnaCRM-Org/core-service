# Load Testing Documentation

This directory contains comprehensive load tests for the Core Service REST API using K6.

## Overview

The load tests cover all major REST API endpoints:

- **Health Check**: `/api/health`
- **Customers API**: `/api/customers` (GET, POST, PATCH, PUT, DELETE)
- **Customer Types API**: `/api/customer_types` (GET, POST, PATCH, PUT, DELETE)
- **Customer Statuses API**: `/api/customer_statuses` (GET, POST, PATCH, PUT, DELETE)
- **Cache behavior**: customer hot-read performance and read/write race coverage

## Test Scripts

### Individual Endpoint Tests

- `scripts/rest-api/health.js` - Health check endpoint testing
- `scripts/rest-api/createCustomer.js`, `getCustomer.js`, `getCustomers.js`, `updateCustomer.js`, `replaceCustomer.js`, `deleteCustomer.js` - Customer CRUD operations with realistic data
- `scripts/rest-api/createCustomerType.js`, `getCustomerType.js`, `getCustomerTypes.js`, `updateCustomerType.js`, `deleteCustomerType.js` - Customer type management operations
- `scripts/rest-api/createCustomerStatus.js`, `getCustomerStatus.js`, `getCustomerStatuses.js`, `updateCustomerStatus.js`, `deleteCustomerStatus.js` - Customer status management operations
- `scripts/rest-api/cachePerformance.js` - Warmed customer cache read performance under concurrent load
- `scripts/rest-api/cacheReadWriteRace.js` - Parallel customer read/write coverage for stale-read behavior after updates

### Comprehensive Tests

- Scripts are discovered from `scripts/rest-api/` and `scripts/graphql/`; run `./tests/Load/get-load-test-scenarios.sh` to list the current scenario inventory.

## Running Load Tests

### Quick Start

```bash
# Start the benchmark-friendly worker-mode stack
make start-load-test-stack
make setup-load-test-db

# Run all API load tests with all load levels
make load-tests

# Run specific load test levels
make smoke-load-tests    # Minimal load
make average-load-tests  # Average load
make stress-load-tests   # High load
make spike-load-tests    # Spike load

# Run specific scenario with all load levels
make execute-load-tests-script scenario=getCustomer
make execute-load-tests-script scenario=cachePerformance
make execute-load-tests-script scenario=cacheReadWriteRace

# Run specific scenario with specific load type
./tests/Load/execute-load-test.sh getCustomer true false false false smoke-
./tests/Load/execute-load-test.sh cacheReadWriteRace false true false false average-
```

### Access Token

The scripts sign a token of an administrator with `scripts/dev_token.py`. It is valid for one hour and only for the local stack. To test another environment, put a token of that environment into `LOAD_TEST_ACCESS_TOKEN`.

### Available Test Types

Load test parameters are configured in `config.json.dist`:

- **Smoke**: Basic functionality verification with minimal load
- **Average**: Normal traffic simulation with moderate load
- **Stress**: High load testing to find breaking points
- **Spike**: Extreme load spikes to test resilience

## Test Features

### Realistic Data Generation

- Random customer data with valid emails, phones, and lead sources
- Proper relationships between customers, types, and statuses
- Weighted operation distribution (more reads than writes)

### Comprehensive Coverage

- **Create operations**: POST with valid payloads
- **Read operations**: GET with various filters and pagination
- **Update operations**: PATCH for partial updates
- **Replace operations**: PUT for full replacement
- **Delete operations**: DELETE with proper cleanup

### Benchmark Parity

- Keep GraphQL collection benchmarks comparable by using the same page size and selection set when measuring similar resources.
- The reference-data collection scripts for `customerTypes` and `customerStatuses` intentionally use `edges.node { id value ulid }` without `pageInfo` or `totalCount` so their latency can be compared directly.

### Cache Invalidation and Refresh Coverage

- `cachePerformance` warms up existing customers, then measures hot-cache read latency and the fast-response ratio under concurrent reads.
- `cacheReadWriteRace` warms customer cache entries, mixes reads with updates, and checks whether reads after a short eventual-consistency grace period observe the updated customer values.
- These scenarios reflect the production cache contract: writes perform best-effort tag invalidation and enqueue async refresh work, but they do not synchronously recompute cache entries.
- A small transient stale-read rate can occur during parallel requests while the invalidation/refresh pipeline catches up. The race scenario threshold catches sustained stale reads while allowing the expected eventual-consistency window.
- Deleted customer refresh commands are invalidate-only and should not warm deleted resources back into cache.

### Smart Resource Management

- Setup/teardown for test data
- Memory-efficient resource tracking
- Automatic cleanup of created resources

## Traffic Distribution

The comprehensive test simulates realistic API usage:

- 10% Health checks (monitoring)
- 50% Customer operations (main business logic)
- 20% Customer type operations
- 20% Customer status operations

Within each category:

- 30-40% Create operations
- 20% List operations
- 15% Get specific resource
- 10-15% Update operations
- 5-10% Delete operations

## Configuration

Load test configuration is managed through:

- `config.json` - Main configuration file
- `config.json.dist` - Default configuration template
- Environment variables (API_HOST, API_PORT, ENVIRONMENT)

For reproducible local benchmarking, prefer `make start-load-test-stack` over `make start`. That target composes in `docker-compose.load_test.override.yml`, disables `APP_DEBUG`, and turns off the dev-only `hot_reload`/`watch` FrankenPHP helpers so benchmark latency is not inflated by live-reload tooling.

## Results

Test results are saved in the `results/` directory as JSON files with timestamps:

```
results/
├── customers-smoke-20231021-143022.json
├── api-comprehensive-stress-20231021-143155.json
└── ...
```

## AWS Load Testing

For large-scale load testing on AWS infrastructure:

```bash
make aws-load-tests         # Deploy and run on AWS
make aws-load-tests-cleanup # Clean up AWS resources
```

For local-mode validation against the Floci-backed AWS emulator, export `LOCAL_MODE_ENV=true`. The target bootstraps the required Docker services automatically, resolves the published AWS emulator host port from Docker when workspaces remap it away from `4566`, and falls back to `AWS_EMULATOR_PORT` for static environments.

## Best Practices

1. **Start with smoke tests** to verify basic functionality
2. **Use comprehensive tests** for realistic traffic simulation
3. **Monitor application metrics** during load tests
4. **Scale gradually** from smoke → average → stress → spike
5. **Clean up test data** after testing (automatic in scripts)

## Troubleshooting

### Common Issues

- **Connection refused**: Ensure the API server is running
- **Authentication errors**: Check if endpoints require authentication
- **Memory issues**: Reduce VUs or duration for resource-constrained environments

### Debug Mode

Add `--verbose` flag to K6 commands for detailed output:

```bash
docker run --rm --network host -v "$(pwd)":/app -w /app k6 run --verbose scripts/customers.js
```

## Extending Tests

To add new endpoint tests:

1. Create a new `.js` file in `scripts/` directory
2. Follow the existing pattern with setup/teardown
3. Use the ScenarioUtils and Utils classes
4. Add realistic data generation
5. Include proper error checking with utils.checkResponse()

The test discovery is automatic - new scripts will be included in load test runs.
