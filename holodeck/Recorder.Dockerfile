FROM php:8-cli

RUN docker-php-ext-install pdo_mysql

WORKDIR /probe
USER 65534:65534
CMD ["false"]
