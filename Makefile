# Peerdby pour WordPress : tout passe par des conteneurs (podman), aucun outil PHP sur le poste.
# SELinux (Rocky, Fedora) : les conteneurs tournent avec `label=disable`, jamais `:z` ni `:Z` sur le dépôt.

PODMAN         ?= podman
RUN            := $(PODMAN) run --rm --security-opt label=disable
WP_IMAGE       := docker.io/library/wordpress:7.1-php8.3-apache
CLI_IMAGE      := docker.io/library/wordpress:cli-php8.3
DB_IMAGE       := docker.io/library/mariadb:11.4
COMPOSER_IMAGE := docker.io/library/composer:2
# Journal des versions (cliff.toml) ; 2.14.2, publiée le 18/09/2026.
CLIFF_IMAGE    := docker.io/orhunp/git-cliff:2.14.2
# Plugin Check figé, pour que la CI juge chaque version avec les mêmes règles.
PLUGIN_CHECK   := 2.2.0
# Tous les contrôles de Plugin Check : sans le chargement de son cli.php avant WordPress, WP-CLI ne fait que les contrôles statiques
# (les contrôles à l'exécution, sur les scripts et styles chargés, n'existent pas). Puis les contrôles expérimentaux et ceux de
# faible gravité, que WP-CLI tait par défaut.
CHECK_ALL      := --require=./wp-content/plugins/plugin-check/cli.php --include-experimental \
                  --include-low-severity-errors --include-low-severity-warnings

NET      := peerdby-wp-net
DB       := peerdby-wp-db
WP       := peerdby-wp
WP_HTML  := peerdby-wp-html
WP_PORT  ?= 8091
WP_URL   ?= http://localhost:$(WP_PORT)
# Base locale jetable : identifiants d'essai, jamais ceux d'un vrai site.
DB_PASS  := peerdby-essai

# COMPOSER_AUTH : jeton de la CI pour les téléchargements de Composer depuis GitHub ; passé seulement s'il est défini.
TOOLS := $(RUN) -e COMPOSER_AUTH -v $(CURDIR):/app -w /app $(COMPOSER_IMAGE)
CLIFF := $(RUN) -v $(CURDIR):/app -w /app $(CLIFF_IMAGE)
# WP_EXTRA : options de conteneur de l'essai de bout en bout (hôte et autorité de la plateforme locale).
# Le wp-config.php de l'image lit la base dans l'environnement : WP-CLI reçoit le même.
WP_DB_ENV := -e WORDPRESS_DB_HOST=$(DB) -e WORDPRESS_DB_USER=root -e WORDPRESS_DB_PASSWORD=$(DB_PASS) -e WORDPRESS_DB_NAME=wordpress
CLI   := $(RUN) --network $(NET) --user 33:33 $(WP_EXTRA) $(WP_DB_ENV) -v $(WP_HTML):/var/www/html \
         -v $(CURDIR):/var/www/html/wp-content/plugins/peerdby:ro $(CLI_IMAGE)

.DEFAULT_GOAL := help
.PHONY: help vendor lint fix stan test db up down wp check check-zip zip badge i18n changelog release release-tag

help: ## Liste les cibles
	@grep -E '^[a-z0-9-]+:.*## ' $(MAKEFILE_LIST) | awk -F':.*## ' '{printf "  %-12s %s\n", $$1, $$2}'

vendor: composer.json ## Installe les outils de développement (Composer)
	$(TOOLS) install --no-interaction --no-progress

lint: ## WordPress Coding Standards et compatibilité PHP
	$(TOOLS) vendor/bin/phpcs

fix: ## Corrige ce que phpcbf sait corriger
	$(TOOLS) vendor/bin/phpcbf || true

stan: ## Analyse statique (PHPStan)
	$(TOOLS) vendor/bin/phpstan analyse --memory-limit=1G --no-progress

db: ## Démarre la base MariaDB d'essai
	@$(PODMAN) network exists $(NET) || $(PODMAN) network create $(NET) >/dev/null
	@$(PODMAN) container exists $(DB) || $(PODMAN) run -d --name $(DB) --network $(NET) \
		--security-opt label=disable -e MARIADB_ROOT_PASSWORD=$(DB_PASS) -e MARIADB_DATABASE=wordpress \
		$(DB_IMAGE) >/dev/null
	@$(PODMAN) start $(DB) >/dev/null
	@# Prête quand une requête authentifiée passe en TCP : le serveur temporaire de la première initialisation n'écoute pas en
	@# TCP, et `mariadb-admin ping` le dit vivant même sans le mot de passe (CI du 01/12 : « Access denied » pendant l'initialisation).
	@for i in $$(seq 1 90); do \
		$(PODMAN) exec $(DB) mariadb --protocol=tcp -h127.0.0.1 -uroot -p$(DB_PASS) -e 'SELECT 1' >/dev/null 2>&1 && break; \
		[ $$i -lt 90 ] || { echo "La base d'essai n'a pas démarré en 90 s." >&2; exit 1; }; \
		sleep 1; \
	done
	@$(PODMAN) exec $(DB) mariadb --protocol=tcp -h127.0.0.1 -uroot -p$(DB_PASS) -e 'CREATE DATABASE IF NOT EXISTS wptests'

test: db ## Tests PHPUnit, avec la suite de tests de WordPress
	$(RUN) --network $(NET) -v $(CURDIR):/app -w /app --entrypoint php \
		-e WP_TESTS_DB_HOST=$(DB) -e WP_TESTS_DB_PASSWORD=$(DB_PASS) \
		$(WP_IMAGE) vendor/bin/phpunit $(ARGS)

up: db ## Démarre un WordPress d'essai sur $(WP_URL), plugin monté en lecture seule
	@$(PODMAN) container exists $(WP) || $(PODMAN) run -d --name $(WP) --network $(NET) \
		--security-opt label=disable -p $(WP_PORT):80 $(WP_EXTRA) \
		$(WP_DB_ENV) -v $(WP_HTML):/var/www/html \
		-v $(CURDIR):/var/www/html/wp-content/plugins/peerdby:ro $(WP_IMAGE) >/dev/null
	@$(PODMAN) start $(WP) >/dev/null
	@for i in $$(seq 1 30); do $(PODMAN) exec $(WP) test -f /var/www/html/wp-config.php && break; sleep 1; done
	@$(CLI) wp core is-installed 2>/dev/null || $(CLI) wp core install --url=$(WP_URL) --title=Essai \
		--admin_user=admin --admin_password=admin --admin_email=admin@example.org --skip-email
	$(CLI) wp plugin activate peerdby
	@echo "WordPress d'essai : $(WP_URL)/wp-admin (admin / admin)"

down: ## Arrête et efface le WordPress et la base d'essai
	-$(PODMAN) rm -f $(WP) $(DB) >/dev/null 2>&1
	-$(PODMAN) volume rm -f $(WP_HTML) >/dev/null 2>&1
	-$(PODMAN) network rm $(NET) >/dev/null 2>&1

wp: ## Commande WP-CLI sur le WordPress d'essai : make wp ARGS="plugin list"
	$(CLI) wp $(ARGS)

# Le dépôt porte des fichiers de développement (.gitignore, tests…) que Plugin Check refuse à bon droit : c'est l'archive qui
# compte, celle qu'installent les sites et que recevra WordPress.org.
check: check-zip ## Plugin Check, tous contrôles, sur le contenu de l'archive (comme check-zip)

# Le contenu exact de l'archive, pas le dépôt : c'est lui qu'installent les sites (et que relira WordPress.org). Tous les
# contrôles ; échoue sur toute erreur, les avertissements restent affichés.
check-zip: zip up ## Plugin Check sur le contenu de l'archive (WordPress d'essai de make up)
	@rm -rf dist/check && mkdir -p dist/check
	@v=$$(python3 -I tools/release.py version) && python3 -I -m zipfile -e dist/peerdby-$$v.zip dist/check
	@$(CLI) wp plugin is-installed plugin-check || $(CLI) wp plugin install plugin-check --version=$(PLUGIN_CHECK)
	@$(CLI) wp plugin activate plugin-check >/dev/null
	@$(RUN) --network $(NET) --user 33:33 $(WP_DB_ENV) -v $(WP_HTML):/var/www/html \
		-v $(CURDIR)/dist/check/peerdby:/var/www/html/wp-content/plugins/peerdby:ro $(CLI_IMAGE) \
		wp plugin check peerdby $(CHECK_ALL) --format=csv > dist/plugin-check.csv; status=$$?; cat dist/plugin-check.csv; \
		[ $$status -eq 0 ] || exit $$status; \
		! grep -q ',ERROR,' dist/plugin-check.csv || { echo "Plugin Check : erreur dans l'archive" >&2; exit 1; }

zip: ## Archive installable dans dist/
	python3 tools/build-zip.py

changelog: ## Aperçu du journal de la prochaine version, d'après les commits depuis le dernier tag
	@$(CLIFF) --unreleased --strip all
	@printf '\nVersion suivante : %s\n' "$$($(CLIFF) --bumped-version 2>/dev/null)"

release: ## Prépare une version et la contrôle, sans commit : make release [VERSION=x.y.z]
	GIT_CLIFF="$(CLIFF)" python3 -I tools/release.py prepare $(VERSION)
	$(MAKE) --no-print-directory vendor lint stan test check-zip
	@echo "Relisez la nouvelle section de CHANGELOG.md (retouches permises), puis : make release-tag"

release-tag: ## Commite la version préparée et pose son tag annoté, sans rien pousser
	python3 -I tools/release.py tag $(if $(TRAILER),--trailer "$(TRAILER)")

badge: ## Copie badge.js du Registry et note sa provenance : make badge REGISTRY=../Registry
	python3 tools/update-badge.py $(REGISTRY)

i18n: ## Régénère le modèle de traduction et met à jour le français (.po), à importer sur translate.wordpress.org
	$(RUN) --user 0 -v $(CURDIR):/app -w /app --entrypoint sh $(CLI_IMAGE) -c \
		'wp i18n make-pot . languages/peerdby.pot --domain=peerdby --allow-root \
			--exclude=vendor,tests,tools,dist,assets/badge.js,.spec-workflow \
		&& wp i18n update-po languages/peerdby.pot languages --allow-root'
