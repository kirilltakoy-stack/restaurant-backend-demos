export COMPOSE_PROJECT_NAME ?= restaurant-backend-demos
include booking-api/booking.mk
include search-api/search.mk
include events-api/events.mk
include production.mk

# Общие команды стенда. Команды одного сервиса начинаются с его имени: booking-test, search-index, events-restart.
.PHONY: secrets init up down logs api-check test test-unit test-functional test-http
secrets: booking-secrets search-secrets events-secrets
init: secrets
	docker compose up --build -d --wait
	docker compose exec -T web-tools npm run build
up: secrets
	docker compose up -d --wait
	docker compose exec -T web-tools npm run build
down:
	docker compose down
logs:
	docker compose logs --follow --tail=100
api-check: booking-check search-check events-check
test: booking-test search-test events-test web-test
test-unit: booking-unit search-unit events-unit
test-functional: booking-functional search-functional events-functional
test-http: booking-http search-http events-http web-test

.PHONY: web-build web-test
web-build:
	docker compose up --build --no-deps -d --wait web-tools
	docker compose exec -T web-tools npm run build
web-test:
	docker compose exec -T web-tools npm run typecheck
	docker compose exec -T -e WEB_INTEGRATION=1 web-tools npm test
