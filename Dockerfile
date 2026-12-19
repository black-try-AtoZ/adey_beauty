FROM php:8.3-apache

ENV APP_ENV=production

RUN apt-get update && apt-get install -y \
    ca-certificates \
    libcurl4-openssl-dev \
    && docker-php-ext-install pdo_mysql curl \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

RUN sed -i 's/Listen 80/Listen __PORT__/' /etc/apache2/ports.conf

COPY docker/000-default.conf /etc/apache2/sites-available/000-default.conf
COPY docker/entrypoint.sh /usr/local/bin/docker-entrypoint
RUN chmod +x /usr/local/bin/docker-entrypoint

COPY . /var/www/html/

RUN chown -R www-data:www-data /var/www/html

EXPOSE 10000

ENTRYPOINT ["/usr/local/bin/docker-entrypoint"]
CMD ["apache2-foreground"]
