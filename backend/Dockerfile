FROM php:8.2-apache

RUN docker-php-ext-install mysqli pdo pdo_mysql

RUN apt-get update && apt-get install -y bash netcat-openbsd && rm -rf /var/lib/apt/lists/*


RUN a2enmod rewrite


COPY apache-config.conf /etc/apache2/sites-available/000-default.conf

COPY wait-for-it.sh /usr/bin/wait-for-it

RUN chmod +x /usr/bin/wait-for-it

COPY . /var/www/html/

EXPOSE 80

