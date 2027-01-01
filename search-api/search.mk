export SEARCH_SECRETS_DIR ?= $(HOME)/.config/restaurant-backend-demos/$(COMPOSE_PROJECT_NAME)-meili
SEARCH_DIR := $(dir $(lastword $(MAKEFILE_LIST)))
# Команды выполняются в постоянном контейнере запущенного стенда.
SEARCH_TOOLS := docker compose exec -T search-tools

.PHONY: search-secrets search-index search-check search-test search-unit search-functional search-http search-shell
search-secrets:
	sh $(SEARCH_DIR)docker/development/secrets.sh
search-index:
	$(SEARCH_TOOLS) php bin/console.php menu:index
search-check:
	$(SEARCH_TOOLS) composer check
search-test:
	$(SEARCH_TOOLS) sh tests/check.sh test
search-unit:
	$(SEARCH_TOOLS) composer test:unit
search-functional:
	$(SEARCH_TOOLS) composer test:functional
search-http:
	$(SEARCH_TOOLS) sh tests/check.sh http
search-shell:
	docker compose exec search-tools sh
