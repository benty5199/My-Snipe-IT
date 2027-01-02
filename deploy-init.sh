#!/usr/bin/env bash
#
# Snipe-IT 企业定制版 —— 一键初始化脚本
#
# 对应《安装部署指南》2.5 ~ 2.9（第三步~第七步），执行完不启动容器：
#   1. 生成宿主 .env      —— 自动探测本机 IP 拼出 APP_URL、openssl 生成 APP_KEY
#   2. 生成 app/.env      —— 从 app/.env.example 派生并填入关键项
#   3. 放置 compose 文件  —— app/docker-compose.prod.yml 复制到项目根目录
#   4. 创建 data/ 并矫正权限（UID/GID 10000，权限 775）
#   5. 构建应用镜像       —— docker compose build app
#   6. 逐项校验以上产物
#
# 用法：
#   bash deploy-init.sh                     # 全部默认
#   bash deploy-init.sh --port 8088         # 改宿主端口（默认 8088）
#   bash deploy-init.sh --url http://192.168.1.10:8080
#   bash deploy-init.sh --db-password 强密码
#   bash deploy-init.sh --skip-build        # 只做准备与权限，不构建镜像
#   bash deploy-init.sh --force             # 覆盖已存在的 .env（自动备份）
#   bash deploy-init.sh --help
#
set -euo pipefail

#========================= 参数默认值 =========================
if [ -z "${INSTALL_DIR:-}" ]; then
    _candidate="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." 2>/dev/null && pwd || echo '')"
    if [ -n "$_candidate" ] && [ -d "$_candidate/app" ]; then
        INSTALL_DIR="$_candidate"
    else
        INSTALL_DIR="/vol1/docker/Snipe-IT"
    fi
    unset _candidate
fi

APP_PORT="${APP_PORT:-8088}"
APP_URL="${APP_URL:-}"
APP_TIMEZONE="${APP_TIMEZONE:-Asia/Shanghai}"
APP_IMAGE="${APP_IMAGE:-my-snipe-it}"
APP_VERSION="${APP_VERSION:-latest}"
MYSQL_DATABASE="${MYSQL_DATABASE:-snipeit}"
MYSQL_USER="${MYSQL_USER:-snipeit}"
MYSQL_PASSWORD="${MYSQL_PASSWORD:-snipeit}"
MYSQL_ROOT_PASSWORD="${MYSQL_ROOT_PASSWORD:-snipeit}"
APP_KEY="${APP_KEY:-}"
SKIP_BUILD="${SKIP_BUILD:-0}"
FORCE="${FORCE:-0}"

#========================= 输出函数 =========================
info() { printf '\033[36m[信息]\033[0m %s\n' "$*"; }
ok()   { printf '\033[32m[完成]\033[0m %s\n' "$*"; }
warn() { printf '\033[33m[注意]\033[0m %s\n' "$*"; }
die()  { printf '\033[31m[失败]\033[0m %s\n' "$*" >&2; exit 1; }

usage() {
    sed -n '2,21p' "${BASH_SOURCE[0]}" | sed 's/^# \{0,1\}//'
}

#========================= 工具函数 =========================

# 探测本机内网地址（优先默认路由的出口地址，排除回环/容器网段）
detect_ip() {
    local ip=""
    if command -v ip >/dev/null 2>&1; then
        ip="$(ip route get 1.1.1.1 2>/dev/null |
            awk '{for(i=1;i<=NF;i++) if($i=="src"){print $(i+1); exit}}')" || true
    fi
    if [ -z "$ip" ] && command -v hostname >/dev/null 2>&1; then
        ip="$(hostname -I 2>/dev/null | tr ' ' '\n' |
            grep -vE '^(127\.|172\.1[7-9]\.|172\.2[0-9]\.|172\.3[0-1]\.|169\.254\.)' |
            head -n1)" || true
    fi
    printf '%s' "$ip"
}

# 生成 Laravel 应用密钥（32 字节 → base64，带 base64: 前缀）
gen_app_key() {
    command -v openssl >/dev/null 2>&1 || die "缺少 openssl，无法生成 APP_KEY"
    printf 'base64:%s' "$(openssl rand -base64 32 | tr -d '\n')"
}

# 幂等写入 key=value：存在则替换该行，不存在则追加
set_kv() {
    local file="$1" key="$2" value="$3" escaped
    escaped="$(printf '%s' "$value" | sed -e 's/[&|]/\\&/g')"
    if grep -qE "^[[:space:]]*${key}=" "$file" 2>/dev/null; then
        sed -i "s|^[[:space:]]*${key}=.*|${key}=${escaped}|" "$file"
    else
        printf '%s=%s\n' "$key" "$value" >> "$file"
    fi
}

#========================= 各步骤 =========================

# 第一步（对应文档第三步）：宿主 .env，供 compose 读取
write_host_env() {
    local f="$INSTALL_DIR/.env"
    if [ -f "$f" ] && [ "$FORCE" != "1" ]; then
        warn "已存在 $f，保持不动（需重建请加 --force，脚本会先备份）"
        return 0
    fi
    if [ -f "$f" ]; then
        cp -a "$f" "$f.bak.$(date +%Y%m%d%H%M%S)"
        info "旧 .env 已备份为 .env.bak.<时间戳>"
    fi

    cat > "$f" <<EOF
# Snipe-IT 企业定制版 —— 由 deploy-init.sh 生成于 $(date '+%Y-%m-%d %H:%M:%S')
# 本文件含密钥，切勿提交 Git、切勿随镜像分发

APP_PORT=${APP_PORT}
APP_URL=${APP_URL}
APP_TIMEZONE=${APP_TIMEZONE}
SEARCH_BACKEND=mysql

APP_IMAGE=${APP_IMAGE}
APP_VERSION=${APP_VERSION}

# 应用密钥：迁移已有数据时必须沿用原值，更换后加密字段将无法解密
APP_KEY=${APP_KEY}

MYSQL_DATABASE=${MYSQL_DATABASE}
MYSQL_USER=${MYSQL_USER}
MYSQL_PASSWORD=${MYSQL_PASSWORD}
MYSQL_ROOT_PASSWORD=${MYSQL_ROOT_PASSWORD}
MYSQL_PORT_3306_TCP_ADDR=db
MYSQL_PORT_3306_TCP_PORT=3306
EOF
    chmod 600 "$f"
    ok "已生成宿主 .env"
}

# 第二步（对应文档第四步）：app/.env，Laravel 读取的应用配置
write_app_env() {
    local src="$INSTALL_DIR/app/.env.example"
    local dst="$INSTALL_DIR/app/.env"

    if [ -f "$dst" ] && [ "$FORCE" != "1" ]; then
        warn "已存在 app/.env，保持不动（需重建请加 --force）"
        return 0
    fi
    if [ -f "$dst" ]; then
        cp -a "$dst" "$dst.bak.$(date +%Y%m%d%H%M%S)"
        info "旧 app/.env 已备份"
    fi

    if [ -f "$src" ]; then
        cp -a "$src" "$dst"
    else
        warn "未找到 app/.env.example，改为写入最小配置"
        : > "$dst"
    fi

    set_kv "$dst" APP_ENV production
    set_kv "$dst" APP_DEBUG false
    set_kv "$dst" APP_URL "$APP_URL"
    set_kv "$dst" APP_TIMEZONE "$APP_TIMEZONE"
    set_kv "$dst" DB_CONNECTION mysql
    set_kv "$dst" DB_HOST '${MYSQL_PORT_3306_TCP_ADDR}'
    set_kv "$dst" DB_PORT '${MYSQL_PORT_3306_TCP_PORT}'
    set_kv "$dst" DB_DATABASE '${MYSQL_DATABASE}'
    set_kv "$dst" DB_USERNAME '${MYSQL_USER}'
    set_kv "$dst" DB_PASSWORD '${MYSQL_PASSWORD}'
    # 真实密钥由 compose 环境变量注入，这里留空
    set_kv "$dst" APP_KEY ''
    set_kv "$dst" MAIL_MAILER log
    set_kv "$dst" ALLOW_BACKUP_DELETE false
    # 不把 .env 打进备份包：它含 APP_KEY 与密码，且容器用户读不到 600 文件时
    # 会让网页端「生成备份」失败（ZipArchive::close(): Can't open file）
    set_kv "$dst" BACKUP_ENV false
    # 属主交给容器用户（UID 10000）：compose 只读挂载进容器，容器内必须可读。
    # 保持 600，宿主机其他用户依然读不到密钥。
    chown 10000:10000 "$dst" 2>/dev/null || warn "无法修改 app/.env 属主，请确认容器可读取该文件"
    chmod 600 "$dst"
    ok "已生成 app/.env"
}

# 第三步（对应文档第五步）：编排文件放到项目根目录
place_compose() {
    local src="$INSTALL_DIR/app/docker-compose.prod.yml"
    local dst="$INSTALL_DIR/docker-compose.prod.yml"

    [ -f "$src" ] || die "找不到 $src，源码目录不完整（见文档 2.4）"
    if [ -f "$dst" ] && [ "$FORCE" != "1" ]; then
        warn "已存在 docker-compose.prod.yml，保持不动"
        return 0
    fi
    cp -a "$src" "$dst"
    ok "已放置 docker-compose.prod.yml"
}

# 第四步（对应文档第七步）：数据目录与权限
fix_permissions() {
    local d="$INSTALL_DIR/data"
    mkdir -p "$d/storage" "$d/logs" "$d/mysql"

    if [ "$(id -u)" != "0" ]; then
        warn "当前用户非 root，chown 可能失败；建议用 root 或 sudo 执行"
    fi
    if chown -R 10000:10000 "$d" 2>/dev/null; then
        chmod -R 775 "$d"
        ok "已矫正 data/ 属主 10000:10000、权限 775"
    else
        warn "chown 失败，请用 root 重新执行本脚本（容器内以 UID 10000 运行）"
    fi
}

# 第五步（对应文档第六步）：构建应用镜像
build_image() {
    if [ "$SKIP_BUILD" = "1" ]; then
        warn "已跳过镜像构建（--skip-build）"
        return 0
    fi
    command -v docker >/dev/null 2>&1 || die "未找到 docker 命令"
    docker compose version >/dev/null 2>&1 || die "未找到 docker compose（需要 v2 子命令）"

    info "开始构建 ${APP_IMAGE}:${APP_VERSION}，首次会拉基础层并 apt 安装，耗时取决于网速……"
    ( cd "$INSTALL_DIR" && docker compose -f docker-compose.prod.yml build app )
    ok "镜像构建完成：${APP_IMAGE}:${APP_VERSION}"
}

# 校验：逐项检查上面各步产物
verify() {
    local fail=0 key b64 owner

    info "开始校验……"

    for f in "$INSTALL_DIR/.env" "$INSTALL_DIR/app/.env" "$INSTALL_DIR/docker-compose.prod.yml"; do
        if [ -f "$f" ]; then
            ok "文件存在：$f"
        else
            warn "文件缺失：$f"; fail=1
        fi
    done

    key="$(grep -E '^APP_KEY=' "$INSTALL_DIR/.env" 2>/dev/null | head -n1 | cut -d= -f2- || true)"
    case "$key" in
        base64:*)
            b64="${key#base64:}"
            if [ "${#b64}" -ge 40 ]; then
                ok "APP_KEY 格式正常（base64 长度 ${#b64}）"
            else
                warn "APP_KEY 长度异常：${#b64}，可能是未生成"; fail=1
            fi
            ;;
        "")
            warn "宿主 .env 的 APP_KEY 为空"; fail=1
            ;;
        *)
            warn "APP_KEY 缺少 base64: 前缀"; fail=1
            ;;
    esac

    if command -v docker >/dev/null 2>&1; then
        if [ -f "$INSTALL_DIR/docker-compose.prod.yml" ]; then
            if ( cd "$INSTALL_DIR" && docker compose -f docker-compose.prod.yml config -q ) 2>/dev/null; then
                ok "docker-compose.prod.yml 解析通过"
            else
                warn "docker-compose.prod.yml 解析失败，请执行：cd $INSTALL_DIR && docker compose -f docker-compose.prod.yml config"
                fail=1
            fi
        fi

        if [ "$SKIP_BUILD" != "1" ]; then
            if docker image inspect "${APP_IMAGE}:${APP_VERSION}" >/dev/null 2>&1; then
                ok "镜像已就绪：${APP_IMAGE}:${APP_VERSION}"
            else
                warn "镜像不存在：${APP_IMAGE}:${APP_VERSION}"; fail=1
            fi
        fi
    else
        warn "本机未安装 docker，跳过 compose 解析与镜像校验"
    fi

    owner="$(stat -c '%u:%g' "$INSTALL_DIR/data/storage" 2>/dev/null || echo '未知')"
    if [ "$owner" = "10000:10000" ]; then
        ok "data/storage 属主 10000:10000"
    elif [ "$(id -u)" != "0" ]; then
        warn "非 root 无法矫正属主，当前为 $owner；请用 root 重跑以修正"
    else
        warn "data/storage 属主为 $owner，应为 10000:10000"; fail=1
    fi

    return "$fail"
}

summary() {
    cat <<EOF

========================================
 初始化完成
========================================
 安装目录 : ${INSTALL_DIR}
 访问地址 : ${APP_URL}
 应用镜像 : ${APP_IMAGE}:${APP_VERSION}
 数据库   : ${MYSQL_DATABASE}（用户 ${MYSQL_USER}，口令见 .env）

 下一步（第八步：启动容器）
   cd ${INSTALL_DIR}
   docker compose -f docker-compose.prod.yml up -d
   docker compose -f docker-compose.prod.yml logs -f app | head -40

 安全提醒
   - 默认口令 snipeit 仅适合内网测试，公网部署务必改用强口令
   - .env 含密钥，切勿提交 Git 或随镜像分发
   - 迁移已有数据时必须沿用原 APP_KEY，否则加密字段无法解密
EOF
}

#========================= 主流程 =========================
main() {
    local val
    while [ $# -gt 0 ]; do
        case "$1" in
            --install-dir)   val="${2:-}"; [ -n "$val" ] || die "--install-dir 需要目录路径"; INSTALL_DIR="$val"; shift 2 ;;
            --port)          val="${2:-}"; [ -n "$val" ] || die "--port 需要端口号"; APP_PORT="$val"; shift 2 ;;
            --url)           val="${2:-}"; [ -n "$val" ] || die "--url 需要完整地址"; APP_URL="$val"; shift 2 ;;
            --db-password)   val="${2:-}"; [ -n "$val" ] || die "--db-password 需要密码"; MYSQL_PASSWORD="$val"; MYSQL_ROOT_PASSWORD="$val"; shift 2 ;;
            --root-password) val="${2:-}"; [ -n "$val" ] || die "--root-password 需要密码"; MYSQL_ROOT_PASSWORD="$val"; shift 2 ;;
            --timezone)      val="${2:-}"; [ -n "$val" ] || die "--timezone 需要值"; APP_TIMEZONE="$val"; shift 2 ;;
            --skip-build)    SKIP_BUILD=1; shift ;;
            --force)         FORCE=1; shift ;;
            -h|--help)       usage; exit 0 ;;
            *)               die "未知参数：$1（用 --help 查看用法）" ;;
        esac
    done

    info "安装目录：$INSTALL_DIR"
    [ -d "$INSTALL_DIR" ] || die "安装目录不存在，请先创建：$INSTALL_DIR"
    [ -d "$INSTALL_DIR/app" ] || die "未找到源码目录 $INSTALL_DIR/app，请先按文档 2.4 拉取源码"

    if [ -z "$APP_URL" ]; then
        val="$(detect_ip)"
        if [ -n "$val" ]; then
            APP_URL="http://${val}:${APP_PORT}"
            ok "自动探测到本机地址：${val}"
        else
            APP_URL="http://127.0.0.1:${APP_PORT}"
            warn "未能探测到本机 IP，暂用 ${APP_URL}；对外访问请用 --url 指定"
        fi
    fi

    if [ -z "$APP_KEY" ]; then
        # --force 覆盖配置时，沿用旧的 APP_KEY，避免已加密数据（LDAP 密码、
        # 加密自定义字段等）无法解密
        if [ "$FORCE" = "1" ] && [ -f "$INSTALL_DIR/.env" ]; then
            val="$(grep -E '^APP_KEY=' "$INSTALL_DIR/.env" 2>/dev/null | head -n1 | cut -d= -f2- || true)"
            if [ -n "$val" ]; then
                APP_KEY="$val"
                ok "沿用已有 APP_KEY（避免加密数据失效）"
            fi
        fi
    fi

    if [ -z "$APP_KEY" ]; then
        APP_KEY="$(gen_app_key)"
        ok "已自动生成 APP_KEY"
    fi

    write_host_env
    write_app_env
    place_compose
    fix_permissions
    build_image

    if verify; then
        ok "全部校验通过"
    else
        warn "存在未通过项，请按上方提示处理后重跑本脚本（已生成的 .env 不会被覆盖）"
    fi

    summary
}

main "$@"
