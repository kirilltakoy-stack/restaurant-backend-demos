export EVENTS_SECRETS_DIR ?= $(HOME)/.config/restaurant-backend-demos/$(COMPOSE_PROJECT_NAME)-events
EVENTS_DIR := $(dir $(lastword $(MAKEFILE_LIST)))
# Команды выполняются в постоянном контейнере запущенного стенда.
EVENTS_TOOLS := docker compose exec -T events-tools

.PHONY: events-secrets events-restart events-check events-test events-unit events-functional events-http events-shell
events-secrets:
	sh $(EVENTS_DIR)docker/development/secrets.sh
events-restart:
	docker compose restart events-consumer events-dead-letters events-outbox events-loyalty
events-check:
	$(EVENTS_TOOLS) composer check
# Без перезапуска тесты проверяли бы обработчики со старым кодом.
events-test: events-restart
	$(EVENTS_TOOLS) sh tests/check.sh test
events-unit:
	$(EVENTS_TOOLS) composer test:unit
events-functional: events-restart
	$(EVENTS_TOOLS) composer test:functional
events-http:
	$(EVENTS_TOOLS) sh tests/check.sh http
events-shell:
	docker compose exec events-tools sh
