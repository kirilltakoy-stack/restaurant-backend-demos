export BOOKING_SECRETS_DIR ?= $(HOME)/.config/restaurant-backend-demos/$(COMPOSE_PROJECT_NAME)
BOOKING_DIR := $(dir $(lastword $(MAKEFILE_LIST)))
# Команды выполняются в постоянных контейнерах запущенного стенда.
BOOKING_TOOLS := docker compose exec -T booking-tools
BOOKING_MIGRATOR := docker compose exec -T booking-migration-tools

.PHONY: booking-secrets booking-check booking-test booking-unit booking-functional booking-http booking-shell
.PHONY: booking-test-migrations booking-migrations-status booking-migrations-list booking-migrations-check booking-migrations-diff
booking-secrets:
	sh $(BOOKING_DIR)docker/development/postgres/secrets.sh
booking-check:
	$(BOOKING_TOOLS) composer check
booking-test:
	$(BOOKING_TOOLS) sh tests/check.sh test
	$(BOOKING_MIGRATOR) vendor/bin/pest tests/Migration --cache-directory=/tmp/pest --colors=never
booking-unit:
	$(BOOKING_TOOLS) composer test:unit
booking-functional:
	$(BOOKING_TOOLS) composer test:functional
booking-http:
	$(BOOKING_TOOLS) sh tests/check.sh http
booking-shell:
	docker compose exec booking-tools sh
booking-test-migrations:
	$(BOOKING_MIGRATOR) vendor/bin/pest tests/Migration --cache-directory=/tmp/pest --colors=never
booking-migrations-status:
	$(BOOKING_MIGRATOR) php bin/console.php migrations:status
booking-migrations-list:
	$(BOOKING_MIGRATOR) php bin/console.php migrations:list
booking-migrations-check:
	$(BOOKING_MIGRATOR) php bin/console.php migrations:up-to-date --fail-on-unregistered
booking-migrations-diff: booking-migrations-check
	docker compose exec -T booking-migration-generator php bin/console.php migrations:diff --allow-empty-diff \
		--filter-expression='~^(?!doctrine_migration_versions$$)~'
