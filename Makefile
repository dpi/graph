fix:
	./vendor/bin/php-cs-fixer --allow-risky=yes fix

.PHONY: lint-all
lint-all:
	@status=0; \
	vendor/bin/phpstan analyse --no-progress --memory-limit=1G || status=1; \
	vendor/bin/php-cs-fixer fix --allow-risky=yes --dry-run --diff || status=1; \
	exit $$status

code-coverage-local:
	XDEBUG_MODE=coverage vendor/bin/phpunit --coverage-html coverage-html

test:
	XDEBUG_MODE=off vendor/bin/paratest

test-all:
	docker compose up -d --build --wait
	docker compose exec php docker/test-all.sh
