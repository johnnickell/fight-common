FROM php:8.5-cli AS docs-php
FROM python:3.13.17-slim@sha256:fe14fd57a4c0361110eaa0c284112b189750bcb43fb04bb5d1ee7b7744027ccf

WORKDIR /app

COPY requirements.txt /tmp/requirements.txt

# The base must already contain fixed OS and pip-vendored trust before retrieval.
RUN python -c 'import ssl; import pip._vendor.certifi as c; assert tuple(map(int, c.__version__.split("."))) >= (2026, 10, 19); assert not any(v == "emSign ECC Root CA - G3" for cert in ssl.create_default_context().get_ca_certs() for rdn in cert["subject"] for k, v in rdn if k == "commonName")' \
    && python -m pip install --no-cache-dir --requirement /tmp/requirements.txt \
    && python -c 'import certifi; assert tuple(map(int, certifi.__version__.split("."))) >= (2026, 10, 19)'

# Both bases use Debian trixie. Keep the official CLI and Debian's YAML code,
# without installing Debian's older interpreter as a YAML package dependency.
COPY --from=docs-php /usr/local/bin/php /usr/local/bin/php
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libargon2-1 libcurl4t64 libonig5 libreadline8t64 libsqlite3-0 libssl3t64 libxml2 zlib1g \
    && cd /tmp \
    && apt-get download php-symfony-yaml php-symfony-deprecation-contracts \
    && dpkg-deb --extract php-symfony-yaml_*.deb / \
    && dpkg-deb --extract php-symfony-deprecation-contracts_*.deb / \
    && rm -rf /var/lib/apt/lists/* php-symfony-*.deb \
    && php -r 'exit(PHP_MAJOR_VERSION === 8 && PHP_MINOR_VERSION === 5 && version_compare(PHP_VERSION, "8.5.14", ">=") && extension_loaded("dom") && extension_loaded("zlib") ? 0 : 1);'
