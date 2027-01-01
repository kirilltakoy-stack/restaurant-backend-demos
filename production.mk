# Локальный стенд на production-образах. Имя проекта и секреты не пересекаются со стендами разработки.
PRODUCTION_PROJECT := portfolio-production
export PRODUCTION_SECRETS_DIR ?= $(HOME)/.config/restaurant-backend-demos/$(PRODUCTION_PROJECT)
PRODUCTION_FILES := -f compose.production.yaml
# Имя задано явно: COMPOSE_PROJECT_NAME из окружения направил бы команды на стенд разработки. Локальный файл окружения не читается.
PRODUCTION_COMPOSE := docker compose --env-file /dev/null -p $(PRODUCTION_PROJECT) $(PRODUCTION_FILES)

.PHONY: production-init production-secrets production-build production-up production-update production-stop production-ps production-logs production-http retention-check
# Первая подготовка: секреты, готовые образы и сборка. Контейнеры не создаёт.
production-init: production-secrets production-build
	$(PRODUCTION_COMPOSE) pull --ignore-buildable --policy missing
production-secrets:
	COMPOSE_PROJECT_NAME=$(PRODUCTION_PROJECT) BOOKING_SECRETS_DIR="$(PRODUCTION_SECRETS_DIR)/booking" sh booking-api/docker/development/postgres/secrets.sh
	COMPOSE_PROJECT_NAME=$(PRODUCTION_PROJECT) SEARCH_SECRETS_DIR="$(PRODUCTION_SECRETS_DIR)/search" sh search-api/docker/development/secrets.sh
	COMPOSE_PROJECT_NAME=$(PRODUCTION_PROJECT) EVENTS_SECRETS_DIR="$(PRODUCTION_SECRETS_DIR)/events" sh events-api/docker/development/secrets.sh
	@# Роль очистки есть только в этом окружении. Существующий пароль не меняем.
	@umask 077; for service in booking events; do \
		file="$(PRODUCTION_SECRETS_DIR)/$$service/cleaner_password"; \
		[ -s "$$file" ] || { openssl rand -hex 32 > "$$file" && chmod 0444 "$$file"; } || exit 1; \
	done
# Собирает образы. Работающие контейнеры остаются на прежних до production-update.
production-build:
	$(PRODUCTION_COMPOSE) build
# Запускает стенд без сборки. Существующие контейнеры не пересоздаёт, даже если образы или конфигурация изменились.
production-up:
	$(PRODUCTION_COMPOSE) up -d --wait --no-build --pull never --no-recreate
# Переводит стенд на собранные образы и текущую конфигурацию. Изменившиеся контейнеры пересоздаются, тома остаются.
production-update: production-secrets
	@# Роль очистки нужна раньше миграций: они выдают ей права. В новой базе её создаёт сам PostgreSQL.
	$(PRODUCTION_COMPOSE) up -d --wait --no-build --pull never booking-db events-db
	$(PRODUCTION_COMPOSE) exec -T -u postgres booking-db psql -X -q -v ON_ERROR_STOP=1 -d booking -f /docker-entrypoint-initdb.d/20-cleaner.sql
	$(PRODUCTION_COMPOSE) exec -T -u postgres events-db psql -X -q -v ON_ERROR_STOP=1 -d events -f /docker-entrypoint-initdb.d/20-cleaner.sql
	$(PRODUCTION_COMPOSE) up -d --wait --no-build --pull never
production-stop:
	$(PRODUCTION_COMPOSE) stop
production-ps:
	$(PRODUCTION_COMPOSE) ps --all
production-logs:
	$(PRODUCTION_COMPOSE) logs --follow --tail=100
# Проверяет публичный Nginx работающего стенда. Создаёт восемь броней в отдельных запусках демо, образы и контейнеры не меняет.
production-http: export PRODUCTION_URL ?= http://127.0.0.1:$(or $(PRODUCTION_PORT),8770)
production-http: export PRODUCTION_NGINX ?= $(PRODUCTION_PROJECT)-nginx-1
production-http:
	node docker/production/check.mjs
	node docker/production/check-failures.mjs
# Проверяет очистку, пределы очередей и журналы на отдельном стенде с созданными для этого данными.
# Другие стенды не затрагивает: у него своё имя, порт, тома, секреты и тег образов. После проверки стенд остановлен, но не удалён.
RETENTION_MAKE = $(MAKE) PRODUCTION_PROJECT=portfolio-retention-check PRODUCTION_PORT=8772 PRODUCTION_VERSION=retention-check \
	PRODUCTION_SECRETS_DIR="$(HOME)/.config/restaurant-backend-demos/portfolio-retention-check" COMPOSE_PROFILES= \
	PRODUCTION_FILES="-f compose.production.yaml -f docker/production/retention-check.yaml"
retention-check:
	$(RETENTION_MAKE) production-init
	$(RETENTION_MAKE) production-update
	node docker/production/check-retention.mjs
	@# Сервисы очистки становятся healthy только после успешного удаления.
	$(RETENTION_MAKE) COMPOSE_PROFILES=cleanup production-up
	$(RETENTION_MAKE) COMPOSE_PROFILES=cleanup production-stop
