FROM php:8.4-apache@sha256:1811802e779f3f1926156ff8d1b299437cc161cd8272c2db0144bb79273fcff9
ENV TZ=Asia/Taipei
RUN echo 'date.timezone=Asia/Taipei' > /usr/local/etc/php/conf.d/timezone.ini
RUN apt-get update && DEBIAN_FRONTEND=noninteractive apt-get install -y cron libjpeg-dev libpng-dev tzdata && rm -rf /var/lib/apt/lists/*
RUN docker-php-ext-configure gd --with-jpeg && docker-php-ext-install gd
RUN docker-php-ext-install pdo_mysql
RUN a2enmod rewrite
RUN mkdir -p /var/www/html/logs /var/www/html/data /var/www/html/database/sessions /var/www/html/public/storage/generated_images && \
    chmod 777 /var/www/html/logs /var/www/html/data /var/www/html/public/storage/generated_images && \
    chmod 770 /var/www/html/database/sessions
WORKDIR /var/www/html
COPY . /var/www/html/
RUN chown -R www-data:www-data /var/www/html && chmod -R 755 /var/www/html && \
    chmod 777 /var/www/html/logs /var/www/html/data /var/www/html/public/storage/generated_images && \
    chmod 770 /var/www/html/database/sessions
COPY apache.conf /etc/apache2/sites-available/000-default.conf
# 生成的圖片放進 database/（NAS 上掛的具名資料卷），容器重建也不會不見；網址不變，用符號連結接回 public/
RUN rm -rf /var/www/html/public/storage/generated_images && \
    ln -s /var/www/html/database/generated_images /var/www/html/public/storage/generated_images
VOLUME ["/var/www/html/data", "/var/www/html/logs"]

# Setup cron job
RUN echo '0 2 * * * root cd /var/www/html && /usr/local/bin/php /var/www/html/scripts/cleanup_guests.php >> /var/www/html/logs/cron.log 2>&1' > /etc/cron.d/cleanup-guests && \
    chmod 0644 /etc/cron.d/cleanup-guests

CMD ["sh", "-c", "mkdir -p /var/www/html/database/generated_images /var/www/html/database/sessions && chown www-data:www-data /var/www/html/database/generated_images /var/www/html/database/sessions && chmod 770 /var/www/html/database/sessions && printenv | grep -E '^(DB_|APP_|DEBUG)' >> /etc/environment && cron && apache2-foreground"]
