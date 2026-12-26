.PHONY: fix
fix: fix-twig
	./vendor/bin/php-cs-fixer --allow-risky=yes fix
	cd frameworks/drupal && vendor/bin/phpcbf --standard=web/modules/custom/graph/phpcs.xml.dist || [ $$? -eq 1 ]
	cd frameworks/drupal && vendor/bin/phpcbf --standard=web/modules/custom/auditfiles/phpcs.xml.dist || [ $$? -eq 1 ]
	cd frameworks/drupal && vendor/bin/phpcbf --standard=web/modules/custom/reachability/phpcs.xml.dist || [ $$? -eq 1 ]

.PHONY: lint-all
lint-all:
	@status=0; \
	vendor/bin/phpstan analyse --no-progress --memory-limit=1G || status=1; \
	vendor/bin/php-cs-fixer fix --allow-risky=yes --dry-run --diff || status=1; \
	(cd frameworks/drupal && vendor/bin/phpstan analyse --no-progress --memory-limit=2G) || status=1; \
	(cd frameworks/drupal && vendor/bin/phpcs --standard=web/modules/custom/graph/phpcs.xml.dist) || status=1; \
	(cd frameworks/drupal && vendor/bin/phpcs --standard=web/modules/custom/auditfiles/phpcs.xml.dist) || status=1; \
	(cd frameworks/drupal && vendor/bin/phpcs --standard=web/modules/custom/reachability/phpcs.xml.dist) || status=1; \
	(cd frameworks/drupal && vendor/bin/twig-cs-fixer lint --config=web/modules/custom/graph/.twig-cs-fixer.dist.php) || status=1; \
	(cd frameworks/drupal && vendor/bin/twig-cs-fixer lint --config=web/modules/custom/auditfiles/.twig-cs-fixer.dist.php) || status=1; \
	(cd frameworks/drupal && vendor/bin/twig-cs-fixer lint --config=web/modules/custom/reachability/.twig-cs-fixer.dist.php) || status=1; \
	(cd frameworks/drupal && vendor/bin/twigstan) || status=1; \
	exit $$status

.PHONY: fix-twig
fix-twig:
	cd frameworks/drupal && vendor/bin/twig-cs-fixer fix --config=web/modules/custom/graph/.twig-cs-fixer.dist.php
	cd frameworks/drupal && vendor/bin/twig-cs-fixer fix --config=web/modules/custom/auditfiles/.twig-cs-fixer.dist.php
	cd frameworks/drupal && vendor/bin/twig-cs-fixer fix --config=web/modules/custom/reachability/.twig-cs-fixer.dist.php

# Compiles the scripts and stylesheets of the Drupal modules (assets/build.mjs). The compiled files are committed.
.PHONY: assets assets-watch assets-fix assets-check
assets: assets/node_modules
	pnpm --dir assets run build
assets-watch: assets/node_modules
	pnpm --dir assets run watch
# Formats the sources, applies the safe lint fixes, and compiles.
assets-fix: assets/node_modules
	pnpm --dir assets run fix
# Checks the types, the lint rules and the format of the sources, and fails when a compiled file is stale.
assets-check: assets/node_modules
	pnpm --dir assets run check

assets/node_modules: assets/package.json assets/pnpm-lock.yaml
	pnpm --dir assets install --frozen-lockfile
	@touch assets/node_modules

code-coverage-local:
	XDEBUG_MODE=coverage vendor/bin/phpunit --coverage-html coverage-html

test:
	XDEBUG_MODE=off vendor/bin/paratest

test-all:
	docker compose up -d --build --wait
	docker compose exec php docker/test-all.sh

# The frameworks/symfony/ dev app
test-symfony:
	docker compose exec -w /app/frameworks/symfony php sh -c 'composer install --no-interaction --no-progress && vendor/bin/phpunit'

# Rebuilds the frameworks/drupal/ dev site (DDEV) through the UI, then builds the graph.
drupal-build:
	cd frameworks/drupal && ./build.sh

BENCH_NODES ?= 10000
TAG ?= run_$(shell date +%Y%m%d_%H%M%S)
.PHONY: bench
bench:
	-docker compose exec -e BENCH_NODES=$(BENCH_NODES) php vendor/bin/phpbench run --tag=$(TAG) $(ARGS)
	docker compose exec php vendor/bin/phpbench report --ref=$(TAG) --report=graph --report=graph-memory

.PHONY: tally tally-accept
tally:
	docker compose run --rm --no-deps php tally run --output=var/tally $(ARGS)
tally-accept:
	docker compose run --rm --no-deps php tally accept var/tally
