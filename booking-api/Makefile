export COMPOSE_PROJECT_NAME ?= portfolio-booking
include booking.mk

.PHONY: secrets init up down logs shell api-check test test-unit test-functional test-http
.PHONY: test-migrations migrations-status migrations-list migrations-check migrations-diff
secrets: booking-secrets
init: secrets
	docker compose up --build -d --wait
up: secrets
	docker compose up -d --wait
down:
	docker compose down
logs:
	docker compose logs --follow --tail=100
shell: booking-shell
api-check: booking-check
test: booking-test
test-unit: booking-unit
test-functional: booking-functional
test-http: booking-http
test-migrations: booking-test-migrations
migrations-status: booking-migrations-status
migrations-list: booking-migrations-list
migrations-check: booking-migrations-check
migrations-diff: booking-migrations-diff
