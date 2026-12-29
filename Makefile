SHELL := /bin/sh
VERSION ?= 1.0.1
PUBLISH_DIR ?= /var/www/admixcentral/public/pfsense-repo
DIST_DIR := dist

.PHONY: all lint test build publish clean

all: lint test build

lint:
	@echo "==> Verificando sintaxe PHP..."
	@find template-module modules tests -type f -name '*.php' -o -name '*.inc' | sort | while read f; do \
		php -l "$$f" >/dev/null || exit 1; \
	done
	@echo "==> Verificando sintaxe shell e Python..."
	@for s in scripts/*.sh; do \
		sh -n "$$s" || exit 1; \
	done
	@python3 -m py_compile scripts/build_freebsd_pkg.py || exit 1
	@echo "==> Sintaxe OK."

test:
	@echo "==> Executando suite de verificação..."
	@php tests/verify_modules.php

build:
	@echo "==> Empacotando módulos v$(VERSION)..."
	@VERSION="$(VERSION)" PUBLISH_DIR="$(PUBLISH_DIR)" sh scripts/build-packages.sh --skip-publish

publish:
	@echo "==> Empacotando e publicando em $(PUBLISH_DIR)..."
	@VERSION="$(VERSION)" PUBLISH_DIR="$(PUBLISH_DIR)" sh scripts/build-packages.sh

clean:
	@rm -rf "$(DIST_DIR)"
	@echo "==> Diretório $(DIST_DIR) removido."
