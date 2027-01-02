FROM ubuntu:24.04
LABEL maintainer="Brady Wetherington <bwetherington@grokability.com>"

# No need to add `apt-get clean` here, reference:
# - https://github.com/grokability/snipe-it/pull/9201
# - https://docs.docker.com/develop/develop-images/dockerfile_best-practices/#apt-get

# 国内网络优化：Ubuntu 官方源在国内极慢，先切到中科大镜像再 apt
# 实测（2027-01，同一线路）：aliyun 90KB/s、清华 22KB/s、中科大 2.3MB/s、华为云 2.0MB/s
# 因此这里用中科大；若所在网络表现不同，可换成 mirrors.huaweicloud.com/ubuntu
# 注意必须用 http：基础镜像里还没有 ca-certificates（它本身就在下面要装的包里），
# 用 https 会报 "Certificate verification failed ... issuer is unknown"，导致全部包索引拉不到。
# 24.04 使用 deb822 格式的 ubuntu.sources，同时兼容旧式 sources.list。
RUN sed -i 's|http://archive.ubuntu.com/ubuntu|http://mirrors.ustc.edu.cn/ubuntu|g; \
            s|http://security.ubuntu.com/ubuntu|http://mirrors.ustc.edu.cn/ubuntu|g' \
            /etc/apt/sources.list.d/ubuntu.sources /etc/apt/sources.list 2>/dev/null || true

# 强制 apt 走 IPv4 并限制超时：容器内若 IPv6 不通，apt 会长时间静默等待
# （表现为层卡在 apt-get update 不动、CPU 为 0），这里让它快速失败并重试 IPv4。
RUN printf 'Acquire::ForceIPv4 "true";\nAcquire::http::Timeout "20";\nAcquire::https::Timeout "20";\nAcquire::Retries "3";\n' \
            > /etc/apt/apt.conf.d/99-network

# apt 使用 BuildKit 缓存挂载：
# deb 包与包索引放在构建缓存里，不进镜像层。层缓存失效需要重跑本层时，
# 不必再从网络重新下载一遍（首次约 2~3 分钟，之后同一台机器上只需十几秒）。
RUN --mount=type=cache,target=/var/cache/apt,sharing=locked \
    --mount=type=cache,target=/var/lib/apt,sharing=locked \
    export DEBIAN_FRONTEND=noninteractive; \
    export DEBCONF_NONINTERACTIVE_SEEN=true; \
    echo 'tzdata tzdata/Areas select Etc' | debconf-set-selections; \
    echo 'tzdata tzdata/Zones/Etc select UTC' | debconf-set-selections; \
    apt-get update -qqy \
 && apt-get install -qqy --no-install-recommends \
apt-utils \
apache2 \
apache2-bin \
libapache2-mod-php8.3 \
php8.3-curl \
php8.3-ldap \
php8.3-mysql \
php8.3-gd \
php8.3-xml \
php8.3-mbstring \
php8.3-zip \
php8.3-bcmath \
php8.3-redis \
php-memcached \
patch \
curl \
wget  \
vim \
git \
cron \
mysql-client \
supervisor \
cron \
gcc \
make \
autoconf \
libc-dev \
libldap-common \
pkg-config \
php8.3-dev \
ca-certificates \
unzip \
dnsutils \
&& rm -rf /tmp/* /var/tmp/*


# 已移除上游的 go-pear 安装步骤（原第 50-51 行，需从 github.com 下载 go-pear.phar）
# 原因：1) 项目代码中没有任何地方使用 PEAR，PHP 扩展全部由 apt 的 php8.3-* 提供；
#      2) GitHub 在部分网络下不可达，该 curl 没有超时参数，会让构建永久挂起。
# 备份工具路径兼容：spatie/laravel-backup 的默认 dump_binary_path 是 /usr/local/bin，
# 而 Debian/Ubuntu 的 mysql-client 把 mysqldump 装在 /usr/bin。
# 不补这两个软链，网页端「生成备份」会报
#   sh: 1: /usr/local/bin/mysqldump: not found
RUN ln -sf /usr/bin/mysqldump /usr/local/bin/mysqldump \
 && ln -sf /usr/bin/mysql /usr/local/bin/mysql

RUN phpenmod gd
RUN phpenmod bcmath

RUN sed -i 's/variables_order = .*/variables_order = "EGPCS"/' /etc/php/8.3/apache2/php.ini
RUN sed -i 's/variables_order = .*/variables_order = "EGPCS"/' /etc/php/8.3/cli/php.ini

RUN useradd -m --uid 10000 --gid 50 docker

RUN echo export APACHE_RUN_USER=docker >> /etc/apache2/envvars
RUN echo export APACHE_RUN_GROUP=staff >> /etc/apache2/envvars

COPY docker/000-default.conf /etc/apache2/sites-enabled/000-default.conf

#SSL
RUN mkdir -p /var/lib/snipeit/ssl
#COPY docker/001-default-ssl.conf /etc/apache2/sites-enabled/001-default-ssl.conf
COPY docker/001-default-ssl.conf /etc/apache2/sites-available/001-default-ssl.conf

RUN a2enmod ssl
RUN a2ensite 001-default-ssl.conf

############## DEPENDENCIES via COMPOSER ###################
# 先只拷依赖清单：这一层仅当 composer.json / composer.lock 变化时才失效。
# 日常改业务代码不会让依赖层重跑，避免每次重建都重新下载 200MB+ 依赖。
COPY composer.json composer.lock /var/www/html/
RUN chown -R docker /var/www/html

# 安装 composer：直接取阿里云镜像的 phar，避免拉 composer:latest 镜像
# （国内拉该镜像常卡在个别层，曾出现 849s 无进度的情况）
RUN curl -fsSL --connect-timeout 10 --max-time 180 \
        https://mirrors.aliyun.com/composer/composer.phar -o /usr/bin/composer \
 && chmod +x /usr/bin/composer \
 && composer --version

# Get dependencies（先跳过 scripts 与 autoload：此刻源码尚未 COPY 进来，
# composer.json 的 classmap 引用了 database/，提前生成 autoload 会报
# "Could not scan for classes inside database which does not appear to be a file nor a folder"）
# Composer 走阿里云镜像，避免 packagist 在国内超时
USER docker
RUN composer config -g repos.packagist composer https://mirrors.ustc.edu.cn/composer/ \
 && COMPOSER_CACHE_DIR=/dev/null composer install --no-dev --no-scripts --no-autoloader --working-dir=/var/www/html \
 && rm -rf /var/www/html/vendor/*/*/.git
USER root

############### APPLICATION SOURCE #########################
# 源码层放在依赖层之后：改动源码只会让本层及其后的层重跑
COPY . /var/www/html

RUN a2enmod rewrite

# Apache Limits Defaults
COPY docker/apache-limits.conf /etc/apache2/conf-available/limits.conf
RUN a2enconf limits

COPY docker/column-statistics.cnf /etc/mysql/conf.d/column-statistics.cnf

############ INITIAL APPLICATION SETUP #####################

WORKDIR /var/www/html

#Append to bootstrap file (less brittle than 'patch')
# RUN sed -i 's/return $app;/$env="production";\nreturn $app;/' bootstrap/start.php

#copy all configuration files
# COPY docker/*.php /var/www/html/app/config/production/
COPY docker/docker.env /var/www/html/.env

RUN chown -R docker /var/www/html

RUN \
	rm -r "/var/www/html/storage/private_uploads" && ln -fs "/var/lib/snipeit/data/private_uploads" "/var/www/html/storage/private_uploads" \
      && rm -rf "/var/www/html/public/uploads" && ln -fs "/var/lib/snipeit/data/uploads" "/var/www/html/public/uploads" \
      && rm -r "/var/www/html/storage/app/backups" && ln -fs "/var/lib/snipeit/dumps" "/var/www/html/storage/app/backups" \
      && mkdir -p "/var/lib/snipeit/keys" && ln -fs "/var/lib/snipeit/keys/oauth-private.key" "/var/www/html/storage/oauth-private.key" \
      && ln -fs "/var/lib/snipeit/keys/oauth-public.key" "/var/www/html/storage/oauth-public.key" \
      && ln -fs "/var/lib/snipeit/keys/ldap_client_tls.cert" "/var/www/html/storage/ldap_client_tls.cert" \
      && ln -fs "/var/lib/snipeit/keys/ldap_client_tls.key" "/var/www/html/storage/ldap_client_tls.key" \
      && chown docker "/var/lib/snipeit/keys/" \
      && chown -Rh docker "/var/www/html/storage/" \
      && chmod +x /var/www/html/artisan \
      && echo "Finished setting up application in /var/www/html"

############## 生成 autoload 并执行 composer scripts ##############
# 此时源码与 .env 均已就位，dump-autoload 会触发 post-autoload-dump：
# package:discover 与 livewire 资源发布。纯本地操作，无需联网。
USER docker
RUN composer dump-autoload --no-dev --working-dir=/var/www/html
USER root

############### APPLICATION INSTALL/INIT #################

#RUN php artisan app:install
# too interactive! Try something else

#COPY docker/app_install.exp /tmp/app_install.exp
#RUN chmod +x /tmp/app_install.exp
#RUN /tmp/app_install.exp

############### DATA VOLUME #################

VOLUME ["/var/lib/snipeit"]

##### START SERVER

COPY docker/startup.sh docker/supervisord.conf /
COPY docker/supervisor-exit-event-listener /usr/bin/supervisor-exit-event-listener
RUN chmod +x /startup.sh /usr/bin/supervisor-exit-event-listener

CMD ["/startup.sh"]

EXPOSE 80
EXPOSE 443
