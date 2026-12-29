# PHP 8.2: kaynak, resmi php:8.2-cli imajındaki sürüm paketinden; derleme bağımlılıkları Ubuntu arşivinden
FROM php:8.2-cli AS src
FROM ubuntu:22.04
COPY ca.crt /usr/local/share/ca-certificates/ccr-proxy.crt
COPY --from=src /usr/src/php.tar.xz /usr/src/php.tar.xz
ARG HTTPS_PROXY
ENV DEBIAN_FRONTEND=noninteractive
RUN printf 'Acquire::https::Proxy "%s";\nAcquire::http::Proxy "%s";\nAcquire::https::CaInfo "/usr/local/share/ca-certificates/ccr-proxy.crt";\n' "$HTTPS_PROXY" "$HTTPS_PROXY" > /etc/apt/apt.conf.d/90proxy \
 && sed -i 's#http://archive.ubuntu.com#https://archive.ubuntu.com#g; s#http://security.ubuntu.com#https://security.ubuntu.com#g' /etc/apt/sources.list \
 && apt-get update -q \
 && apt-get install -y -q --no-install-recommends ca-certificates build-essential pkg-config xz-utils libxml2-dev libsqlite3-dev libonig-dev libcurl4-openssl-dev libpng-dev libjpeg-dev libwebp-dev libfreetype-dev libzip-dev libicu-dev libssl-dev zlib1g-dev \
 && update-ca-certificates \
 && mkdir -p /usr/src/php && tar -xJf /usr/src/php.tar.xz -C /usr/src/php --strip-components=1 \
 && cd /usr/src/php && ./configure --quiet --disable-cgi --with-openssl --with-zlib --with-curl --enable-mbstring --enable-intl --enable-gd --with-jpeg --with-webp --with-freetype --with-zip --with-pdo-mysql --with-pdo-sqlite --with-sqlite3 --enable-exif --enable-bcmath \
 && make -j"$(nproc)" >/dev/null && make install >/dev/null \
 && cd / && rm -rf /usr/src/php /usr/src/php.tar.xz /var/lib/apt/lists/* /etc/apt/apt.conf.d/90proxy
WORKDIR /app
