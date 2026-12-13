# activities' tasks. `test`, `lint` and `check` need nothing but Docker: their own PostgreSQL in
# their own Compose project (compose.test.yaml), apart from the platform.
export HOST_UID := $(shell id -u)
export HOST_GID := $(shell id -g)
TEST := docker compose -f compose.test.yaml
DEV := $(TEST) run --rm --no-TTY activities-dev

.PHONY: install test lint check down setup up stop deploy
PLATFORM_DIR ?= ../personal-hub

install: ## Composer dependencies into vendor/ (from composer.lock)
	$(TEST) build -q activities-dev
	$(DEV) composer install -q --no-progress

test: install ## Every test: PHPUnit (unit, ports, contract, end to end) and Behat (application)
	$(DEV) sh -c 'bin/console doctrine:migrations:migrate -n -q && vendor/bin/phpunit && vendor/bin/behat --strict --no-interaction' < /dev/null

lint: install ## PHPStan (level max, phpat layers) and PHP_CodeSniffer (PSR-12)
	$(DEV) sh -c 'vendor/bin/phpstan analyse --no-progress --memory-limit=1G && vendor/bin/phpcs' < /dev/null

check: test lint ## Everything CI runs: composer validate and audit too
	# Not --strict: an app pins exact versions on purpose, which --strict counts as a failure.
	$(DEV) sh -c 'composer validate && composer audit --locked' < /dev/null

down: ## Stop and remove the test database
	$(TEST) down -v

setup: ## Create .env, the database and broker user (in the running platform)
	PLATFORM_DIR=$(PLATFORM_DIR) bin/setup

up: setup ## Build and start activities next to the platform, then compose the gateways' schemas
	docker compose up -d --build --wait activities activities-migrate activities-worker
	$(MAKE) -C $(PLATFORM_DIR) compose-schema

stop: ## Stop activities on the platform (its data stays)
	docker compose down

deploy: ## Deploy the latest main commit to the server once its image is on Docker Hub
	PLATFORM_DIR=$(PLATFORM_DIR) bin/deploy
