# Testing

This document provides an overview of the testing strategies employed in the Core Service. Our comprehensive testing approach ensures high-quality software delivery, encompassing unit tests, integration tests, end-to-end (E2E) tests, mutation tests, load tests, and more.

## Table of Contents

- [Prerequisites](#prerequisites)
- [Unit Testing](#unit-testing)
- [Integration Testing](#integration-testing)
- [Memory-Safety Testing](#memory-safety-testing)
- [API Contract Validation](#api-contract-validation)
- [Mutation Testing](#mutation-testing)
- [Load Testing](#load-testing)
- [End-to-End (E2E) Testing](#end-to-end-e2e-testing)

---

## Prerequisites

Before executing tests, run `make setup-test-db`. It recreates the schema of the local database, so it deletes your local data. The coverage targets run it for you.

## Unit Testing

Unit tests are the foundation of our testing strategy, focusing on small, isolated parts of the application to ensure they behave as expected. We write unit tests for individual classes and methods, mocking dependencies to isolate the unit of work.

Our Unit and Integration test coverage is **100%**. You can check [this](https://github.com/VilnaCRM-Org/core-service/actions) GitHub CI workflow to see the results of the latest Unit and Integration test execution.

### Location:

Tests are organized under the `/tests/Unit` directory, with further categorization, similar to folders in `src`.

### Tools:

We primarily use PHPUnit for unit testing, along with mock objects for dependencies.

### Best Practices:

- **Test One Thing at a Time**: Each test should focus on a single behavior or aspect of the component under the test. This approach makes it easier to identify what is broken when a test fails and ensures that each test is only for one purpose.
- **Use Descriptive Test Names**: Test method names should clearly describe what they are testing. A well-named test can serve as documentation for what a piece of code is supposed to do. Descriptive names make it easier to understand the purpose of the test without having to dive into the implementation details.
- **Keep Tests Independent**: Tests should not rely on the state produced by other tests. Each test should set up its data and not depend on the order of test execution. This practice ensures that tests can be run in any order and that the outcome of a test is not affected by the preceding tests.
- **Mock External Dependencies**: Use mocks for any external service or database interaction to isolate the component under test. Mocking external dependencies allows us to test the internal logic of a component without worrying about the setup and behavior of external systems.

### Execution:

Run `make unit-tests` to execute unit tests.

## Integration Testing

Our Unit and Integration test coverage is **100%**. You can check [this](https://github.com/VilnaCRM-Org/core-service/actions) GitHub CI workflow to see the results of the latest Unit and Integration test execution.

Integration tests assess the interaction between different parts of the application, such as database access and external services, to ensure they work together as expected. These tests are crucial for identifying issues that may not be visible through unit testing alone.

### Location:

Integration tests are located in the `/tests/Integration` directory. This organization mirrors the structure of the `src` directory to make it easier to find the tests relevant to specific components or functionalities.

### Tools:

For integration testing, we use PHPUnit in conjunction with real database connections (PostgreSQL) and external services. This approach allows us to test the application in an environment that closely resembles production.

### Best Practices:

- **Test Real Interactions**: Unlike unit tests, integration tests should use real instances of classes and services to ensure that their interactions are tested accurately.
- **Use Database Cleanup**: To maintain a consistent state and avoid polluting the database, clean up data after each test. This ensures that each test starts in a clean state.
- **Focus on Critical Paths**: Given the potentially large scope of integration testing, focus on critical paths through the application. This includes customer creation, update flows, and data processing tasks.
- **Run Through the Pooler**: `make integration-tests-pooler` runs the same tests through PgBouncer in transaction mode, as in production.
- **Monitor Performance**: Integration tests can be slower than unit tests due to their reliance on external services and databases. Monitor performance to ensure that the test suite remains efficient and manageable.

### Execution:

Run `make integration-tests` to execute the integration tests. This command ensures that all dependencies are correctly set up and that the tests are run against the configured test database and external services.

## Memory-Safety Testing

FrankenPHP worker mode keeps the Symfony kernel and container alive across requests, so the repository now includes a dedicated same-kernel memory-safety layer under `tests/Memory`.

### What This Covers

- Repeated same-kernel REST requests for:
  - `/api/health`
  - `/api/customers`
  - `/api/customer_statuses`
  - `/api/customer_types`
- Repeated same-kernel GraphQL requests for the committed `/api/graphql` operations for customers, customer statuses, and customer types.
- A reset-aware observability check that proves test-only metric objects do not accumulate across repeated requests.

### How It Works

- The suite uses `shipmonk/memory-scanner` as the primary retained-object detector for the FrankenPHP migration track.
- Tests use BrowserKit clients with `disableReboot()` so multiple requests reuse the same kernel instead of rebuilding the full container on every request.
- A test-only request subscriber records the Symfony main `Request` object for each handled request. The suite verifies that the previous request object is deallocated before or during the next same-kernel request cycle.
- `BusinessMetricsEmitterSpy` now implements `ResetInterface`, so Symfony resets it through `kernel.reset` when same-kernel tests call `disableReboot()`.

### Current Limitations

- The application now runs through FrankenPHP worker mode in the default Docker stack, but the PHPUnit suite itself remains the primary retained-object detector because it can pinpoint specific leaked objects and reset failures.
- The current PHPUnit stack is `10.5`, while the upstream `ObjectDeallocationCheckerKernelTestCaseTrait` from `shipmonk/memory-scanner` targets PHPUnit 11+. The repository therefore uses a local manual bridge around `ObjectDeallocationChecker` until PHPUnit is upgraded.

### Execution

Run the dedicated memory suite locally or through the standalone GitHub Actions workflow:

```bash
make memory-tests
make ci
```

GitHub Actions runs the object-level suite through `.github/workflows/memory-tests.yml` on each pull request that is ready for review, and fails if the coverage of the memory-support helpers drops below 100%. The `Memory soak` jobs of `.github/workflows/nightly.yml` rerun the K6 smoke suite against the live worker in the dev, test and prod environment every night, and fail if the worker memory guardrail detects sustained growth across the soak loop. Both boot the FrankenPHP worker stack with `make` entrypoints only. The guardrail smooths each checkpoint with multiple `docker stats` reads so borderline failures are driven by real sustained growth instead of a single noisy sample, and it allows the workflow to require extra warmup passes before the measured baseline in environments that still finish lazy dev-only initialization after the first endpoint sweep.

The development-environment row intentionally uses `APP_ENV=dev` with `APP_DEBUG=0` and disables the `watch` helper snippet during the leak gate. Symfony allows `APP_ENV` and `APP_DEBUG` to vary independently, and this keeps the gate focused on the long-running worker contract instead of profiler/debug collectors or file watchers. The workflow still covers the dev kernel and full endpoint inventory, but it does so without the development-only diagnostics that intentionally retain extra request metadata.

## API Contract Validation

We validate the generated OpenAPI specification against the live application with **Schemathesis**. This gives us a contract-level regression check that runs real HTTP traffic against the Dockerized service instead of validating examples in isolation.

### Workflow

Run `make start` first so the application and its supporting services boot through Docker, then execute `make schemathesis-validate`.

The Schemathesis target:

- seeds deterministic reference data before the run,
- exercises the `examples`, `coverage`, and `fuzzing` phases by default,
- auto-enables the `stateful` phase only when the generated OpenAPI specification contains `links`,
- keeps the conformance and server-error checks enabled while skipping the two acceptance heuristics that currently over-report on undocumented validation constraints and ignored extra query parameters,
- changes a valid type or status `value` that it already sent, because the API refuses duplicates (`scripts/schemathesis_hooks.py`),
- writes JUnit, HAR, NDJSON, and coverage reports under `/tmp/core-service-schemathesis-report/`.

### Execution

Use the following commands for local validation:

```bash
make start
make schemathesis-validate SCHEMATHESIS_MAX_EXAMPLES=10
```

In GitHub Actions, the dedicated Schemathesis workflow follows the same Docker-first path by starting the application with `make start` before invoking the validation target. It also uses 10 generated inputs per operation: with the default of 5, an operation can miss every existing id by chance, and Schemathesis then reports a warning that fails the run.

## What Runs When in GitHub Actions

| When                                                         | Checks                                                                                                                                                                                                                                                                                                                                              |
| ------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Every pull request                                           | `Static checks` (documentation, pins of our workflows, `make ci-lanes-check`, shard-ready rules, access to the App key, Psalm with the security analysis, security advisories, Deptrac, Spectral, PHP Insights), `symfony-checks` (with the security advisories), PHPUnit, Behat, Schemathesis, K6 smoke tests, the diffs of both API specs, `lint` |
| A pull request that is ready for review                      | `Database checks` (migrations, PgBouncer, Citus) and the memory suite. The cache performance tests too, if the pull request changes the cache                                                                                                                                                                                                       |
| A pull request that changes the image, the chart or the code | `Kubernetes`: the chart, the alerts, the helper scripts and the production image                                                                                                                                                                                                                                                                    |
| Every night on `main`, `.github/workflows/nightly.yml`       | All Bats suites, the mutation tests and the memory soak                                                                                                                                                                                                                                                                                             |

The nightly run skips a commit that was green in the last run. A failure opens the issue `The nightly run failed`, or adds a comment to it, and the next green run closes it. Start a run by hand with:

```bash
gh workflow run nightly.yml --repo VilnaCRM-Org/core-service --ref main
```

## CI Lanes and Their Release Equivalents

`make ci-release` runs every check that a release must pass on one commit: `make ci` and the targets that only the workflows run. Start the stack first. It takes hours, mostly for the mutation tests and the Bats suites. The host needs Bats, pytest and PyYAML (`python3 -m pip install pytest pyyaml`).

```bash
make start
make ci-release
```

It runs every target, also after a failure, and lists the failed ones. A check that rewrites a tracked file fails it too. Nothing starts it automatically yet: the publish workflow of the organisation cannot run a target of the service before story S36.1 of bootstrap-infrastructure.

| Workflow                               | What it runs                                                                                                                                          | In the release gate                                                                  |
| -------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------ |
| `tests.yml`                            | `make coverage-xml`, for Codecov                                                                                                                      | `make unit-tests` and `make integration-tests` in `make ci`                          |
| `E2Etests.yml`                         | `make behat`                                                                                                                                          | `make ci`                                                                            |
| `pull-request.yml`                     | `make shard-rules`, `make forbid-legacy-stack`, `make check-security`, `make psalm`, `make deptrac`, `make validate-openapi-spec`, `make phpinsights` | `make ci`                                                                            |
| `pull-request.yml`                     | `make psalm-security-report`, for GitHub                                                                                                              | `make psalm-security` in `make ci`                                                   |
| `pull-request.yml`                     | `make docs-check`, `make pin-check`, `make ci-lanes-check`                                                                                            | `make ci-release`                                                                    |
| `symfony.yml`                          | `make composer-validate`, `make check-requirements`, `make check-security`                                                                            | `make ci`                                                                            |
| `openapi-diff.yml`, `graphql-diff.yml` | The committed specifications against the code and against `main`                                                                                      | `make contract-snapshot-check`. The comparison with `main` stays in the pull request |
| `schemathesis.yml`                     | `make schemathesis-validate`                                                                                                                          | `make ci-release`                                                                    |
| `load-tests.yml`                       | `make smoke-load-tests`, in four parts                                                                                                                | `make ci-release`, in one part                                                       |
| `cache-performance-tests.yml`          | `make cache-performance-tests`, `make cache-performance-load-tests`                                                                                   | `make ci-release`                                                                    |
| `memory-tests.yml`                     | `make memory-tests`                                                                                                                                   | `make ci`                                                                            |
| `database-checks.yml`                  | `make migrations-diff-check`, `make integration-tests-pooler`, `make citus-guard`, `make citus-guard-negative`                                        | `make ci-release`                                                                    |
| `kubernetes.yml`                       | `make helper-tests`, `make chart-test`, `make alerts-test`                                                                                            | `make ci-release`                                                                    |
| `kubernetes.yml`                       | `make image-check` of the image of the pull request                                                                                                   | `publish.yml` starts the published digest                                            |
| `nightly.yml`                          | `make infection`                                                                                                                                      | `make ci`                                                                            |
| `nightly.yml`                          | `make worker-mode-verification`, in three environments                                                                                                | `make ci-release`, in the environment that runs                                      |
| `bats-tests.yml`                       | `make bats`, one job per suite                                                                                                                        | `make bats` and `make integration-negative-tests` in `make ci-release`               |
| `code-lint-and-prettify.yml`           | Super-Linter                                                                                                                                          | None, it has no target                                                               |

`make ci-lanes-check` compares the workflows, the `Makefile`, this table and two lists in `tests/CLI/bats/fixtures`: `ci-release-targets.txt`, which only grows, and `ci-release-exempt-targets.txt`, which gives a reason for each target. A reviewer refuses a new exemption for a target that can run in the gate.

## Mutation Testing

Mutation testing is a rigorous approach to testing that involves making small, deliberate modifications to our code (mutants) to verify that our tests can detect these changes. This method helps in evaluating the quality and effectiveness of our test suites.

We have **0** escaped and uncovered mutants in Core Service. The [nightly run](https://github.com/VilnaCRM-Org/core-service/actions/workflows/nightly.yml) shows the latest result. Pull requests do not run mutation tests, so run `make infection` before you push a change of the code or its unit tests.

### Tools

We utilize **Infection**, a powerful PHP mutation testing framework. Infection automatically generates mutants by altering our codebase in small ways, then runs our test suite against each mutant. The goal is to have our tests fail for each mutant, indicating that our tests are effectively covering our code.

### Execution

Run `make infection`, to run mutation testing and see a comprehensive report about the quality of our test.

## Load Testing

Load testing is a critical aspect of our application's development lifecycle, designed to ensure that our application can handle expected traffic volumes and maintain performance under stress. This process helps us identify bottlenecks and optimize the application's scalability.

We test each available endpoint of our service with multiple loads. For each endpoint, we have **Smoke**, **Average**, **Stress**, and **Spike** load tests. You can check [this link](https://grafana.com/docs/k6/latest/testing-guides/test-types/) for more information about them.

Also, you can check [this](https://github.com/VilnaCRM-Org/core-service/actions) GitHub CI workflow to see the results of the latest Load test execution.

### Location

Our load testing scripts are organized within the `/tests/Load` directory. These scripts are crafted to simulate various realistic usage scenarios that our application might face in production. By doing so, we can accurately assess how our system behaves under different levels of demand.

### Tools

For scripting and executing our load tests, we rely on **k6**, a powerful and modern load-testing tool. k6 allows us to script complex user behavior and supports running these tests at scale. The scripts cover a wide range of API endpoints and user actions, ensuring comprehensive coverage of our application's functionality.

### Configuration

The `tests/Load/config.json.dist` file serves as an example of load tests configuration. You can copy `tests/Load/config.json.dist` to `tests/Load/config.json` and customize variables for local development.

There is a wide range of customizable options, starting with a global setting for all load test scripts. Here is an example of them:

```json
{
  "apiHost": "localhost",
  "apiPort": "443",
  "apiScheme": "http",
  "delayBetweenScenarios": 60,
  "batchSize": 50,
  "resultsDirectory": "results",
  "customersFileName": "customers.json",
  "customersFileLocation": "/loadTests/"
}
```

**Note:** Update `apiHost` with your actual domain when running load tests against production or staging environments. Local runs use plain HTTP.

Also, you can customize plenty of options for each separate script, and even for each load type. Here is an example:

```json
{
  "endpoints": {
    "health": {
      "setupTimeoutInMinutes": 30,
      "teardownTimeoutInMinutes": 30,
      "smoke": {
        "threshold": 9000,
        "rps": 10,
        "vus": 5,
        "duration": 10
      },
      "average": {
        "threshold": 200,
        "rps": 25,
        "vus": 25,
        "duration": {
          "rise": 3,
          "plateau": 10,
          "fall": 3
        }
      }
    }
  }
}
```

### Execution

Run `make load-tests` to execute load tests for each endpoint with all load scenarios. Also, you can test only specific load types by using one of the following commands:

```bash
    make smoke-load-tests
    make average-load-tests
    make stress-load-tests
    make spike-load-tests
```

After the load test execution, you'll find results under `tests/Load/results/`.

## End-to-End (E2E) Testing

End-to-end (E2E) testing is a critical phase in the application development lifecycle, aimed at simulating real user scenarios to ensure the system meets external requirements and behaves as expected across the entire application. This type of testing validates the integrated components of the application in a production-like environment, from the user interface down to the database operations and network communications.

We cover each possible response with a separate test. You can check [this](https://github.com/VilnaCRM-Org/core-service/actions) GitHub CI workflow to see the results of the latest E2E test execution.

### Location:

Testing scenarios, written in BDD style, are located in the `/features` folder.

Code, responsible for processing the scenarios, is located in the `/tests/Behat` folder, with further categorization for each scenario.

### Tools:

For E2E testing, our project utilizes **Behat**, a PHP framework for auto-testing your business expectations. Behat allows us to write tests in a human-readable format, using the Gherkin language, which makes it accessible not only to developers but also to non-technical stakeholders.

### Best Practices for writing scenarios:

Check [this link](https://behat.org/en/latest/user_guide/writing_scenarios.html) to learn how to write features for Behat.

### Execution:

Run `make behat` to execute end-to-end tests.

Learn more about [Advanced Configuration Guide](advanced-configuration.md).
