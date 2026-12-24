# Advanced Configuration

Welcome to the Advanced Configuration Guide for the Core Service. This guide is designed to help you customize and optimize your setup beyond the basic installation steps.

## Environment Variables

### Configuration

The Core Service utilizes environment variables for configuration to ensure that sensitive information is not hard-coded into the application. Here are the environment variables you can configure:

- `APP_ENV`: Specifies the environment in which the application is running.
- `APP_SECRET`: A secret key used for cryptographic purposes, such as generating CSRF tokens or signing cookies.
- `DATABASE_URL`: The URL for connecting to PostgreSQL, including the username, password, host, port, database name and `serverVersion`.
- `DB_USER`: The username for the local PostgreSQL database.
- `DB_PASSWORD`: The password for the local PostgreSQL database.
- `DB_NAME`: The name of the local PostgreSQL database.
- `DB_PORT`: The port on the host at which the local PostgreSQL database is reachable. Inside the Docker network it is always 5432.
- `DB_VERSION`: The major version of PostgreSQL.
- `CORE_TENANCY_MODE`: `single` puts all data under one tenant. `multi` rejects business requests with 401 until a trusted source of the tenant exists. See [shard-ready-rules.md](shard-ready-rules.md).
- `CORE_DEFAULT_TENANT_ID`: The ULID of the tenant in `single` mode. Do not change it once data exists.
- `EMAIL_QUEUE_NAME`: The name of the queue for sending emails.
- `AWS_SQS_REGION`: The AWS region for SQS.
- `AWS_EMULATOR_HOST`: The Docker hostname for the local AWS emulator (defaults to `aws-emulator`).
- `AWS_EMULATOR_PORT`: The host and container port for the local AWS emulator.
- `AWS_SQS_ENDPOINT`: The HTTP endpoint of the local SQS, for the `.env` files only; the application does not read it.
- `AWS_SQS_KEY`: The AWS access key.
- `AWS_SQS_SECRET`: The AWS secret key.
- `MESSENGER_RETRY_DELAY_MS`: The default retry delay, in milliseconds, used by Messenger retry-aware scripts and local configuration.
- `CUSTOMER_CACHE_DETAIL_TTL`: The lifetime of one cached customer, in seconds (`600` in `.env`).
- `CUSTOMER_CACHE_LOOKUP_TTL`: The lifetime of a cached lookup by e-mail, in seconds (`300`).
- `CUSTOMER_CACHE_COLLECTION_TTL`: The lifetime of a cached collection, in seconds (`300`).
- `CUSTOMER_CACHE_REFERENCE_TTL`: The lifetime of cached types and statuses, in seconds (`1800`).
- `CUSTOMER_CACHE_NEGATIVE_LOOKUP_TTL`: The lifetime of a cached "no such customer", in seconds (`60`).
- `DOMAIN_EVENTS_QUEUE_NAME`: The SQS queue name for asynchronous domain events.
- `FAILED_DOMAIN_EVENTS_QUEUE_NAME`: The SQS queue name for failed domain-event messages.
- `DEAD_DOMAIN_EVENTS_QUEUE_NAME`: The SQS queue name for domain events that failed for good.
- `CACHE_REFRESH_QUEUE_NAME`: The SQS queue name for asynchronous cache refresh work.
- `FAILED_CACHE_REFRESH_QUEUE_NAME`: The SQS queue name for failed cache refresh messages.
- `DOMAIN_EVENTS_TRANSPORT_DSN`: The Messenger DSN for the `domain-events` transport.
- `FAILED_DOMAIN_EVENTS_TRANSPORT_DSN`: The Messenger DSN for the `failed-domain-events` transport.
- `CACHE_REFRESH_TRANSPORT_DSN`: The Messenger DSN for the `cache-refresh` transport.
- `FAILED_CACHE_REFRESH_TRANSPORT_DSN`: The Messenger DSN for the `failed-cache-refresh` transport.
- `STRUCTURIZR_PORT`: The port on which Structurizr is running (for architecture diagrams).
- `REDIS_URL`: The Valkey server of the cache pools, see [Valkey](#valkey).
- `MESSAGE_BROKER_ADDRESS`: `host:port` of the message broker for the metric `messaging_broker_up`. Empty: there is no broker to check.
- `DEAD_DOMAIN_EVENTS_TRANSPORT_DSN`: The Messenger DSN for domain events that failed for good.
- `LOG_LEVEL`: The lowest level that the production log shows.
- `TRUSTED_PROXIES`: The networks whose `X-Forwarded-*` headers count, for Caddy and Symfony. Empty: nobody is trusted.
- `JWT_ISSUER`: The `iss` of the access tokens that the service accepts.
- `JWT_AUDIENCE`: The `aud` of these tokens.
- `JWT_PUBLIC_KEYSET`: The public RSA keys of user-service as a JSON Web Key Set, in the production environment. With `{"keys":[]}` every request gets 401.
- `JWT_PUBLIC_KEYSET_FILE`: A file with this set, in the dev and test environments: `.jwt/keyset.json` by default. `make start` writes it.
- `BUILD_DIGEST`: The release that `/ping` names in `X-Build-Digest`.
- `SERVER_NAME`: The listen address of the API, `:8080` by default. The container never serves TLS.
- `METRICS_ADDRESS`: The listen address of the metrics, `:9090` by default. Do not publish it.
- `FRANKENPHP_LOOP_MAX`: Caps how many requests a single Symfony worker loop handles before FrankenPHP restarts it. This is a worker-mode safety fuse, not a substitute for fixing leaks.
- `FRANKENPHP_SITE_CONFIG`: Passes site-level FrankenPHP directives. Empty by default; `hot_reload` is gone, because it needs the removed Mercure hub.
- `FRANKENPHP_WORKER_CONFIG`: Passes worker-block directives such as `watch` for local development hot reload.

Learn more about [Symfony Environment Variables](https://symfony.com/doc/current/configuration.html#configuring-environment-variables-in-env-files)

## FrankenPHP Runtime

The repository now follows the official FrankenPHP + Symfony Docker layout:

- the main container image is built from `dunglas/frankenphp`,
- the embedded Caddy server is configured through `frankenphp/Caddyfile`,
- the default Docker stack serves the application through FrankenPHP worker mode,
- Symfony `7.4` native worker support is used through `symfony/runtime`, so no legacy `runtime/frankenphp-symfony` bridge package or custom worker bootstrap is required.

## Valkey

The cache pools use one Valkey (or Redis) server, given by `REDIS_URL`. Every key starts with `cs:`, so the server can limit the login of this service to `~cs:*`.

| Form                                                                                                   | Use                                                      |
| ------------------------------------------------------------------------------------------------------ | -------------------------------------------------------- |
| `redis://host:6379/0?timeout=0.5&read_timeout=1`                                                       | One server, without TLS                                  |
| `rediss://user:password@host:6379/0?timeout=0.5&read_timeout=1`                                        | One server with TLS and an ACL user                      |
| `redis:?host[sentinel-1:26379]&host[sentinel-2:26379]&redis_sentinel=<set>&timeout=0.5&read_timeout=1` | Sentinel. Not tested here: the platform plans one server |

Keep both timeouts. Without them a server that does not answer blocks a request for the default of PHP, 60 seconds. When the server is gone, reads go to the database.

### Managing different environments

You can use `.env.test` and `.env.prod` to override variables for other environments.

- **`.env.test`**: Contains environment variables for the testing environment. Use this file to set configurations that should only apply when running tests, such as database connections, API endpoints, and service credentials that are different from your production settings.

- **`.env.prod`**: Holds environment variables for the production environment. This file should include configurations for your live application, such as database URLs, third-party API keys, and any other variables that your application needs to run in production.

#### Best Practices

1. Never commit your `.env.prod` file to version control. This file will likely contain sensitive information that should not be exposed publicly.

2. While your `.env.prod` file should not be committed to version control, your `.env.test` file can be if it does not contain sensitive information. This helps maintain consistency across testing environments.

## Messenger Cache Refresh Transports

Messenger has separate transports for domain events and cache refresh work:

- `domain-events`: asynchronous domain-event delivery.
- `failed-domain-events`: failed domain-event messages after retry exhaustion.
- `cache-refresh`: shared asynchronous transport for proactive cache refresh commands.
- `failed-cache-refresh`: failed cache refresh messages after retry exhaustion.

The `cache-refresh` transport consumes `App\Shared\Application\Command\CacheRefreshCommand` messages. In local development it uses the Floci-backed AWS emulator through `CACHE_REFRESH_TRANSPORT_DSN`; in tests, `config/packages/messenger.yaml` overrides it to `in-memory://` together with `failed-cache-refresh`.

Example local values:

```dotenv
AWS_EMULATOR_HOST=aws-emulator
AWS_EMULATOR_PORT=4566
AWS_SQS_ENDPOINT=http://${AWS_EMULATOR_HOST}:${AWS_EMULATOR_PORT}
AWS_SQS_REGION=us-east-1
AWS_SQS_KEY=fake
AWS_SQS_SECRET=fake
DOMAIN_EVENTS_QUEUE_NAME=domain-events
FAILED_DOMAIN_EVENTS_QUEUE_NAME=failed-domain-events
CACHE_REFRESH_QUEUE_NAME=cache-refresh
FAILED_CACHE_REFRESH_QUEUE_NAME=failed-cache-refresh
DOMAIN_EVENTS_TRANSPORT_DSN=sqs://${AWS_EMULATOR_HOST}:${AWS_EMULATOR_PORT}/${DOMAIN_EVENTS_QUEUE_NAME}?sslmode=disable&region=${AWS_SQS_REGION}&access_key=${AWS_SQS_KEY}&secret_key=${AWS_SQS_SECRET}
FAILED_DOMAIN_EVENTS_TRANSPORT_DSN=sqs://${AWS_EMULATOR_HOST}:${AWS_EMULATOR_PORT}/${FAILED_DOMAIN_EVENTS_QUEUE_NAME}?sslmode=disable&region=${AWS_SQS_REGION}&access_key=${AWS_SQS_KEY}&secret_key=${AWS_SQS_SECRET}
CACHE_REFRESH_TRANSPORT_DSN=sqs://${AWS_EMULATOR_HOST}:${AWS_EMULATOR_PORT}/${CACHE_REFRESH_QUEUE_NAME}?sslmode=disable&region=${AWS_SQS_REGION}&access_key=${AWS_SQS_KEY}&secret_key=${AWS_SQS_SECRET}
FAILED_CACHE_REFRESH_TRANSPORT_DSN=sqs://${AWS_EMULATOR_HOST}:${AWS_EMULATOR_PORT}/${FAILED_CACHE_REFRESH_QUEUE_NAME}?sslmode=disable&region=${AWS_SQS_REGION}&access_key=${AWS_SQS_KEY}&secret_key=${AWS_SQS_SECRET}
```

Both cache refresh transports have `auto_setup: true`. The primary transport retries three times with exponential backoff before moving messages to `failed-cache-refresh`; the failed transport uses the same infinite retry strategy as failed domain events.

The Docker stack runs Floci as the `aws-emulator` service. `FLOCI_HOSTNAME` and `FLOCI_BASE_URL` are set to `aws-emulator` so queue URLs returned to sibling containers remain resolvable inside the Compose network. Run `make aws-emulator-smoke` to verify the local APIs used by helper scripts: SQS, S3, IAM, STS, and EC2.

## Configuring Load Tests

The Core Service includes a comprehensive suite for load testing its endpoints. The configuration for these tests is defined in a JSON file (`tests/Load/config.json.dist`). Below is a guide on how to configure general settings and specific endpoint settings for load testing.

### General Settings

First of all, there are settings common for each testing script. Here is their breakdown:

- `apiHost`: Specifies the hostname for the API to make requests to.
- `apiPort`: Specifies the port for the API to be added to a host.
- `batchSize`: Specifies the batch size, used for inserted entities before script execution.
- `delayBetweenScenarios`: Specifies the delay (in seconds) between scenarios execution.
- `resultsDirectory`: Specifies the directory for storing load test results.
- `customersFileName`: Specifies the name of a `.json` file which contains the data of inserted customers.
- `customersFileLocation`: Specifies the location of a `.json` file with customers, relative to a `/tests/Load` folder.
- `customerTypesFileName`: Specifies the name of a `.json` file for customer types.
- `customerTypesFileLocation`: Specifies the location of the customer types file.
- `customerStatusesFileName`: Specifies the name of a `.json` file for customer statuses.
- `customerStatusesFileLocation`: Specifies the location of the customer statuses file.

### Endpoint Settings

Each endpoint testing config has some common settings. Here is their breakdown:

- `setupTimeoutInMinutes`: Specifies the time (in minutes) for setting up the load testing environment for each script before it will be executed.
- `teardownTimeoutInMinutes`: Specifies the time (in minutes) for finishing the load test script after execution.

- `smoke`: Configuration for smoke testing.
  - `threshold`: Specifies the threshold for response time (in milliseconds).
  - `rps`: Specifies the requests per second (RPS) for the smoke test.
  - `vus`: Specifies the virtual users (VUs) for the smoke test.
  - `duration`: Specifies the duration of the smoke test (in seconds).

- `average`: Configuration for average load testing.
  - `threshold`: Specifies the threshold for response time (in milliseconds).
  - `rps`: Specifies the requests per second (RPS) for average load testing.
  - `vus`: Specifies the virtual users (VUs) for average load testing.
  - `duration`: Specifies the duration of each phase of the load test:
    - `rise`: The duration of the ramp-up phase (in seconds).
    - `plateau`: The duration of the plateau phase (in seconds).
    - `fall`: The duration of the ramp-down phase (in seconds).

- `stress`: Configuration for stress testing.
  - `threshold`: Specifies the threshold for response time (in milliseconds).
  - `rps`: Specifies the requests per second (RPS) for stress testing.
  - `vus`: Specifies the virtual users (VUs) for stress testing.
  - `duration`: Specifies the duration of each phase of the load test:
    - `rise`: The duration of the ramp-up phase (in seconds).
    - `plateau`: The duration of the plateau phase (in seconds).
    - `fall`: The duration of the ramp-down phase (in seconds).

- `spike`: Configuration for spike testing.
  - `threshold`: Specifies the threshold for response time (in milliseconds).
  - `rps`: Specifies the requests per second (RPS) for spike testing.
  - `vus`: Specifies the virtual users (VUs) for spike testing.
  - `duration`: Specifies the duration of each phase of the spike test:
    - `rise`: The duration of the spike ramp-up phase (in seconds).
    - `fall`: The duration of the spike ramp-down phase (in seconds).

Learn more about [Load testing with K6](https://grafana.com/docs/k6/latest/javascript-api/k6/)

### Collection testing settings

Testing of endpoints that return collection requires additional settings, such as a number of items to get with each request:

- `customersToGetInOneRequest`: Amount of customers to retrieve with each request.

### Available Load Test Endpoints

The Core Service has load tests configured for the following endpoints:

#### REST API

- `health` - Health check endpoint
- `createCustomer`, `getCustomer`, `getCustomers`, `updateCustomer`, `replaceCustomer`, `deleteCustomer`
- `createCustomerType`, `getCustomerType`, `getCustomerTypes`, `updateCustomerType`, `deleteCustomerType`
- `createCustomerStatus`, `getCustomerStatus`, `getCustomerStatuses`, `updateCustomerStatus`, `deleteCustomerStatus`
- `cachePerformance`, `cacheReadWriteRace`

#### GraphQL

- `graphQLGetCustomer`, `graphQLGetCustomers`, `graphQLCreateCustomer`, `graphQLUpdateCustomer`, `graphQLDeleteCustomer`
- `graphQLGetCustomerType`, `graphQLGetCustomerTypes`, `graphQLCreateCustomerType`, `graphQLUpdateCustomerType`, `graphQLDeleteCustomerType`
- `graphQLGetCustomerStatus`, `graphQLGetCustomerStatuses`, `graphQLCreateCustomerStatus`, `graphQLUpdateCustomerStatus`, `graphQLDeleteCustomerStatus`

Learn more about [Community and Support](community-and-support.md).
