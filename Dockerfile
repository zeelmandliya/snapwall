# Optional: container deploy (e.g. Render). NOTE: free-tier disks are usually
# ephemeral, so photos and the SQLite DB reset on redeploy. See ASSUMPTIONS.md.
FROM php:8.3-apache
RUN apt-get update && apt-get install -y --no-install-recommends libpng-dev libjpeg-dev libwebp-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install gd exif \
    && rm -rf /var/lib/apt/lists/*
RUN printf 'upload_max_filesize=6M\npost_max_size=32M\nmax_file_uploads=10\n' > /usr/local/etc/php/conf.d/uploads.ini
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf
WORKDIR /var/www/html
COPY . /var/www/html
RUN mkdir -p storage/uploads database && chown -R www-data:www-data storage database
EXPOSE 80
