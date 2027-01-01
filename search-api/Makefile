export COMPOSE_PROJECT_NAME ?= portfolio-search
include search.mk

.PHONY: secrets init up down logs shell api-check test test-unit test-functional test-http
secrets: search-secrets
init: secrets
	docker compose up --build -d --wait
up: secrets
	docker compose up -d --wait
down:
	docker compose down
logs:
	docker compose logs --follow --tail=100
shell: search-shell
api-check: search-check
test: search-test
test-unit: search-unit
test-functional: search-functional
test-http: search-http
