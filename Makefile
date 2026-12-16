# SPDX-License-Identifier: AGPL-3.0-or-later

.PHONY: all install build test lint audit check clean distclean

all: build

install:
	composer install --prefer-dist --no-interaction
	npm ci

build:
	npm run build

test:
	composer test:unit
	npm run test

lint:
	composer lint
	composer cs:check
	npm run lint

audit:
	composer audit
	npm audit

check: lint test audit build

clean:
	rm -rf coverage
	rm -rf .phpunit.cache
	rm -f .php-cs-fixer.cache

distclean: clean
	rm -rf vendor
	rm -rf node_modules
