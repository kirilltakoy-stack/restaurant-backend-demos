export COMPOSE_PROJECT_NAME ?= portfolio-events
include events.mk

.PHONY: secrets init up down logs shell api-check test test-unit test-functional test-http
secrets: events-secrets
init: secrets
	docker compose up --build -d --wait
up: secrets
	docker compose up -d --wait
down:
	docker compose down
logs:
	docker compose logs --follow --tail=100
shell: events-shell
api-check: events-check
test: events-test
test-unit: events-unit
test-functional: events-functional
test-http: events-http
