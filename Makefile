# Preserve environment-provided workspace port overrides before loading .env.test.
HTTP_PORT_OVERRIDE := $(value HTTP_PORT)
HTTPS_PORT_OVERRIDE := $(value HTTPS_PORT)
HTTP3_PORT_OVERRIDE := $(value HTTP3_PORT)
DB_PORT_OVERRIDE := $(value DB_PORT)
REDIS_PORT_OVERRIDE := $(value REDIS_PORT)
AWS_EMULATOR_PORT_OVERRIDE := $(value AWS_EMULATOR_PORT)
STRUCTURIZR_PORT_OVERRIDE := $(value STRUCTURIZR_PORT)

# Load environment variables from .env.test
include .env.test

ifneq ($(strip $(HTTP_PORT_OVERRIDE)),)
HTTP_PORT := $(HTTP_PORT_OVERRIDE)
endif
ifneq ($(strip $(HTTPS_PORT_OVERRIDE)),)
HTTPS_PORT := $(HTTPS_PORT_OVERRIDE)
endif
ifneq ($(strip $(HTTP3_PORT_OVERRIDE)),)
HTTP3_PORT := $(HTTP3_PORT_OVERRIDE)
endif
ifneq ($(strip $(DB_PORT_OVERRIDE)),)
DB_PORT := $(DB_PORT_OVERRIDE)
endif
ifneq ($(strip $(REDIS_PORT_OVERRIDE)),)
REDIS_PORT := $(REDIS_PORT_OVERRIDE)
endif
ifneq ($(strip $(AWS_EMULATOR_PORT_OVERRIDE)),)
AWS_EMULATOR_PORT := $(AWS_EMULATOR_PORT_OVERRIDE)
endif
ifneq ($(strip $(STRUCTURIZR_PORT_OVERRIDE)),)
STRUCTURIZR_PORT := $(STRUCTURIZR_PORT_OVERRIDE)
endif

# Parameters
PROJECT       = core-service
GIT_AUTHOR    = Kravalg

# Executables: local only
SYMFONY_BIN   = symfony
DOCKER        = docker
DOCKER_COMPOSE = docker compose
SCHEMATHESIS_VERSION ?= 4.15.1
SCHEMATHESIS_IMAGE ?= schemathesis/schemathesis:$(SCHEMATHESIS_VERSION)
SCHEMATHESIS_API_URL ?= http://localhost$(if $(strip $(HTTP_PORT)),:$(HTTP_PORT),)
SCHEMATHESIS_REPORT_DIR ?= /tmp/$(PROJECT)-schemathesis-report
SCHEMATHESIS_OUTPUT_LOG ?= $(SCHEMATHESIS_REPORT_DIR)/schemathesis-output.log
SCHEMATHESIS_PHASES ?= examples,coverage,fuzzing
SCHEMATHESIS_REPORT_FORMATS ?= junit,har,ndjson
SCHEMATHESIS_MAX_EXAMPLES ?= 5
SCHEMATHESIS_MAX_FAILURES ?= 20
SCHEMATHESIS_REQUEST_TIMEOUT ?= 10
SCHEMATHESIS_REQUEST_RETRIES ?= 2
SCHEMATHESIS_EXCLUDED_CHECKS ?= negative_data_rejection,positive_data_acceptance

# Executables
EXEC_PHP      = $(DOCKER_COMPOSE) exec php
COMPOSER      = $(EXEC_PHP) composer
GIT           = git
EXEC_PHP_TEST_ENV = $(DOCKER_COMPOSE) exec -e APP_ENV=test php

# Alias
SYMFONY       = $(EXEC_PHP) bin/console
SYMFONY_TEST_ENV = $(EXEC_PHP_TEST_ENV) bin/console

# Executables: vendors
BEHAT         = ./vendor/bin/behat --stop-on-failure -n
PHPUNIT       = ./vendor/bin/phpunit
# One process: the parallel scanner of Psalm 6 crashes in a PHP with pcntl, which the worker needs.
PSALM         = php -d display_errors=0 -d error_reporting='E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED' ./vendor/bin/psalm
PSALM_ONE_PROCESS = --threads=1 --scan-threads=1
PHP_CS_FIXER  = ./vendor/bin/php-cs-fixer
DEPTRAC       = ./vendor/bin/deptrac
INFECTION     = ./vendor/bin/infection
INFECTION_JOBS ?= 4
PROMETHEUS_IMAGE = prom/prometheus:v3.8.0@sha256:d936808bdea528155c0154a922cd42fd75716b8bb7ba302641350f9f3eaeba09

# Misc
.DEFAULT_GOAL = help
.RECIPEPREFIX +=
.PHONY: $(filter-out vendor node_modules,$(MAKECMDGOALS))

# The application reaches PostgreSQL through a transaction-mode pooler in production.
POOLER_PHP = $(DOCKER_COMPOSE) exec -T -e APP_ENV=test \
	-e 'DATABASE_URL=postgresql://$(DB_USER):$(DB_PASSWORD)@pooler:5432/$(DB_NAME)?serverVersion=$(DB_VERSION)&charset=utf8' php
LOG_STATEMENTS = $(DOCKER_COMPOSE) exec -T database psql --username=$(DB_USER) --dbname=$(DB_NAME) --quiet \
	--command="ALTER DATABASE $(DB_NAME) SET log_statement = $(1)"

# The Citus targets run in a database of their own: $(1) is its name.
CITUS_PSQL = $(DOCKER_COMPOSE) --profile citus exec -T citus psql --username=$(DB_USER) --dbname=$(1)
CITUS_PHP = $(DOCKER_COMPOSE) exec -T -e APP_ENV=test \
	-e 'DATABASE_URL=postgresql://$(DB_USER):$(DB_PASSWORD)@citus:5432/$(1)?serverVersion=18&charset=utf8' php

define RECREATE_CITUS_DATABASE
$(call CITUS_PSQL,postgres) --quiet --command='DROP DATABASE IF EXISTS $(1) WITH (FORCE)' && \
$(call CITUS_PSQL,postgres) --quiet --command='CREATE DATABASE $(1)' && \
$(call CITUS_PSQL,$(1)) --quiet --command='CREATE EXTENSION citus'
endef

# Conditional execution based on CI environment variable
EXEC_ENV ?= $(EXEC_PHP_TEST_ENV)
ifeq ($(CI),1)
  EXEC_ENV = env PHP_INI_SCAN_DIR=:$(CURDIR)/tests/php
endif

# Variables for environment and commands
FIXER_ENV = PHP_CS_FIXER_IGNORE_ENV=1
PHP_CS_FIXER_CMD = php ./vendor/bin/php-cs-fixer fix $(git ls-files -om --exclude-standard) --allow-risky=yes --config .php-cs-fixer.dist.php
COVERAGE_CMD = php -d memory_limit=-1 -d xdebug.mode=coverage ./vendor/bin/phpunit --coverage-text=coverage.txt --colors=never
MEMORY_COVERAGE_TEXT_FILE = memory-coverage.txt
MEMORY_COVERAGE_XML_FILE = coverage/memory-coverage.xml
MEMORY_COVERAGE_HOST_FILE ?= /tmp/memory-coverage.xml
MEMORY_COVERAGE_CMD = php -d memory_limit=-1 -d xdebug.mode=coverage ./vendor/bin/phpunit --configuration phpunit.memory.xml.dist --coverage-text=$(MEMORY_COVERAGE_TEXT_FILE) --coverage-clover $(MEMORY_COVERAGE_XML_FILE) --colors=never
SOAK_ITERATIONS ?= 3
WORKER_MEMORY_SERVICE ?= php
WORKER_MEMORY_REPORT ?= tests/Load/results/frankenphp-worker-memory.txt
WORKER_MEMORY_ALLOWED_GROWTH_MIB ?= 32

GITHUB_HOST ?= github.com
FORMAT ?= markdown
COVERAGE_INTERNAL_CMD = php -d memory_limit=-1 -d xdebug.mode=coverage ./vendor/bin/phpunit --testsuite Negative --coverage-clover /coverage/coverage.xml
BATS_BIN ?= bats
BATS_FILES ?= tests/CLI/bats/
BATS_ARGS ?=
DOCKER_TTY_FLAG = $(if $(CI),-T,)
BMALPH_PLATFORM ?= codex
BMALPH_DRY_RUN ?= false
DOCS_SOURCE_DIR ?= docs
DOCS_BUILD_DIR ?= build/docs
DOCS_PHPDOC_IMAGE ?= phpdoc/phpdoc:3.8.0
LOAD_TEST_STACK_COMPOSE_FILE ?= docker-compose.yml:docker-compose.override.yml:docker-compose.load_test.override.yml
LOAD_TEST_STACK_ENV = COMPOSE_FILE="$(LOAD_TEST_STACK_COMPOSE_FILE)" APP_DEBUG=0 FRANKENPHP_ENABLE_WATCH=0 FRANKENPHP_SITE_CONFIG= FRANKENPHP_WORKER_CONFIG=

define DOCKER_EXEC_WITH_ENV
$(DOCKER_COMPOSE) exec $(DOCKER_TTY_FLAG) -e $(1) php $(2)
endef

# Creates the database if it is missing and applies every migration.
define RUN_MIGRATIONS
$(1) doctrine:database:create --if-not-exists --no-interaction && \
$(1) doctrine:migrations:migrate --no-interaction --allow-no-migration
endef

# Starts from an empty schema, so the migrations themselves are tested too.
define RECREATE_DATABASE
$(1) doctrine:database:create --if-not-exists --no-interaction && \
$(1) dbal:run-sql 'DROP TABLE IF EXISTS processed_messages' && \
$(1) doctrine:schema:drop --full-database --force --no-interaction && \
$(call RUN_MIGRATIONS,$(1))
endef

# Conditional execution based on CI environment variable
ifeq ($(CI),1)
    RUN_PHP_CS_FIXER = $(FIXER_ENV) $(PHP_CS_FIXER_CMD)
    RUN_TESTS_COVERAGE = XDEBUG_MODE=coverage $(COVERAGE_CMD)
    RUN_MEMORY_TESTS_COVERAGE = XDEBUG_MODE=coverage $(MEMORY_COVERAGE_CMD)
    RUN_INTERNAL_TESTS_COVERAGE = XDEBUG_MODE=coverage $(COVERAGE_INTERNAL_CMD)
else
    RUN_PHP_CS_FIXER = $(call DOCKER_EXEC_WITH_ENV,$(FIXER_ENV),$(PHP_CS_FIXER_CMD))
    RUN_TESTS_COVERAGE = $(call DOCKER_EXEC_WITH_ENV,APP_ENV=test -e XDEBUG_MODE=coverage,$(COVERAGE_CMD))
    RUN_MEMORY_TESTS_COVERAGE = $(call DOCKER_EXEC_WITH_ENV,APP_ENV=test -e XDEBUG_MODE=coverage,$(MEMORY_COVERAGE_CMD))
    RUN_INTERNAL_TESTS_COVERAGE = $(call DOCKER_EXEC_WITH_ENV,APP_ENV=test -e XDEBUG_MODE=coverage,$(COVERAGE_INTERNAL_CMD))
endif

export SYMFONY
export HTTP_PORT HTTPS_PORT HTTP3_PORT DB_PORT REDIS_PORT AWS_EMULATOR_PORT STRUCTURIZR_PORT

help:
	@printf "\033[33mUsage:\033[0m\n  make [target] [arg=\"val\"...]\n\n\033[33mTargets:\033[0m\n"
	@grep -hE '^[-a-zA-Z0-9_\.\/]+:.*?## .*$$' $(MAKEFILE_LIST) | sort | awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[32m%-15s\033[0m %s\n", $$1, $$2}'

bmalph-install: ## Install and verify BMALPH for BMALPH_PLATFORM=codex|claude-code
	bash scripts/local-coder/install-bmalph.sh --platform "$(BMALPH_PLATFORM)"

bmalph-codex: ## Install and verify BMALPH for Codex
	@$(MAKE) bmalph-install BMALPH_PLATFORM=codex

bmalph-claude: ## Install and verify BMALPH for Claude Code
	@$(MAKE) bmalph-install BMALPH_PLATFORM=claude-code

bmalph-init: ## Initialize BMALPH for current project; set BMALPH_DRY_RUN=true to preview safely
	bash scripts/local-coder/install-bmalph.sh --platform "$(BMALPH_PLATFORM)" --init $(if $(filter true TRUE 1 yes YES,$(BMALPH_DRY_RUN)),--dry-run,)

bmalph-setup: ## Install and initialize BMALPH for current project; defaults to BMALPH_PLATFORM=codex
	@$(MAKE) bmalph-init BMALPH_PLATFORM="$(BMALPH_PLATFORM)" BMALPH_DRY_RUN="$(BMALPH_DRY_RUN)"

.PHONY: docs docs-check docs-api

docs: docs-check docs-api ## Validate docs and generate source API reference into build/docs

docs-check: ## Validate documentation structure and local Markdown links
	bash scripts/check-docs.sh

docs-api: ## Generate PHP API reference with PHPDocumentor Docker image
	mkdir -p "$(DOCS_BUILD_DIR)"
	$(DOCKER) run --rm \
		--user "$$(id -u):$$(id -g)" \
		-v "$(CURDIR)":/data \
		-w /data \
		$(DOCS_PHPDOC_IMAGE) \
		--config=phpdoc.dist.xml

pin-check: ## Check that the workflows of VilnaCRM-Org are pinned by commit
	python3 scripts/check_workflow_pins.py

ci-lanes-check: ## Check that ci-release covers every target that a workflow runs
	python3 scripts/check_ci_lanes.py

bats: ## Run tests for bash commands
	$(BATS_BIN) $(BATS_ARGS) $(BATS_FILES)

phpcsfixer: ## A tool to automatically fix PHP Coding Standards issues
	$(RUN_PHP_CS_FIXER)

composer-validate: ## The validate command validates a given composer.json and composer.lock
	$(COMPOSER) validate

check-requirements: ## Validate Composer platform requirements from composer.lock.
	$(COMPOSER) check-platform-reqs

check-security: ## Check project dependencies for known security issues and report abandoned packages.
	$(COMPOSER) audit --locked --no-interaction --abandoned=report

forbid-static-methods: ## Prevent static method declarations in project PHP files
	$(EXEC_ENV) php scripts/forbid-static-methods.php

architecture-guard: ## Prevent forbidden production source patterns
	$(EXEC_ENV) php scripts/check-architecture.php

security-blockers-guard: ## Fail while a security blocker of the production exposure is open
	python3 scripts/security_blockers_guard.py

helper-tests: ## Run the tests of the Python helpers in scripts/
	python3 -m pytest -q -p no:cacheprovider scripts/tests

image-check: ## Check the production image given by IMAGE
	bash scripts/check-image.sh "$(IMAGE)"

chart-library: ## Download the pinned library chart of the platform
	bash scripts/chart/library.sh

chart-test: chart-library ## Lint, test and check the Helm chart against the platform
	bash scripts/chart/test.sh

chart-render: chart-library ## Render the Helm chart of ENV (test or prod) into build/chart-render
	bash scripts/chart/render.sh "$(ENV)"

chart-readiness: ## Refuse placeholders in the values of CHART_ENV (test or prod)
	python3 scripts/chart/readiness.py --env $(or $(CHART_ENV),test)

alerts-test: ## Test the alert rules, the links to their runbooks and the queries of the dashboard
	$(DOCKER) run --rm -v "$(CURDIR)/deploy/chart:/chart:ro" -v "$(CURDIR)/deploy/tests:/tests:ro" \
		--entrypoint promtool $(PROMETHEUS_IMAGE) test rules /tests/alerts_test.yaml \
		/tests/alerts_worker_test.yaml /tests/alerts_scale_out_test.yaml
	python3 scripts/chart/dashboard_rules.py | $(DOCKER) run --rm -i --entrypoint promtool $(PROMETHEUS_IMAGE) check rules
	python3 -m pytest -q -p no:cacheprovider scripts/tests/test_alert_runbooks.py scripts/tests/test_dashboard.py

logging-guard: ## Fail when a logger call can hold personal data or has no error code
	$(EXEC_ENV) php scripts/check-logging.php

psalm: forbid-static-methods architecture-guard logging-guard ## A static analysis tool for finding errors in PHP applications
	$(EXEC_ENV) $(PSALM) $(PSALM_ONE_PROCESS)

psalm-security: ## Psalm security analysis
	$(EXEC_ENV) $(PSALM) --taint-analysis $(PSALM_ONE_PROCESS)

psalm-security-report: ## Psalm security analysis with SARIF output
	$(EXEC_ENV) $(PSALM) --taint-analysis --report=results.sarif $(PSALM_ONE_PROCESS)

phpmd: ## Instant PHP MD quality checks, static analysis, and complexity insights
	$(EXEC_ENV) ./vendor/bin/phpmd src ansi phpmd.xml --exclude vendor
	$(EXEC_ENV) ./vendor/bin/phpmd tests ansi phpmd.tests.xml --exclude vendor,tests/CLI/bats

phpinsights: phpmd ## Instant PHP quality checks, static analysis, and complexity insights
	$(EXEC_ENV) ./vendor/bin/phpinsights --no-interaction --flush-cache --fix --ansi --disable-security-check
	$(EXEC_ENV) ./vendor/bin/phpinsights analyse tests --no-interaction --flush-cache --fix --disable-security-check --config-path=phpinsights-tests.php

unit-tests: ensure-coverage-driver ## Run unit tests with 100% coverage requirement
	@echo "Running unit tests with coverage requirement of 100%..."
	@rm -f coverage.txt; \
	tmpfile=$$(mktemp); \
	script -qec "$(RUN_TESTS_COVERAGE) --testsuite=Unit" /dev/null > $$tmpfile 2>&1; \
	test_status=$$?; \
	cat $$tmpfile; \
	if [ $$test_status -ne 0 ]; then \
		echo "❌ TEST FAILURE: Unit tests returned a non-zero exit code ($$test_status)."; \
		rm -f $$tmpfile; \
		exit $$test_status; \
	fi; \
	if sed 's/\x1b\[[0-9;]*m//g' $$tmpfile | grep -Eq 'FAILURES!|ERRORS!|[Ii]ncomplete'; then \
		echo "❌ TEST FAILURE: Unit tests reported failures, errors, or incomplete tests."; \
		rm -f $$tmpfile; \
		exit 1; \
	fi; \
	if [ ! -f coverage.txt ]; then \
		echo "❌ ERROR: coverage.txt was not generated."; \
		rm -f $$tmpfile; \
		exit 1; \
	fi; \
	coverage=$$(sed 's/\x1b\[[0-9;]*m//g' coverage.txt | tr -d '\r' | sed -n 's/.*Lines:[[:space:]]*\([0-9.]*\)%.*/\1/p' | head -1); \
	rm -f $$tmpfile coverage.txt; \
	if [ -n "$$coverage" ]; then \
		if perl -e 'exit(($$ARGV[0] < 100) ? 0 : 1)' "$$coverage"; then \
			echo "❌ COVERAGE FAILURE: Line coverage is $$coverage%, but 100% is required. Please cover all lines of code and achieve the 100% code coverage"; \
			exit 1; \
		else \
			echo "✅ COVERAGE SUCCESS: Line coverage is $$coverage%"; \
		fi; \
	else \
		echo "❌ ERROR: Could not parse coverage from output"; \
		exit 1; \
	fi

deptrac: ## Check directory structure
	$(EXEC_ENV) $(DEPTRAC) analyse --config-file=deptrac.yaml --report-uncovered --fail-on-uncovered

deptrac-debug: ## Find files unassigned for Deptrac
	$(EXEC_ENV) $(DEPTRAC) debug:unassigned --config-file=deptrac.yaml

ensure-test-services: ## Ensure required Docker services for test suites are running
	@scripts/dev_token.py --key-only
	@attempt=1; \
	max_attempts=$${DOCKER_COMPOSE_UP_RETRIES:-5}; \
	retry_delay=$${DOCKER_COMPOSE_UP_RETRY_DELAY_SECONDS:-5}; \
	until $(DOCKER_COMPOSE) up --detach --wait database redis php kafka-init; do \
		if [ $$attempt -ge $$max_attempts ]; then \
			echo "❌ Failed to start required test services after $$attempt attempts."; \
			$(DOCKER_COMPOSE) ps || true; \
			exit 1; \
		fi; \
		echo "⚠️  Failed to start required test services (attempt $$attempt/$$max_attempts). Retrying..."; \
		$(DOCKER_COMPOSE) ps || true; \
		attempt=$$((attempt + 1)); \
		sleep $$retry_delay; \
	done; \
	$(DOCKER_COMPOSE) exec php sh -lc 'mkdir -p var/cache/dev var/cache/test var/log && chmod -R 777 var/cache var/log'

ensure-coverage-driver: ensure-test-services ## Ensure the PHP container exposes Xdebug for coverage-dependent targets
	@if $(DOCKER_COMPOSE) exec $(DOCKER_TTY_FLAG) php php --ri xdebug >/dev/null 2>&1; then \
		echo "✅ Xdebug coverage driver available in the current php container."; \
	else \
		echo "⚠️  Xdebug coverage driver missing in the current php container. Rebuilding php with the active Compose target..."; \
		$(DOCKER_COMPOSE) build php; \
		$(DOCKER_COMPOSE) up --detach --wait php; \
		if ! $(DOCKER_COMPOSE) exec $(DOCKER_TTY_FLAG) php php --ri xdebug >/dev/null 2>&1; then \
			echo "❌ Xdebug coverage driver is still unavailable after rebuilding php."; \
			exit 1; \
		fi; \
	fi

setup-test-db: ensure-test-services ## Create database for testing purposes
	$(SYMFONY_TEST_ENV) c:c
	@$(call RECREATE_DATABASE,$(SYMFONY_TEST_ENV))

migrations-migrate: ensure-test-services ## Apply the database migrations that have not run yet
	@$(call RUN_MIGRATIONS,$(SYMFONY))

migrations-diff-check: setup-test-db ## Fail when the migrations and the entity mapping describe different schemas
	$(SYMFONY_TEST_ENV) doctrine:schema:validate

integration-tests-pooler: setup-test-db ## Run the integration tests through PgBouncer in transaction mode
	$(DOCKER_COMPOSE) --profile pooler up --detach --wait pooler
	@since=$$(date -u +%Y-%m-%dT%H:%M:%SZ); \
	$(call LOG_STATEMENTS,'all') && \
	{ $(POOLER_PHP) $(PHPUNIT) --testsuite=Integration; status=$$?; } ; \
	$(call LOG_STATEMENTS,'none') && [ $$status -eq 0 ] && \
	$(DOCKER_COMPOSE) logs --no-log-prefix --since "$$since" database | python3 scripts/check_pooler_statements.py

forbid-legacy-stack: ## Fail when a removed technology comes back into the dependencies or the code
	./scripts/forbid-legacy-stack.sh

shard-rules: ## Check the shard-ready rules in the mapping, the migrations and src/
	python3 -m unittest discover --start-directory tests/Citus --pattern '*_test.py'
	python3 scripts/check_shard_rules.py

citus-guard: ensure-test-services ## Prove on a Citus container that the migrated schema can be distributed by tenant
	$(DOCKER_COMPOSE) --profile citus up --detach --wait citus
	@$(call RECREATE_CITUS_DATABASE,citus_guard)
	$(call CITUS_PHP,citus_guard) php bin/console doctrine:migrations:migrate --no-interaction
	python3 scripts/citus_guard.py --tables tests/Citus/tables.json -- $(call CITUS_PSQL,citus_guard)

citus-guard-negative: ensure-test-services ## Prove that the Citus guard rejects tables that break the rules
	$(DOCKER_COMPOSE) --profile citus up --detach --wait citus
	@$(call RECREATE_CITUS_DATABASE,citus_guard_negative)
	$(call CITUS_PHP,citus_guard_negative) php vendor/bin/doctrine-migrations migrate --no-interaction \
		--configuration=tests/Citus/negative/migrations.json --db-configuration=tests/Citus/negative/connection.php
	python3 scripts/citus_guard.py --tables tests/Citus/negative/tables.json \
		--expect-failures tests/Citus/negative/expected.json -- $(call CITUS_PSQL,citus_guard_negative)

behat: setup-test-db ## A php framework for autotesting business expectations
	$(EXEC_ENV) $(BEHAT)

integration-tests: ensure-coverage-driver setup-test-db ## Run integration tests
	$(RUN_TESTS_COVERAGE) --testsuite=Integration

memory-tests: ensure-coverage-driver setup-test-db ## Run memory-safety tests with 100% coverage requirement for memory-support helpers
	@echo "Running memory tests with coverage requirement of 100%..."
	@mkdir -p coverage
	@rm -f $(MEMORY_COVERAGE_TEXT_FILE) $(MEMORY_COVERAGE_XML_FILE); \
	tmpfile=$$(mktemp); \
	script -qec "$(RUN_MEMORY_TESTS_COVERAGE)" /dev/null > $$tmpfile 2>&1; \
	test_status=$$?; \
	cat $$tmpfile; \
	if [ $$test_status -ne 0 ]; then \
		echo "❌ TEST FAILURE: Memory tests returned a non-zero exit code ($$test_status)."; \
		rm -f $$tmpfile $(MEMORY_COVERAGE_TEXT_FILE); \
		exit $$test_status; \
	fi; \
	if sed 's/\x1b\[[0-9;]*m//g' $$tmpfile | grep -Eq 'FAILURES!|ERRORS!|[Ii]ncomplete'; then \
		echo "❌ TEST FAILURE: Memory tests reported failures, errors, or incomplete tests."; \
		rm -f $$tmpfile $(MEMORY_COVERAGE_TEXT_FILE); \
		exit 1; \
	fi; \
	if [ ! -f $(MEMORY_COVERAGE_TEXT_FILE) ]; then \
		echo "❌ ERROR: $(MEMORY_COVERAGE_TEXT_FILE) was not generated."; \
		rm -f $$tmpfile; \
		exit 1; \
	fi; \
	if [ ! -f $(MEMORY_COVERAGE_XML_FILE) ]; then \
		echo "❌ ERROR: $(MEMORY_COVERAGE_XML_FILE) was not generated."; \
		rm -f $$tmpfile $(MEMORY_COVERAGE_TEXT_FILE); \
		exit 1; \
	fi; \
	coverage=$$(sed 's/\x1b\[[0-9;]*m//g' $(MEMORY_COVERAGE_TEXT_FILE) | tr -d '\r' | sed -n 's/.*Lines:[[:space:]]*\([0-9.]*\)%.*/\1/p' | head -1); \
	executed_lines=$$(sed 's/\x1b\[[0-9;]*m//g' $(MEMORY_COVERAGE_TEXT_FILE) | tr -d '\r' | sed -n 's/.*Lines:[[:space:]]*[0-9.]*%[[:space:]]*(\([0-9][0-9]*\)\/[0-9][0-9]*).*/\1/p' | head -1); \
	rm -f $$tmpfile $(MEMORY_COVERAGE_TEXT_FILE); \
	if [ -z "$$executed_lines" ] || [ "$$executed_lines" -eq 0 ]; then \
		echo "❌ ERROR: Memory tests did not execute any covered helper lines."; \
		exit 1; \
	fi; \
	if [ -n "$$coverage" ]; then \
		if perl -e 'exit(($$ARGV[0] < 100) ? 0 : 1)' "$$coverage"; then \
			echo "❌ COVERAGE FAILURE: Memory-support helper coverage is $$coverage%, but 100% is required."; \
			exit 1; \
		else \
			echo "✅ COVERAGE SUCCESS: Memory-support helper coverage is $$coverage%"; \
		fi; \
	else \
		echo "❌ ERROR: Could not parse coverage from memory test output"; \
		exit 1; \
	fi

integration-negative-tests: ## Run integration negative tests
	$(EXEC_ENV) $(PHPUNIT) --testsuite=Negative

fixtures-load: ## Run fixtures
	$(SYMFONY_TEST_ENV) app:seed-schemathesis-data

tests-with-coverage: ensure-coverage-driver setup-test-db ## Run tests with coverage
	$(RUN_TESTS_COVERAGE)

negative-tests-with-coverage: ensure-coverage-driver ## Run negative tests with coverage reporting
	$(RUN_INTERNAL_TESTS_COVERAGE)

all-tests: unit-tests integration-tests memory-tests behat ## Run unit, integration, memory and e2e tests

worker-mode-verification: ## Run repeated smoke load tests against the running FrankenPHP worker mode stack
	@default_load_test_port=$$(if [ "$${LOAD_TEST_API_SCHEME:-http}" = "http" ]; then printf '%s' "$${HTTP_PORT:-80}"; else printf '%s' "$${HTTPS_PORT:-443}"; fi); \
	LOAD_TEST_API_SCHEME="$${LOAD_TEST_API_SCHEME:-http}" \
	LOAD_TEST_API_HOST="$${LOAD_TEST_API_HOST:-localhost}" \
	LOAD_TEST_API_PORT="$${LOAD_TEST_API_PORT:-$$default_load_test_port}" \
	SOAK_ITERATIONS="$(SOAK_ITERATIONS)" \
	WORKER_MEMORY_SERVICE="$(WORKER_MEMORY_SERVICE)" \
	WORKER_MEMORY_REPORT="$(WORKER_MEMORY_REPORT)" \
	WORKER_MEMORY_ALLOWED_GROWTH_MIB="$(WORKER_MEMORY_ALLOWED_GROWTH_MIB)" \
	bash tests/Load/verify-frankenphp-worker-memory.sh

export-memory-coverage: ## Copy the memory-suite coverage report from the PHP container to the host
	@mkdir -p "$(dir $(MEMORY_COVERAGE_HOST_FILE))"
	@if [ "$(CI)" = "1" ] && [ -f "$(MEMORY_COVERAGE_XML_FILE)" ]; then \
		cp "$(MEMORY_COVERAGE_XML_FILE)" "$(MEMORY_COVERAGE_HOST_FILE)"; \
		echo "✅ Copied host memory coverage report to $(MEMORY_COVERAGE_HOST_FILE)"; \
	elif [ -f "$(MEMORY_COVERAGE_HOST_FILE)" ]; then \
		echo "✅ Memory coverage report already available at $(MEMORY_COVERAGE_HOST_FILE)"; \
	else \
		$(DOCKER_COMPOSE) cp php:/srv/app/$(MEMORY_COVERAGE_XML_FILE) $(MEMORY_COVERAGE_HOST_FILE); \
	fi

prepare-test-data: build-k6-docker ## Prepare test data for load tests
	tests/Load/prepare-test-data.sh

cleanup-test-data: build-k6-docker ## Clean up test data after load tests
	tests/Load/cleanup-test-data.sh

smoke-load-tests: build-k6-docker ## Run load tests with minimal load
	tests/Load/run-smoke-load-tests.sh

smoke-load-tests-no-build: ## Run smoke load tests without rebuilding the K6 image
	tests/Load/run-smoke-load-tests.sh

average-load-tests: build-k6-docker ## Run load tests with average load
	tests/Load/run-average-load-tests.sh

stress-load-tests: build-k6-docker ## Run load tests with high load
	tests/Load/run-stress-load-tests.sh

spike-load-tests: build-k6-docker ## Run load tests with a spike of extreme load
	tests/Load/run-spike-load-tests.sh

load-tests: build-k6-docker ## Run load tests
	tests/Load/run-load-tests.sh

fixed-vu-benchmarks: build-k6-docker ## Run the fixed-VU benchmark suite against the currently running API
	tests/Load/run-fixed-vu-benchmarks.sh

fixed-vu-benchmark-report: ## Generate the fixed-VU runtime comparison report
	node tests/Load/generate-fixed-vu-benchmark-report.mjs

cache-performance-tests: setup-test-db ## Run cache performance integration tests
	$(EXEC_ENV) $(PHPUNIT) tests/Integration/Customer/Infrastructure/Repository/CachePerformanceTest.php --testdox

cache-performance-load-tests: build-k6-docker ## Run cache performance K6 load tests
	tests/Load/execute-load-test.sh rest-api/cachePerformance true false false false smoke-
	tests/Load/execute-load-test.sh rest-api/cacheReadWriteRace true false false false smoke-

build-k6-docker:
	$(DOCKER) build -t k6 -f ./tests/Load/Dockerfile .

build-spectral-docker:
	$(DOCKER) build -t core-service-spectral -f ./docker/spectral/Dockerfile .

ensure-aws-emulator: ensure-test-services ## Start the AWS emulator of the AWS load-test harness
	$(DOCKER_COMPOSE) --profile aws-harness up --detach --wait aws-emulator

aws-emulator-smoke: ensure-aws-emulator ## Verify local AWS emulator APIs used by scripts
	AWS_EMULATOR_ENDPOINT=http://localhost:$(AWS_EMULATOR_PORT) \
	AWS_ACCESS_KEY_ID="$(AWS_SQS_KEY)" \
	AWS_SECRET_ACCESS_KEY="$(AWS_SQS_SECRET)" \
	AWS_DEFAULT_REGION="$(AWS_SQS_REGION)" \
	scripts/aws-emulator-smoke.sh

infection: ## Run mutation testing with 100% MSI requirement
	$(EXEC_ENV) php -d memory_limit=-1 $(INFECTION) --initial-tests-php-options="-d memory_limit=-1" --test-framework-options="--testsuite=Unit" --show-mutations --log-verbosity=all -j$(INFECTION_JOBS) --min-msi=100 --min-covered-msi=100

execute-load-tests-script: build-k6-docker ## Execute single load test scenario.
	tests/Load/execute-load-test.sh $(scenario) $(or $(runSmoke),true) $(or $(runAverage),true) $(or $(runStress),true) $(or $(runSpike),true)

analyze-complexity: ## Analyze and report top N most complex classes using PHPMetrics (default: 20)
	@bash scripts/analyze-complexity.sh text $(if $(N),$(N),20)

analyze-complexity-json: ## Export complexity analysis as JSON using PHPMetrics
	@bash scripts/analyze-complexity.sh json $(if $(N),$(N),20)

analyze-complexity-csv: ## Export complexity analysis as CSV using PHPMetrics
	@bash scripts/analyze-complexity.sh csv $(if $(N),$(N),20)

reset-db: ensure-test-services ## Recreate the database schema for ephemeral test runs
	@$(call RECREATE_DATABASE,$(SYMFONY))

load-fixtures: ## Build the DB, control the schema validity, and load fixtures
	@$(call RECREATE_DATABASE,$(SYMFONY))
	@$(SYMFONY) app:seed-schemathesis-data

cache-clear: ## Clears and warms up the application cache for a given environment and debug mode
	$(SYMFONY) c:c

install: composer.lock ## Install vendors according to the current composer.lock file
	@$(COMPOSER) install --no-progress --prefer-dist --optimize-autoloader

update: ## Update vendors according to the current composer.json file
	@$(COMPOSER) update --no-progress --prefer-dist --optimize-autoloader

cache-warmup: ## Warmup the Symfony cache
	@$(SYMFONY) cache:warmup

purge: ## Purge cache and logs
	@if $(DOCKER_COMPOSE) ps --status running --services 2>/dev/null | grep -qx 'php'; then \
		$(DOCKER_COMPOSE) exec -u root php sh -lc 'rm -rf var/cache/* var/log/* var/logs/*'; \
	else \
		rm -rf var/cache/* var/log/* var/logs/*; \
	fi

up: ## Start the docker hub (FrankenPHP, database, redis, support services)
	@scripts/dev_token.py --key-only
	$(DOCKER_COMPOSE) up --detach

build: ## Builds the images (FrankenPHP and support services)
	@scripts/dev_token.py --key-only
	$(DOCKER_COMPOSE) build --pull --no-cache

down: ## Stop the docker hub
	$(DOCKER_COMPOSE) down --remove-orphans

sh: ## Log to the docker container
	@echo "Connecting to core-service PHP container..."
	@$(EXEC_PHP) sh

logs: ## Show all logs
	@$(DOCKER_COMPOSE) logs

new-logs: ## Show live logs
	@$(DOCKER_COMPOSE) logs --tail=0 --follow

.PHONY: start
start: ensure-test-services build-k6-docker ## Start docker, migrate the database, and build k6
	@$(call RUN_MIGRATIONS,$(SYMFONY))

start-load-test-stack: ## Start a benchmark-friendly worker-mode stack without dev hot-reload watchers
	$(LOAD_TEST_STACK_ENV) $(MAKE) start

setup-load-test-db: ## Reset the benchmark-friendly load-test stack database
	$(LOAD_TEST_STACK_ENV) $(MAKE) setup-test-db

dev-token: ## Print an access token for the local stack, ROLE=ROLE_USER for one without administrator rights
	@scripts/dev_token.py $(or $(ROLE),ROLE_ADMIN)

ps: ## Check docker containers
	$(DOCKER_COMPOSE) ps

stop: ## Stop docker and the Symfony binary server
	$(DOCKER_COMPOSE) stop

commands: ## List all Symfony commands
	@$(SYMFONY) list

coverage-html: ensure-coverage-driver setup-test-db ## Create the code coverage report with PHPUnit
	$(DOCKER_COMPOSE) exec -e XDEBUG_MODE=coverage php php -d memory_limit=-1 vendor/bin/phpunit --coverage-html=coverage/html

coverage-xml: ensure-coverage-driver setup-test-db ## Create the code coverage report with PHPUnit
	$(DOCKER_COMPOSE) exec -e XDEBUG_MODE=coverage php php -d memory_limit=-1 vendor/bin/phpunit --coverage-clover coverage/coverage.xml

generate-openapi-spec: ## Generate OpenAPI specification
	$(EXEC_PHP) php bin/console api:openapi:export --yaml --output=.github/openapi-spec/spec.yaml

generate-graphql-spec: ## Generate GraphQL specification
	$(EXEC_PHP) php bin/console api:graphql:export --output=.github/graphql-spec/spec

contract-snapshot-check: ensure-test-services ## Fail when a committed API specification is out of date
	bash scripts/ci/contract-snapshots.sh

validate-openapi-spec: generate-openapi-spec build-spectral-docker ## Generate and lint the OpenAPI spec with Spectral
	./scripts/validate-openapi-spec.sh

schemathesis-validate: ensure-test-services reset-db generate-openapi-spec ## Run Schemathesis contract validation against the live API
	@rm -rf "$(SCHEMATHESIS_REPORT_DIR)"
	@mkdir -p "$(SCHEMATHESIS_REPORT_DIR)"
	@chmod 0777 "$(SCHEMATHESIS_REPORT_DIR)"
	$(EXEC_PHP) php bin/console app:seed-schemathesis-data
	@phases="$(SCHEMATHESIS_PHASES)"; \
	token="$$(scripts/dev_token.py)"; \
	output_log="$(SCHEMATHESIS_OUTPUT_LOG)"; \
	if grep -Eq '^[[:space:]]+links:' .github/openapi-spec/spec.yaml; then \
		phases="$$phases,stateful"; \
		echo "OpenAPI links detected; enabling Schemathesis stateful phase."; \
	else \
		echo "No OpenAPI links detected; skipping Schemathesis stateful phase."; \
	fi; \
	$(DOCKER) run --rm --network=host \
		-v "$(CURDIR)/.github/openapi-spec:/schema" \
		-v "$(SCHEMATHESIS_REPORT_DIR):/reports" \
		-v "$(CURDIR)/scripts/schemathesis_hooks.py:/hooks/schemathesis_hooks.py:ro" \
		-e SCHEMATHESIS_HOOKS=/hooks/schemathesis_hooks.py \
		$(SCHEMATHESIS_IMAGE) run /schema/spec.yaml \
		--url "$(SCHEMATHESIS_API_URL)" \
		--checks all \
		--exclude-checks "$(SCHEMATHESIS_EXCLUDED_CHECKS)" \
		--phases="$$phases" \
		--workers 1 \
		--mode all \
		--max-examples "$(SCHEMATHESIS_MAX_EXAMPLES)" \
		--generation-deterministic \
		--generation-unique-inputs \
		--max-failures "$(SCHEMATHESIS_MAX_FAILURES)" \
		--request-timeout "$(SCHEMATHESIS_REQUEST_TIMEOUT)" \
		--request-retries "$(SCHEMATHESIS_REQUEST_RETRIES)" \
		--report "$(SCHEMATHESIS_REPORT_FORMATS)" \
		--report-dir /reports \
		--report-junit-path /reports/junit.xml \
		--report-har-path /reports/har.json \
		--report-ndjson-path /reports/events.ndjson \
		--coverage-format html,markdown \
		--coverage-report-html-path /reports/schema-coverage.html \
		--coverage-report-markdown-path /reports/schema-coverage.md \
		--coverage-show-missing parameters \
		--header "Authorization: Bearer $$token" \
		--header "X-Schemathesis-Test: cleanup-customers" > "$$output_log" 2>&1; \
	status=$$?; \
	grep -rlF "$$token" "$(SCHEMATHESIS_REPORT_DIR)" | xargs -r sed -i "s/$$token/[token]/g"; \
	cat "$$output_log"; \
	if [ $$status -ne 0 ]; then \
		exit $$status; \
	fi; \
	if sed 's/\x1b\[[0-9;]*m//g' "$$output_log" | grep -Eq '^Warnings:'; then \
		echo "❌ Schemathesis reported warnings. Treating warnings as CI failures."; \
		exit 1; \
	fi

aws-load-tests: ## Run load tests on AWS infrastructure
	@if [ "$(LOCAL_MODE_ENV)" = "true" ]; then $(MAKE) ensure-aws-emulator; fi
	tests/Load/aws-execute-load-tests.sh

aws-load-tests-cleanup: ## Cleanup AWS infrastructure after testing
	tests/Load/cleanup.sh

start-prod-loadtest: ## Start production environment with load testing capabilities
	$(DOCKER_COMPOSE) -f docker-compose.loadtest.yml up --detach

stop-prod-loadtest: ## Stop production load testing environment
	$(DOCKER_COMPOSE) -f docker-compose.loadtest.yml down --remove-orphans

validate-configuration: ## Validate configuration structure and detect locked file modifications
	@./scripts/validate-configuration.sh

ci: ## Run comprehensive CI checks (excludes bats and load tests)
	@echo "🚀 Running comprehensive CI checks..."
	@failed_checks=""; \
	echo "1️⃣  Validating repository configuration..."; \
	if ! make validate-configuration; then failed_checks="$$failed_checks\n❌ configuration validation"; fi; \
	if ! make forbid-legacy-stack; then failed_checks="$$failed_checks\n❌ legacy stack"; fi; \
	echo "2️⃣  Validating composer.json and composer.lock..."; \
	if ! make composer-validate; then failed_checks="$$failed_checks\n❌ composer validation"; fi; \
	echo "3️⃣  Checking Symfony requirements..."; \
	if ! make check-requirements; then failed_checks="$$failed_checks\n❌ Symfony requirements check"; fi; \
	echo "4️⃣  Running security analysis..."; \
	if ! make check-security; then failed_checks="$$failed_checks\n❌ security analysis"; fi; \
	echo "5️⃣  Fixing code style with PHP CS Fixer..."; \
	if ! make phpcsfixer; then failed_checks="$$failed_checks\n❌ PHP CS Fixer"; fi; \
	echo "6️⃣  Running static analysis with Psalm..."; \
	if ! make psalm; then failed_checks="$$failed_checks\n❌ Psalm static analysis"; fi; \
	echo "7️⃣  Running security taint analysis..."; \
	if ! make psalm-security; then failed_checks="$$failed_checks\n❌ Psalm security analysis"; fi; \
	echo "8️⃣  Running code quality analysis with PHPMD..."; \
	if ! make phpmd; then failed_checks="$$failed_checks\n❌ PHPMD quality analysis"; fi; \
	echo "9️⃣  Running code quality analysis with PHPInsights..."; \
	if ! make phpinsights; then failed_checks="$$failed_checks\n❌ PHPInsights quality analysis"; fi; \
	echo "🔟  Validating architecture with Deptrac and the shard-ready rules..."; \
	if ! make deptrac; then failed_checks="$$failed_checks\n❌ Deptrac architecture validation"; fi; \
	if ! make shard-rules; then failed_checks="$$failed_checks\n❌ shard-ready rules"; fi; \
	echo "1️⃣1️⃣ Running complete test suite (unit, integration, memory, e2e)..."; \
	if ! make unit-tests; then failed_checks="$$failed_checks\n❌ unit tests"; fi; \
	if ! make integration-tests; then failed_checks="$$failed_checks\n❌ integration tests"; fi; \
	if ! make memory-tests; then failed_checks="$$failed_checks\n❌ memory tests"; fi; \
	if ! make behat; then failed_checks="$$failed_checks\n❌ Behat e2e tests"; fi; \
	echo "1️⃣2️⃣ Running mutation testing with Infection..."; \
	if ! make infection; then failed_checks="$$failed_checks\n❌ mutation testing"; fi; \
	echo "1️⃣3️⃣ Validating OpenAPI specification..."; \
	if ! make validate-openapi-spec; then failed_checks="$$failed_checks\n❌ OpenAPI spec validation"; fi; \
	if [ -n "$$failed_checks" ]; then \
		echo ""; \
		echo "💥 CI checks completed with failures:"; \
		printf "$$failed_checks\n"; \
		echo ""; \
		echo "❌ CI checks failed! Please fix the above issues."; \
		exit 1; \
	else \
		echo "✅ CI checks successfully passed!"; \
	fi

# A target that a workflow runs belongs here, in `ci` or in the list of exemptions (ci-lanes-check).
CI_RELEASE_TARGETS := ci bats docs-check pin-check ci-lanes-check helper-tests chart-test alerts-test \
	contract-snapshot-check integration-negative-tests migrations-diff-check integration-tests-pooler \
	citus-guard citus-guard-negative cache-performance-tests cache-performance-load-tests \
	schemathesis-validate smoke-load-tests worker-mode-verification

ci-release: ## Run every check of the release gate against the running stack of `make start`
	@bash scripts/ci/release.sh $(CI_RELEASE_TARGETS)

pr-comments: ## Retrieve ALL unresolved comments (including outdated) for current PR (markdown format)
	@if ! command -v gh >/dev/null 2>&1; then \
		echo "Error: GitHub CLI (gh) is required but not installed."; \
		echo "Visit: https://cli.github.com/ for installation instructions"; \
		exit 1; \
	fi
	@if ! command -v jq >/dev/null 2>&1; then \
		echo "Error: jq is required but not installed."; \
		echo "Install via package manager (e.g., apt-get install jq, brew install jq)"; \
		exit 1; \
	fi
ifdef PR
	@echo "Retrieving ALL unresolved comments (including outdated) for PR #$(PR)..."
	@GITHUB_HOST="$(GITHUB_HOST)" INCLUDE_OUTDATED="true" \
		./scripts/get-pr-comments.sh "$(PR)" "$${FORMAT:-markdown}"
else
	@echo "Auto-detecting PR from current git branch..."
	@GITHUB_HOST="$(GITHUB_HOST)" INCLUDE_OUTDATED="true" \
		./scripts/get-pr-comments.sh "$${FORMAT:-markdown}"
endif

pr-comments-current: ## Retrieve only NON-OUTDATED unresolved comments (markdown format)
	@if ! command -v gh >/dev/null 2>&1; then \
		echo "Error: GitHub CLI (gh) is required but not installed."; \
		echo "Visit: https://cli.github.com/ for installation instructions"; \
		exit 1; \
	fi
	@if ! command -v jq >/dev/null 2>&1; then \
		echo "Error: jq is required but not installed."; \
		echo "Install via package manager (e.g., apt-get install jq, brew install jq)"; \
		exit 1; \
	fi
ifdef PR
	@echo "Retrieving non-outdated comments for PR #$(PR)..."
	@GITHUB_HOST="$(GITHUB_HOST)" INCLUDE_OUTDATED="false" \
		./scripts/get-pr-comments.sh "$(PR)" "$${FORMAT:-markdown}"
else
	@echo "Auto-detecting PR from current git branch..."
	@GITHUB_HOST="$(GITHUB_HOST)" INCLUDE_OUTDATED="false" \
		./scripts/get-pr-comments.sh "$${FORMAT:-markdown}"
endif

pr-comments-all: ## Retrieve ALL unresolved comments (with pagination) for a GitHub Pull Request
	@if ! command -v gh >/dev/null 2>&1; then \
		echo "Error: GitHub CLI (gh) is required but not installed."; \
		echo "Visit: https://cli.github.com/ for installation instructions"; \
		exit 1; \
	fi
	@if ! command -v jq >/dev/null 2>&1; then \
		echo "Error: jq is required but not installed."; \
		echo "Install via package manager (e.g., apt-get install jq, brew install jq)"; \
		exit 1; \
	fi
ifdef PR
	@GITHUB_HOST="$(GITHUB_HOST)" INCLUDE_OUTDATED="$${INCLUDE_OUTDATED:-false}" VERBOSE="$${VERBOSE:-false}" \
		./scripts/get-pr-comments.sh "$(PR)" "$${FORMAT:-text}"
else
	@GITHUB_HOST="$(GITHUB_HOST)" INCLUDE_OUTDATED="$${INCLUDE_OUTDATED:-false}" VERBOSE="$${VERBOSE:-false}" \
		./scripts/get-pr-comments.sh "$${FORMAT:-text}"
endif

pr-comments-to-file: ## Fetch ALL unresolved PR comments and save to pr-comments-errors.txt
	@if ! command -v gh >/dev/null 2>&1; then \
		echo "Error: GitHub CLI (gh) is required but not installed."; \
		echo "Visit: https://cli.github.com/ for installation instructions"; \
		exit 1; \
	fi
	@if ! command -v jq >/dev/null 2>&1; then \
		echo "Error: jq is required but not installed."; \
		echo "Install via package manager (e.g., apt-get install jq, brew install jq)"; \
		exit 1; \
	fi
	@echo "📝 Fetching all unresolved PR comments and saving to file..."
	@output_file="$${OUTPUT_FILE:-pr-comments-errors.txt}"; \
	if [ -f "$$output_file" ]; then \
		echo "⚠️  File $$output_file already exists. Creating backup..."; \
		mv "$$output_file" "$$output_file.backup.$(shell date +%Y%m%d_%H%M%S)"; \
	fi; \
	{ \
		echo "========================================"; \
		echo "PR Comments and Errors Report"; \
		echo "Generated: $(shell date '+%Y-%m-%d %H:%M:%S')"; \
		echo "========================================"; \
		echo ""; \
	} > "$$output_file"; \
	if [ -n "$(PR)" ]; then \
		GITHUB_HOST="$(GITHUB_HOST)" INCLUDE_OUTDATED="$${INCLUDE_OUTDATED:-true}" VERBOSE="false" \
			./scripts/get-pr-comments.sh "$(PR)" "text" >> "$$output_file" 2>&1 || true; \
	else \
		GITHUB_HOST="$(GITHUB_HOST)" INCLUDE_OUTDATED="$${INCLUDE_OUTDATED:-true}" VERBOSE="false" \
			./scripts/get-pr-comments.sh "text" >> "$$output_file" 2>&1 || true; \
	fi; \
	comment_count=$$(grep -c "^Comment ID:" "$$output_file" || echo "0"); \
	echo "" >> "$$output_file"; \
	echo "========================================" >> "$$output_file"; \
	echo "Report Summary:" >> "$$output_file"; \
	echo "Total Comments Found: $$comment_count" >> "$$output_file"; \
	echo "Report saved to: $$output_file" >> "$$output_file"; \
	echo "========================================" >> "$$output_file"; \
	if [ "$$comment_count" -gt 0 ]; then \
		echo "✅ Report successfully saved to: $$output_file"; \
		echo "📊 Total comments found: $$comment_count"; \
		echo "📄 Total lines in report: $$(wc -l < "$$output_file")"; \
	else \
		echo "⚠️  No unresolved comments found in this PR"; \
		echo "📄 Report saved to: $$output_file"; \
	fi
