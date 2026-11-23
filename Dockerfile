# 第一階段：使用 Composer 安裝 PHP 套件
FROM composer:2 AS composer-builder
WORKDIR /app
COPY composer.json composer.lock ./
# 忽略環境差異，強制安裝套件 (因為最終執行環境在下一階段)
RUN composer install --no-dev --ignore-platform-reqs --no-scripts --prefer-dist
COPY . .
# 最佳化自動載入
RUN composer dump-autoload --optimize

# 第二階段：最終的 PHP 8.4 執行環境
FROM php:8.4.28-apache
WORKDIR /var/www/html

# 安裝系統必備套件與 PHP 擴充 (包含 MySQL, Redis, GMP, PCNTL 等)，並加裝 supervisor
RUN apt-get update && apt-get install -y \
    libzip-dev \
    unzip \
    git \
    libgmp-dev \
    supervisor \
    && docker-php-ext-install pdo_mysql zip gmp pcntl \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

# 啟用 Apache mod_rewrite
RUN a2enmod rewrite

# 將 Apache 預設的網頁根目錄設定至 Laravel 的 public 資料夾
ENV APACHE_DOCUMENT_ROOT /var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf
RUN sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf

# 將 Composer 階段安裝好的專案檔案全部複製進來
COPY --from=composer-builder /app /var/www/html

# 設定 Laravel 所需的權限
RUN chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache \
    && chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache

# 複製 Supervisor 設定檔
COPY supervisord.conf /etc/supervisor/conf.d/supervisord.conf

EXPOSE 80

# 使用 Supervisor 作為容器啟動的進入點
CMD ["/usr/bin/supervisord", "-c", "/etc/supervisor/conf.d/supervisord.conf"]
