.PHONY: help
.DEFAULT_GOAL := help

help: ## Affiche cette aide
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | sort | awk 'BEGIN {FS = ":.*?## "}; {printf "\033[36m%-30s\033[0m %s\n", $$1, $$2}'

# Default configuration
PHP_BIN := php
COMPOSER_BIN := composer
PHPUNIT_BIN := php bin/phpunit
CONSOLE_BIN := php bin/console

##
## Qualité de code
##---------------------------------------------------------------------------

phpcs: ## Vérifie le code avec PHP CodeSniffer
	vendor/bin/phpcs

phpcs-fix:: ## Corrige automatiquement les erreurs de style
	vendor/bin/phpcbf

phpstan: ## Analyse statique avec PHPStan
	vendor/bin/phpstan analyse

lint: ## Valide la config YAML (contre config/schema.json), les templates Twig, les expressions et le conteneur
	$(CONSOLE_BIN) lint:yaml config --parse-tags
	$(CONSOLE_BIN) lint:twig src
	$(CONSOLE_BIN) lint:expressions
	$(CONSOLE_BIN) lint:container

qa: phpcs phpstan lint ## Lance tous les outils de qualité (phpcs + phpstan + lint)

##
## Projet
##---------------------------------------------------------------------------

install: ## Installe les dépendances
	composer install

update: ## Met à jour les dépendances
	composer update

cache-clear: ## Vide le cache
	php bin/console cache:clear

cache-warmup: ## Préchauffe le cache
	php bin/console cache:warmup

##
## Base de données
##---------------------------------------------------------------------------

db-create: ## Crée la base de données
	php bin/console doctrine:database:create --if-not-exists

db-drop: ## Supprime la base de données
	php bin/console doctrine:database:drop --force --if-exists

db-migrate: ## Exécute les migrations
	php bin/console doctrine:migrations:migrate --no-interaction

db-update: ## Met à jour le schéma de la base de données (doctrine:schema:update)
	php bin/console doctrine:schema:update --force

audit-schema-update: ## Met à jour le schéma de la base d'audit (vgr_audit)
	php bin/console audit:schema:update --force

db-rollback: ## Annule la dernière migration
	php bin/console doctrine:migrations:migrate prev --no-interaction

db-fixtures: ## Charge les fixtures
	php bin/console doctrine:fixtures:load --no-interaction

db-import: ## Importe var/database/dump.sql dans la base de données locale
	@test -f var/database/dump.sql || (echo "Fichier var/database/dump.sql introuvable" && exit 1)
	@DB_URL=$$(grep -E "^DATABASE_URL=" .env.local 2>/dev/null | head -1 | sed 's/^DATABASE_URL=//;s/"//g') && \
	DB_USER=$$(echo "$$DB_URL" | sed -E 's|.*://([^:]+):.*|\1|') && \
	DB_PASS=$$(echo "$$DB_URL" | sed -E 's|.*://[^:]+:([^@]+)@.*|\1|') && \
	DB_HOST=$$(echo "$$DB_URL" | sed -E 's|.*@([^:/]+).*|\1|') && \
	DB_PORT=$$(echo "$$DB_URL" | sed -E 's|.*:([0-9]+)/.*|\1|') && \
	DB_NAME=$$(echo "$$DB_URL" | sed -E 's|.*/([^?]+).*|\1|') && \
	echo "Importation de var/database/dump.sql dans $$DB_NAME..." && \
	mysql -u"$$DB_USER" -p"$$DB_PASS" -h"$$DB_HOST" -P"$$DB_PORT" "$$DB_NAME" < var/database/dump.sql && \
	echo "Import terminé."

db-reset: db-drop db-create db-migrate db-fixtures ## Réinitialise complètement la base de données

##@ Database
db-local: ## Create local database with fixtures
	@echo "$(YELLOW)Setting up local database...$(RESET)"
	$(CONSOLE_BIN) doctrine:database:drop --force --if-exists
	$(CONSOLE_BIN) doctrine:database:create
	$(CONSOLE_BIN) doctrine:migrations:migrate --no-interaction
	$(CONSOLE_BIN) doctrine:fixtures:load --no-interaction

db-test: ## Create test database with fixtures
	@echo "$(YELLOW)Setting up test database...$(RESET)"
	$(CONSOLE_BIN) doctrine:database:drop --force --env=test --if-exists
	$(CONSOLE_BIN) doctrine:database:create --env=test
	$(CONSOLE_BIN) doctrine:migrations:migrate --no-interaction --env=test
	$(CONSOLE_BIN) doctrine:schema:validate --skip-mapping --env=test
	@echo "$(YELLOW)Loading fixtures...$(RESET)"
	$(CONSOLE_BIN) doctrine:fixtures:load --env=test --no-interaction
	@echo "$(GREEN)Test database ready with fixtures loaded!$(RESET)"

##
## Tests
##---------------------------------------------------------------------------

test: ## Lance les tests
	php bin/phpunit

test-coverage: ## Lance les tests avec couverture de code (PCOV)
	php -d pcov.enabled=1 bin/phpunit --coverage-html var/coverage

test-vgr-core-api: ## Run VideoGamesRecords Core API tests only
	@echo "$(GREEN)Running VideoGamesRecords Core API tests...$(RESET)"
	@echo "$(YELLOW)Clearing rate limiter cache...$(RESET)"
	$(PHPUNIT_BIN) tests/BoundedContext/VideoGamesRecords/Core/Functional/Api/ --testdox

##
## Assets
##---------------------------------------------------------------------------

assets-install: ## Installe les assets dans le répertoire public
	php bin/console assets:install

assets-compile: ## Compile les assets dans le répertoire public
	php bin/console asset-map:compile

##
## Déploiement
##---------------------------------------------------------------------------

##
## Sécurité
##---------------------------------------------------------------------------

jwt-keys: ## Génère les clés privée/publique JWT
	php bin/console lexik:jwt:generate-keypair --overwrite

##
## Messenger
##---------------------------------------------------------------------------

messenger-consume: ## Consomme les messages de la queue Messenger
	php bin/console messenger:consume async -vv

##
## Serveur de développement
##---------------------------------------------------------------------------

serve: ## Démarre le serveur Symfony et compile les assets en mode watch
	symfony server:start -d --no-tls
	npm run watch

serve-stop: ## Arrête le serveur Symfony
	symfony server:stop

serve-log: ## Affiche les logs du serveur
	symfony server:log

ngrok: ## Expose le serveur local via ngrok (port 8000) pour tester les OAuth (Steam, etc.)
	ngrok http 8000
