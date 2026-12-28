#!/usr/bin/env bash
#
# Pterodactyl - "Modern Indigo" installer
#
# One script that installs everything, like pterodactyl-installer.se does, with the design,
# registration, Discord login and staff roles included:
#
#   - a NEW SERVER: web server, PHP, database, Redis, the panel, its services and an SSL certificate,
#   - WINGS, the daemon that runs the game servers,
#   - an EXISTING PANEL: updates it with everything from this repository,
#   - PHPMYADMIN, so a database can be opened from the panel in one click, already signed in,
#   - and the way back: the official panel again, keeping servers, users and every setting.
#
#   bash <(curl -s https://raw.githubusercontent.com/MisterSuki/panel-Pterodactyl-Modern-Indigo/main/install.sh)
#   bash <(curl -s https://raw.githubusercontent.com/MisterSuki/panel-Pterodactyl-Modern-Indigo/main/install.sh) --help
#
# Supported systems for a new install: Ubuntu 22.04 / 24.04 and Debian 11 / 12.
#
set -Eeuo pipefail

# Started by systemd (the "Update now" button), there is no HOME: Composer and Yarn refuse to run without one.
export HOME="${HOME:-/root}"
export COMPOSER_HOME="${COMPOSER_HOME:-$HOME/.config/composer}"

REPO="${THEME_REPO:-MisterSuki/panel-Pterodactyl-Modern-Indigo}"
BRANCH="${THEME_BRANCH:-main}"
PANEL_PATH="${PANEL_PATH:-/var/www/pterodactyl}"
BACKUP_ROOT="${BACKUP_ROOT:-/var/backups/pterodactyl-theme}"
PHP_BIN="${PHP_BIN:-php}"
PHP_VERSION="${PHP_VERSION:-8.3}"
WEB_USER="${WEB_USER:-www-data}"
NGINX_DIR="${NGINX_DIR:-/etc/nginx}"
SYSTEMD_DIR="${SYSTEMD_DIR:-/etc/systemd/system}"
CRON_DIR="${CRON_DIR:-/etc/cron.d}"
OS_RELEASE_FILE="${OS_RELEASE_FILE:-/etc/os-release}"
CREDENTIALS_FILE="${CREDENTIALS_FILE:-/root/pterodactyl-credentials.txt}"
SWAP_FILE="${SWAP_FILE:-/var/tmp/pterodactyl-install.swap}"
MEMINFO_FILE="${MEMINFO_FILE:-/proc/meminfo}"
APT_SOURCES_DIR="${APT_SOURCES_DIR:-/etc/apt/sources.list.d}"
COMPOSER_BIN="${COMPOSER_BIN:-/usr/local/bin/composer}"
WINGS_BIN="${WINGS_BIN:-/usr/local/bin/wings}"
WINGS_DIR="${WINGS_DIR:-/etc/pterodactyl}"
PMA_PATH="${PMA_PATH:-/var/www/phpmyadmin}"
PMA_DOWNLOAD_URL="${PMA_DOWNLOAD_URL:-https://www.phpmyadmin.net/downloads/phpMyAdmin-latest-all-languages.tar.gz}"
DB_NAME="panel"
DB_USER="pterodactyl"

# what to do
DO_PANEL=false
DO_WINGS=false
DO_UPDATE=false
RESTORE=false
UNINSTALL=false
DO_PMA=false
NO_PMA=false
DO_WEB=false
DO_MAIL=false
DO_CONSOLE=false
DO_V2=false
DO_DBHOST=false
DB_TOKEN=""
DB_USER=""
NODE_TOKEN=""
MAIL_TOKEN=""

# answers, asked when missing
FQDN=""
ADMIN_EMAIL=""
ADMIN_USER=""
ADMIN_PASSWORD=""
ADMIN_FIRST=""
ADMIN_LAST=""
TIMEZONE=""
SSL_MODE="auto"
WINGS_PANEL_URL=""
WINGS_TOKEN=""
WINGS_NODE=""

# behaviour
SOURCE=""
STOCK_SOURCE=""
PMA_SOURCE=""
STOCK_VERSION=""
FROM=""
ASSUME_YES=false
DRY_RUN=false
CSS_ONLY=false
SKIP_BUILD=false
SKIP_MIGRATE=false
INSTALL_NODE=false
ENABLE_SETTINGS_UI=false
FORCE=false

RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[0;33m'
BLUE='\033[0;34m'
BOLD='\033[1m'
NC='\033[0m'

step() { echo -e "\n${BOLD}${BLUE}==>${NC}${BOLD} $1${NC}"; }
info() { echo -e " ${BLUE}*${NC} $1"; }
ok() { echo -e " ${GREEN}v${NC} $1"; }
warn() { echo -e " ${YELLOW}!${NC} $1"; }
err() { echo -e " ${RED}x${NC} $1" 1>&2; }
die() { err "$1"; exit 1; }

INSTALL_URL="https://raw.githubusercontent.com/${REPO}/${BRANCH}/install.sh"

usage() {
    cat <<EOF
Pterodactyl "Modern Indigo" installer

Usage: bash install.sh [what to do] [options]

What to do (asked in a menu when you give nothing, and no panel is found):
  --panel               Install the panel on this server (new install)
  --wings               Install Wings, the game server daemon, on this server
  --update              Update an existing panel with everything from this repository
  --restore             Put back the files saved by the last update
  --phpmyadmin          Install phpMyAdmin next to the panel: databases open from the panel, already signed in
  --web                 Install web hosting on this machine of Wings: domains, HTTPS and the images of the websites
  --mail                With --panel-url and --mail-token (admin, page Email): install the mail server on this machine
  --uninstall           Go back to the official panel. Your servers, users and settings are kept
  --to-v2               Move a 1.x panel to Pterodactyl 2.0 with the theme (database saved, 1.x put back on failure)
  --v2-release=X.Y.Z    With --to-v2, the 2.x version to install (default: the newest stable 2.x)

New panel install:
  --fqdn=NAME           Domain (or IP) the panel will be reached at, for example panel.example.com
  --email=ADDRESS       Your email address (Let's Encrypt notices, eggs author)
  --admin-user=NAME     Username of the first administrator (default: admin)
  --admin-password=PW   Password of the first administrator (default: a random one, shown at the end)
  --admin-first-name=N  First name of the administrator (default: Admin)
  --admin-last-name=N   Last name of the administrator (default: User)
  --timezone=ZONE       Panel timezone (default: the server's)
  --ssl / --no-ssl      Get a free SSL certificate (default: yes when a domain name is used)
  --no-phpmyadmin       Do not install phpMyAdmin with the panel (it is installed by default)

Wings (optional, to configure it right away):
  --panel-url=URL       Address of your panel
  --wings-token=TOKEN   Application API token of your panel
  --node-id=ID          Number of the node created in your panel

Update:
  --path=DIR            Panel folder (default: /var/www/pterodactyl)
  --css-only            Only install the admin area design
  --skip-migrate        Do not run the database migrations
  --skip-build          Do not compile the dashboard
  --enable-settings-ui  Set APP_ENVIRONMENT_ONLY=false so settings saved in the admin area apply
  --force               Update even if the panel version differs from the one this theme was made for
  --from=DIR            With --restore, use this backup folder instead of the last one

Uninstall:
  --stock-version=X.Y.Z Official panel version to put back (default: the version of your panel)
  --stock-source=DIR|FILE  Use a local folder or panel.tar.gz of the official panel instead of downloading it

phpMyAdmin:
  --pma-source=DIR|FILE Use a local folder or .tar.gz of phpMyAdmin instead of downloading the latest one

Everywhere:
  -y, --yes             Do not ask questions, use the given options and the defaults
  --dry-run             Check everything and show the plan, change nothing
  --install-node        Install Node.js 22 and Yarn when missing (a new install does it anyway)
  --branch=NAME         Branch of the repository to install (default: main)
  --repo=OWNER/NAME     GitHub repository to install from (default: ${REPO})
  --source=DIR|FILE     Use a local folder or .tar.gz instead of downloading from GitHub
  -h, --help            Show this help

Examples:
  bash <(curl -s ${INSTALL_URL})
  bash <(curl -s ${INSTALL_URL}) --panel --fqdn=panel.example.com --email=you@example.com --yes
  bash <(curl -s ${INSTALL_URL}) --wings
  bash <(curl -s ${INSTALL_URL}) --update --yes --install-node
  bash <(curl -s ${INSTALL_URL}) --phpmyadmin
  bash <(curl -s ${INSTALL_URL}) --console      (only the console relay of the VPS of Proxmox)
  bash <(curl -s ${INSTALL_URL}) --uninstall
  bash <(curl -s ${INSTALL_URL}) --to-v2      (move the panel to Pterodactyl 2.0, with the theme)
EOF
}

for arg in "$@"; do
    case "$arg" in
        --panel) DO_PANEL=true ;;
        --wings) DO_WINGS=true ;;
        --update) DO_UPDATE=true ;;
        --restore) RESTORE=true ;;
        --uninstall) UNINSTALL=true ;;
        --phpmyadmin) DO_PMA=true ;;
        --web) DO_WEB=true ;;
        --mail) DO_MAIL=true ;;
        --console) DO_CONSOLE=true ;;
        --database-host) DO_DBHOST=true ;;
        --db-token=*) DB_TOKEN="${arg#*=}" ;;
        --db-user=*) DB_USER="${arg#*=}" ;;
        --node-token=*) NODE_TOKEN="${arg#*=}" ;;
        --to-v2) DO_V2=true ;;
        --v2-release=*) V2_RELEASE="${arg#*=}" ;;
        --mail-token=*) MAIL_TOKEN="${arg#*=}" ;;
        --no-phpmyadmin) NO_PMA=true ;;
        --pma-source=*) PMA_SOURCE="${arg#*=}" ;;
        --stock-version=*) STOCK_VERSION="${arg#*=}" ;;
        --stock-source=*) STOCK_SOURCE="${arg#*=}" ;;
        --fqdn=*) FQDN="${arg#*=}" ;;
        --email=*) ADMIN_EMAIL="${arg#*=}" ;;
        --admin-user=*) ADMIN_USER="${arg#*=}" ;;
        --admin-password=*) ADMIN_PASSWORD="${arg#*=}" ;;
        --admin-first-name=*) ADMIN_FIRST="${arg#*=}" ;;
        --admin-last-name=*) ADMIN_LAST="${arg#*=}" ;;
        --timezone=*) TIMEZONE="${arg#*=}" ;;
        --ssl) SSL_MODE="yes" ;;
        --no-ssl) SSL_MODE="no" ;;
        --panel-url=*) WINGS_PANEL_URL="${arg#*=}" ;;
        --wings-token=*) WINGS_TOKEN="${arg#*=}" ;;
        --node-id=*) WINGS_NODE="${arg#*=}" ;;
        --path=*) PANEL_PATH="${arg#*=}" ;;
        --branch=*) BRANCH="${arg#*=}" ;;
        --repo=*) REPO="${arg#*=}" ;;
        --source=*) SOURCE="${arg#*=}" ;;
        --from=*) FROM="${arg#*=}" ;;
        -y | --yes) ASSUME_YES=true ;;
        --dry-run) DRY_RUN=true ;;
        --css-only) CSS_ONLY=true ;;
        --skip-migrate) SKIP_MIGRATE=true ;;
        --skip-build) SKIP_BUILD=true ;;
        --install-node) INSTALL_NODE=true ;;
        --enable-settings-ui) ENABLE_SETTINGS_UI=true ;;
        --force) FORCE=true ;;
        -h | --help)
            usage
            exit 0
            ;;
        *)
            err "Unknown option: $arg"
            usage
            exit 1
            ;;
    esac
done

if [[ "$CSS_ONLY" == true ]]; then
    SKIP_MIGRATE=true
    SKIP_BUILD=true
fi

TMP=""
DOWN=false
OWNER=""
TS="$(date +%Y%m%d%H%M%S)"
BACKUP_DIR=""
TEMP_SWAP=false
INSTALLING=false
RESUMING=false
INSTALLING_PANEL=false

artisan() {
    local status=0
    (cd "$PANEL_PATH" && "$PHP_BIN" artisan "$@") || status=$?
    # This script runs as root: a log file a command creates would belong to root, and the panel (the web user) could no
    # longer write its log. Laravel then answers "An unexpected error was encountered" where it meant to show an error.
    if [[ -n "${OWNER:-}" && -d "$PANEL_PATH/storage/logs" ]]; then
        chown -R "$OWNER" "$PANEL_PATH/storage/logs" 2>/dev/null || true
        [[ -d "$PANEL_PATH/public/assets/extensions" ]] && chown -R "$OWNER" "$PANEL_PATH/public/assets/extensions" 2>/dev/null || true
    fi
    return "$status"
}

# PHP keeps the compiled files in memory (OPcache) and Laravel keeps its routes in a cache file. After the files are
# replaced, the caches are emptied and PHP-FPM is reloaded, so no page keeps running on the old code: without that, the
# new dashboard can meet an old server that does not know its new routes.
refresh_php() {
    local cmd unit reloaded=false
    for cmd in optimize:clear route:clear view:clear config:clear cache:clear; do
        artisan "$cmd" >/dev/null 2>&1 || true
    done
    if command -v systemctl >/dev/null 2>&1; then
        for unit in $(systemctl list-units --type=service --no-legend 'php*-fpm*' 2>/dev/null | awk '{print $1}'); do
            if systemctl reload "$unit" >/dev/null 2>&1 || systemctl restart "$unit" >/dev/null 2>&1; then
                reloaded=true
            fi
        done
    fi
    if [[ "$reloaded" == true ]]; then
        ok "PHP-FPM reloaded"
    else
        warn "Could not reload PHP-FPM. If the panel looks half updated, run: systemctl restart php*-fpm"
    fi
}

cleanup() {
    local code=$?
    if [[ "$DOWN" == true ]]; then
        artisan up >/dev/null 2>&1 || true
        DOWN=false
    fi
    if [[ "$TEMP_SWAP" == true ]]; then
        swapoff "$SWAP_FILE" >/dev/null 2>&1 || true
        rm -f "$SWAP_FILE"
    fi
    if [[ -n "$TMP" && -d "$TMP" ]]; then
        rm -rf "$TMP"
    fi
    exit "$code"
}
trap cleanup EXIT

ask() {
    if [[ "$ASSUME_YES" == true ]]; then
        return 0
    fi
    local answer
    printf ' %b?%b %s [y/N] ' "$YELLOW" "$NC" "$1"
    read -r answer || return 1
    [[ "$answer" =~ ^[Yy]([Ee][Ss])?$ ]]
}

# prompt VARIABLE "Question" [default] [secret]
# Keeps a value that was given as an option, asks otherwise, and uses the default with --yes.
prompt() {
    local name="$1" question="$2" default="${3:-}" secret="${4:-}" value=""
    if [[ -n "${!name:-}" ]]; then
        return 0
    fi
    if [[ "$ASSUME_YES" == true ]]; then
        printf -v "$name" '%s' "$default"
        return 0
    fi
    if [[ -n "$default" ]]; then
        printf ' %b?%b %s [%s]: ' "$YELLOW" "$NC" "$question" "$default"
    else
        printf ' %b?%b %s: ' "$YELLOW" "$NC" "$question"
    fi
    if [[ "$secret" == "secret" ]]; then
        read -r -s value || true
        echo
    else
        read -r value || true
    fi
    printf -v "$name" '%s' "${value:-$default}"
}

banner() {
    echo ""
    echo -e "${BOLD}${BLUE}==================================================${NC}"
    echo -e "${BOLD}${BLUE}   Pterodactyl - Modern Indigo installer${NC}"
    echo -e "${BOLD}${BLUE}==================================================${NC}"
}

random_string() {
    # Letters and digits only, so the value is safe in SQL, .env files and shells.
    local length="${1:-32}" value=""
    while [[ "${#value}" -lt "$length" ]]; do
        value+="$(openssl rand -base64 48 | tr -dc 'A-Za-z0-9')"
    done
    echo "${value:0:$length}"
}

panel_version() {
    sed -n "s/.*'version' => '\([^']*\)'.*/\1/p" "$1" | head -n1
}

panel_exists() {
    [[ -f "$PANEL_PATH/artisan" && -f "$PANEL_PATH/config/app.php" ]]
}

require_root() {
    if [[ "$(id -u)" -ne 0 ]]; then
        die "This installer must run as root. Use: sudo -i, then run the command again."
    fi
}

# ---------------------------------------------------------------------------------------------
# Getting the repository files (shared by the new install and the update)
# ---------------------------------------------------------------------------------------------
fetch_source() {
    TMP="$(mktemp -d)"
    SRC="$TMP/src"
    SRC_SHA=""
    mkdir -p "$SRC"

    if [[ -n "$SOURCE" ]]; then
        if [[ -d "$SOURCE" ]]; then
            SRC="$(cd "$SOURCE" && pwd)"
            info "Using the local folder $SRC"
        elif [[ -f "$SOURCE" ]]; then
            tar -xzf "$SOURCE" -C "$SRC" --strip-components=1 || die "Could not read $SOURCE."
            info "Using the local archive $SOURCE"
        else
            die "$SOURCE does not exist."
        fi
    else
        command -v curl >/dev/null 2>&1 || die "curl is required."
        local url="https://codeload.github.com/${REPO}/tar.gz/refs/heads/${BRANCH}"
        info "Downloading ${REPO} (${BRANCH})"
        if ! curl -fsSL --retry 3 "$url" -o "$TMP/theme.tar.gz"; then
            err "Could not download $url"
            die "Check the repository name and branch, and that the repository is public."
        fi
        tar -xzf "$TMP/theme.tar.gz" -C "$SRC" --strip-components=1 || die "The downloaded archive is not valid."
        # The commit these files come from, so the panel can tell when GitHub is ahead. Not fatal if the API is unreachable.
        SRC_SHA="$(curl -fsSL --retry 2 -H 'Accept: application/vnd.github+json' \
            "https://api.github.com/repos/${REPO}/commits/${BRANCH}" 2>/dev/null \
            | grep -m1 '"sha"' | sed -E 's/.*"sha"[[:space:]]*:[[:space:]]*"([0-9a-f]+)".*/\1/' || true)"
    fi
}

# Writes when the theme was installed and, when known, the commit it came from. The admin overview reads it to show
# "an update is available": it is up to date when it was installed after the latest commit on GitHub. Always written
# (even if the commit could not be read), so an update never leaves a stale marker behind.
write_theme_marker() {
    local dir="$PANEL_PATH/storage/app" version=""
    mkdir -p "$dir"
    # The version of the theme, for the "Update" block of the admin overview on 2.0 (digits and dots only).
    [[ -f "$SRC/VERSION" ]] && version="$(head -n1 "$SRC/VERSION" | tr -dc '0-9.')"
    printf '{"version":"%s","sha":"%s","branch":"%s","repo":"%s","at":"%s"}\n' \
        "$version" "${SRC_SHA:-}" "$BRANCH" "$REPO" "$(date -u +%Y-%m-%dT%H:%M:%SZ)" >"$dir/theme-version.json"
    chown "${OWNER:-$WEB_USER:$WEB_USER}" "$dir/theme-version.json" 2>/dev/null || true
}

# ---------------------------------------------------------------------------------------------
# Node.js and Yarn (needed to compile the dashboard)
# ---------------------------------------------------------------------------------------------
# Debian and Ubuntu ship an unrelated program named "yarn" (package cmdtest), so the name alone proves nothing.
yarn_ready() {
    command -v yarn >/dev/null 2>&1 && [[ "$(yarn --version 2>/dev/null | head -n1)" =~ ^1\. ]]
}

node_ready() {
    command -v node >/dev/null 2>&1 && yarn_ready \
        && [[ "$(node -p 'process.versions.node.split(".")[0]' 2>/dev/null || echo 0)" -ge 22 ]]
}

ensure_node() {
    if node_ready; then
        return 0
    fi

    warn "Compiling the dashboard needs Node.js 22 or newer and Yarn, which are missing or too old."
    if command -v apt-get >/dev/null 2>&1; then
        if [[ "$INSTALL_NODE" == true ]] || { [[ "$ASSUME_YES" != true && "$DRY_RUN" != true ]] && ask "Install Node.js 22 and Yarn now (from nodesource.com)?"; }; then
            if [[ "$DRY_RUN" == true ]]; then
                info "Dry run: Node.js and Yarn would be installed here."
                return 0
            fi
            curl -fsSL https://deb.nodesource.com/setup_22.x | bash - || die "Could not add the Node.js repository."
            apt-get install -y nodejs || die "Could not install Node.js."
            # Into /usr/local, so it never collides with the unrelated /usr/bin/yarn of the cmdtest package.
            npm install -g yarn --prefix /usr/local || npm install -g yarn --force || die "Could not install Yarn."
            hash -r
            if ! node_ready; then
                if dpkg -s cmdtest >/dev/null 2>&1; then
                    die "The package cmdtest provides another program named yarn. Run: apt-get remove -y cmdtest, then run this command again."
                fi
                die "Node.js 22 and Yarn 1.x are still not available."
            fi
            ok "Node.js $(node -v) and Yarn $(yarn -v) installed"
            return 0
        fi
    fi

    err "Install Node.js 22+ and Yarn 1.x, then run this command again."
    err "Or add --skip-build and compile later with: cd $PANEL_PATH && yarn install && yarn build:production"
    exit 1
}

# Compiling the dashboard needs a lot of memory. On a small server, borrow some disk as swap.
ensure_swap() {
    local mem_kb=0 swap_kb=0
    mem_kb="$(awk '/^MemTotal:/ {print $2}' "$MEMINFO_FILE" 2>/dev/null || echo 0)"
    swap_kb="$(awk '/^SwapTotal:/ {print $2}' "$MEMINFO_FILE" 2>/dev/null || echo 0)"
    if (((mem_kb + swap_kb) / 1024 >= 3000)); then
        return 0
    fi
    info "Little memory available, adding a temporary 2 GB swap file for the compilation"
    if fallocate -l 2G "$SWAP_FILE" 2>/dev/null && chmod 600 "$SWAP_FILE" && mkswap "$SWAP_FILE" >/dev/null 2>&1 && swapon "$SWAP_FILE" 2>/dev/null; then
        TEMP_SWAP=true
    else
        rm -f "$SWAP_FILE"
        warn "Could not add swap. If the compilation is killed, add memory or swap and run the command again."
    fi
}

# ---------------------------------------------------------------------------------------------
# UPDATE an existing panel
# ---------------------------------------------------------------------------------------------
restore_from() {
    local dir="$1"
    [[ -f "$dir/existing.txt" && -f "$dir/added.txt" ]] || die "$dir is not a backup made by this installer."

    if [[ "$ASSUME_YES" != true ]]; then
        ask "Put back the files saved in $dir? Files added by the install will be removed." || {
            info "Nothing was changed."
            exit 0
        }
    fi

    if artisan down --render="errors::503" --retry=120 >/dev/null 2>&1; then DOWN=true; fi

    local entry
    while IFS= read -r entry; do
        [[ -n "$entry" ]] && rm -rf "${PANEL_PATH:?}/${entry%/}"
    done < <(cat "$dir/added.txt" "$dir/existing.txt")

    if [[ -s "$dir/existing.txt" ]]; then
        tar -xzf "$dir/files.tar.gz" -C "$PANEL_PATH"
    fi

    while IFS= read -r entry; do
        [[ -n "$entry" && -e "$PANEL_PATH/${entry%/}" ]] && chown -R "$OWNER" "$PANEL_PATH/${entry%/}" || true
    done < <(cat "$dir/added.txt" "$dir/existing.txt")

    refresh_php
    ok "Files restored from $dir"
    warn "The database was not changed. The new tables and columns stay in place and are harmless."
    warn "Compile the dashboard again if you restored it: cd $PANEL_PATH && yarn build:production"
}

run_restore() {
    step "Restoring the previous files"
    panel_exists || die "No Pterodactyl panel found in $PANEL_PATH. If it is somewhere else, add --path=/your/panel/folder"
    OWNER="$(stat -c '%U:%G' "$PANEL_PATH/artisan" 2>/dev/null || echo root:root)"

    local target="${FROM:-}"
    if [[ -z "$target" ]]; then
        [[ -f "$BACKUP_ROOT/latest" ]] || die "No backup found in $BACKUP_ROOT."
        target="$(cat "$BACKUP_ROOT/latest")"
    fi
    restore_from "$target"
}

rollback() {
    warn "Putting the previous files back..."
    local entry
    if [[ -s "$BACKUP_DIR/panel-core.tar.gz" ]]; then
        tar -xzf "$BACKUP_DIR/panel-core.tar.gz" -C "$PANEL_PATH" || true
        chown -R "$OWNER" "$PANEL_PATH" 2>/dev/null || true
        warn "Pterodactyl was put back to the version it had before."
    fi
    while IFS= read -r entry; do
        [[ -n "$entry" ]] && rm -rf "${PANEL_PATH:?}/${entry%/}"
    done < <(cat "$BACKUP_DIR/added.txt" "$BACKUP_DIR/existing.txt")
    if [[ -s "$BACKUP_DIR/existing.txt" ]]; then
        tar -xzf "$BACKUP_DIR/files.tar.gz" -C "$PANEL_PATH"
    fi
    while IFS= read -r entry; do
        [[ -n "$entry" && -e "$PANEL_PATH/${entry%/}" ]] && chown -R "$OWNER" "$PANEL_PATH/${entry%/}" || true
    done < <(cat "$BACKUP_DIR/added.txt" "$BACKUP_DIR/existing.txt")
    artisan view:clear >/dev/null 2>&1 || true
}

on_update_error() {
    if [[ "$INSTALLING" == true ]]; then
        INSTALLING=false
        err "Something went wrong (line $1)."
        rollback
        err "The previous files were put back."
    fi
}

# ---------------------------------------------------------------------------------------------
# Pterodactyl itself: when the theme is made for a newer version than the panel, the official release of that version
# is installed first (the steps of the official upgrade guide), then the theme on top of it.
# ---------------------------------------------------------------------------------------------
version_lt() {
    [[ "$1" != "$2" && "$(printf '%s\n%s\n' "$1" "$2" | sort -V | head -n1)" == "$1" ]]
}

upgrade_core() {
    local version="$1"
    local archive="$TMP/panel-${version}.tar.gz"
    local url="https://github.com/pterodactyl/panel/releases/download/v${version}/panel.tar.gz"

    step "Updating Pterodactyl to ${version}"
    info "Downloading the official release ${version}"
    curl -fsSL --retry 3 "$url" -o "$archive" || { err "Could not download $url"; return 1; }
    tar -tzf "$archive" >/dev/null 2>&1 || { err "The downloaded archive is not valid."; return 1; }

    info "Saving the whole panel first (in $BACKUP_DIR/panel-core.tar.gz)"
    tar -czf "$BACKUP_DIR/panel-core.tar.gz" --exclude=./node_modules --exclude=./storage/logs -C "$PANEL_PATH" . \
        || { err "Could not save the panel."; return 1; }

    tar -xzf "$archive" -C "$PANEL_PATH" || { err "Could not unpack the release."; return 1; }
    chmod -R 755 "$PANEL_PATH/storage" "$PANEL_PATH/bootstrap/cache" 2>/dev/null || true

    command -v composer >/dev/null 2>&1 || { err "Composer is needed to update Pterodactyl."; return 1; }
    if ! (cd "$PANEL_PATH" && COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction); then
        err "Installing the PHP dependencies of Pterodactyl ${version} failed."
        return 1
    fi
    chown -R "$OWNER" "$PANEL_PATH" 2>/dev/null || true
    ok "Pterodactyl ${version} installed, the theme goes on top of it now"
}

# ---------------------------------------------------------------------------------------------
# The "Update now" button of the admin area
# ---------------------------------------------------------------------------------------------
# The web server cannot update the panel itself (it needs root). A small systemd service does it: the admin area
# drops the file storage/app/theme-update.request, systemd sees it and starts the service as root, which deletes the
# file and runs this installer with --update --yes. The file is only a signal, its content is never read. Progress and
# log go to /var/lib/pterodactyl-theme-update, which the web server can read but not write.
install_auto_updater() {
    if ! command -v systemctl >/dev/null 2>&1 || [[ ! -d /run/systemd/system ]]; then
        warn "systemd was not found: the \"Update now\" button of the admin area stays off."
        return 0
    fi
    if [[ ! "$REPO" =~ ^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$ || ! "$BRANCH" =~ ^[A-Za-z0-9_./-]+$ || "$PANEL_PATH" == *"'"* ]]; then
        warn "Unusual repository, branch or path: the \"Update now\" button is not installed."
        return 0
    fi

    local state=/var/lib/pterodactyl-theme-update
    local script=/usr/local/sbin/pterodactyl-theme-update
    local tmp_script
    mkdir -p "$state" /usr/local/sbin
    chown root:root "$state"
    chmod 755 "$state"

    tmp_script="$(mktemp)"
    cat >"$tmp_script" <<EOF
#!/bin/bash
# Updates the Pterodactyl theme when the admin area asks for it (button "Update now").
# Started by systemd (pterodactyl-theme-update.path) as root. Written by install.sh: changes here are replaced.
set -u
PANEL_PATH='$PANEL_PATH'
REPO='$REPO'
BRANCH='$BRANCH'
STATE='$state'
export HOME=/root
export COMPOSER_HOME=/root/.config/composer
REQUEST="\$PANEL_PATH/storage/app/theme-update.request"
# Asked by the button "Move to Pterodactyl 2.0" of a 1.x panel.
V2_REQUEST="\$PANEL_PATH/storage/app/theme-upgrade-v2.request"
MODE=--update
if [[ -e "\$V2_REQUEST" || -L "\$V2_REQUEST" ]]; then
    MODE=--to-v2
fi

[[ -e "\$REQUEST" || -L "\$REQUEST" || "\$MODE" == --to-v2 ]] || exit 0
rm -f "\$REQUEST" "\$V2_REQUEST"

exec 9>"\$STATE/lock"
flock -n 9 || exit 0

LOG="\$STATE/update.log"
started="\$(date +%s)"
: >"\$LOG"
chmod 644 "\$LOG"
printf '{"state":"running","mode":"%s","started_at":%s}\n' "\$MODE" "\$started" >"\$STATE/status.json"
chmod 644 "\$STATE/status.json"

installer="\$(mktemp)"
code=0
echo "Downloading the installer of \$REPO (\$BRANCH)..." >>"\$LOG"
if curl -fsSL --retry 3 "https://raw.githubusercontent.com/\$REPO/\$BRANCH/install.sh" -o "\$installer"; then
    bash "\$installer" "\$MODE" --yes --path="\$PANEL_PATH" --repo="\$REPO" --branch="\$BRANCH" >>"\$LOG" 2>&1 </dev/null || code=\$?
else
    echo "Could not download the installer from GitHub." >>"\$LOG"
    code=1
fi
rm -f "\$installer"

result=done
[[ "\$code" -eq 0 ]] || result=failed
printf '{"state":"%s","mode":"%s","code":%d,"started_at":%s,"finished_at":%s}\n' "\$result" "\$MODE" "\$code" "\$started" "\$(date +%s)" >"\$STATE/status.json"
chmod 644 "\$STATE/status.json" "\$LOG"
EOF
    chmod 755 "$tmp_script"
    # Renamed into place, never written over: an update started by the button runs this very script.
    mv -f "$tmp_script" "$script"

    cat >/etc/systemd/system/pterodactyl-theme-update.service <<EOF
[Unit]
Description=Update of the Pterodactyl theme asked from the admin area

[Service]
Type=oneshot
Environment=HOME=/root
ExecStart=$script
TimeoutStartSec=3600
EOF

    cat >/etc/systemd/system/pterodactyl-theme-update.path <<EOF
[Unit]
Description=Watch for a theme update asked from the admin area

[Path]
PathExists=$PANEL_PATH/storage/app/theme-update.request
PathExists=$PANEL_PATH/storage/app/theme-upgrade-v2.request
Unit=pterodactyl-theme-update.service

[Install]
WantedBy=multi-user.target
EOF

    systemctl daemon-reload
    if systemctl enable --now pterodactyl-theme-update.path >/dev/null 2>&1; then
        touch "$state/enabled" "$state/v2"
        chmod 644 "$state/enabled" "$state/v2"
        ok "\"Update now\" button of the admin area ready"
    else
        warn "Could not start the update service: the \"Update now\" button stays off."
    fi
}

run_update() {
    if panel_exists && [[ "$(panel_major "$PANEL_PATH/config/app.php")" == 2 ]]; then
        run_update_v2
        return 0
    fi
    if [[ ! -f "$PANEL_PATH/artisan" || ! -f "$PANEL_PATH/config/app.php" || ! -d "$PANEL_PATH/public/themes/pterodactyl/css" ]]; then
        err "No Pterodactyl panel found in $PANEL_PATH."
        die "If it is installed somewhere else, add --path=/your/panel/folder"
    fi

    if ! command -v "$PHP_BIN" >/dev/null 2>&1; then
        die "PHP was not found (looked for \"$PHP_BIN\"). Set PHP_BIN=/path/to/php if it is installed elsewhere."
    fi

    OWNER="$(stat -c '%U:%G' "$PANEL_PATH/artisan" 2>/dev/null || echo root:root)"
    info "Panel: $PANEL_PATH (files owned by $OWNER)"

    step "Getting the files"
    fetch_source

    if [[ "$CSS_ONLY" == true ]]; then
        ENTRIES=("public/themes/pterodactyl/css/pterodactyl.css")
    else
        [[ -f "$SRC/install-manifest.txt" ]] || die "install-manifest.txt is missing from the downloaded files."
        mapfile -t ENTRIES < <(grep -vE '^[[:space:]]*(#|$)' "$SRC/install-manifest.txt" | sed 's/[[:space:]]*$//')
    fi

    [[ "${#ENTRIES[@]}" -gt 0 ]] || die "The list of files to install is empty."

    local entry
    for entry in "${ENTRIES[@]}"; do
        case "$entry" in
            /* | *..*) die "Refusing the unsafe path \"$entry\" in the file list." ;;
        esac
        [[ -e "$SRC/$entry" ]] || die "The file list mentions \"$entry\" but it is not in the downloaded files."
    done
    ok "${#ENTRIES[@]} entries to install, all present"

    local src_version panel_version_found
    src_version="$(panel_version "$SRC/config/app.php" 2>/dev/null || true)"
    panel_version_found="$(panel_version "$PANEL_PATH/config/app.php" 2>/dev/null || true)"
    UPGRADE_CORE_TO=""
    if [[ "$CSS_ONLY" != true && -n "$src_version" && -n "$panel_version_found" && "$src_version" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] \
        && [[ "$panel_version_found" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] && version_lt "$panel_version_found" "$src_version"; then
        UPGRADE_CORE_TO="$src_version"
        info "Pterodactyl $panel_version_found will be updated to $src_version (official release), then the theme installed on it."
    elif [[ "$CSS_ONLY" != true && -n "$src_version" && -n "$panel_version_found" && "$src_version" != "$panel_version_found" ]]; then
        warn "This theme was made for Pterodactyl $src_version and your panel is $panel_version_found."
        warn "It replaces core files (routes, models, middleware). On another version the panel could break."
        if [[ "$FORCE" != true ]]; then
            die "Update the panel to $src_version first, or run again with --force if you accept the risk."
        fi
    fi

    local do_migrate=true do_build=true
    [[ "$SKIP_MIGRATE" == true ]] && do_migrate=false
    [[ "$SKIP_BUILD" == true ]] && do_build=false

    if [[ "$do_build" == true ]]; then
        ensure_node
    fi

    step "What will happen"
    info "Back up the files that will be replaced (in $BACKUP_ROOT/$TS)"
    info "Put the panel in maintenance mode while the files are replaced"
    [[ -n "$UPGRADE_CORE_TO" ]] && info "Update Pterodactyl to $UPGRADE_CORE_TO with the official release (the whole panel is saved first)"
    info "Copy ${#ENTRIES[@]} entries onto $PANEL_PATH"
    [[ "$do_migrate" == true ]] && info "Run the database migrations (adds columns to users, and the admin_roles table)"
    [[ "$do_build" == true ]] && info "Install the dependencies and compile the dashboard (a few minutes)"
    info "Clear the caches, restart the queue worker and bring the panel back"
    if [[ "$do_migrate" == true ]]; then
        warn "The migrations change your database. Make a database backup first if you have not."
    fi

    if [[ "$DRY_RUN" == true ]]; then
        ok "Dry run finished, nothing was changed."
        return 0
    fi

    ask "Continue?" || {
        info "Nothing was changed."
        exit 0
    }

    step "Backing up"
    BACKUP_DIR="$BACKUP_ROOT/$TS"
    mkdir -p "$BACKUP_DIR"
    : >"$BACKUP_DIR/existing.txt"
    : >"$BACKUP_DIR/added.txt"

    for entry in "${ENTRIES[@]}"; do
        if [[ -e "$PANEL_PATH/${entry%/}" ]]; then
            echo "$entry" >>"$BACKUP_DIR/existing.txt"
        else
            echo "$entry" >>"$BACKUP_DIR/added.txt"
        fi
    done

    if [[ "$do_build" == true && -d "$PANEL_PATH/public/assets" ]]; then
        echo "public/assets/" >>"$BACKUP_DIR/existing.txt"
    fi

    if [[ -s "$BACKUP_DIR/existing.txt" ]]; then
        tar -czf "$BACKUP_DIR/files.tar.gz" -C "$PANEL_PATH" -T "$BACKUP_DIR/existing.txt"
    fi
    echo "$BACKUP_DIR" >"$BACKUP_ROOT/latest"
    ok "Saved in $BACKUP_DIR"

    step "Installing"
    INSTALLING=true
    trap 'on_update_error $LINENO' ERR

    if artisan down --render="errors::503" --retry=120 >/dev/null 2>&1; then
        DOWN=true
        ok "Panel in maintenance mode"
    fi

    if [[ -n "$UPGRADE_CORE_TO" ]]; then
        if ! upgrade_core "$UPGRADE_CORE_TO"; then
            INSTALLING=false
            rollback
            artisan up >/dev/null 2>&1 || true
            die "Pterodactyl could not be updated. Everything was put back as it was."
        fi
    fi

    for entry in "${ENTRIES[@]}"; do
        if [[ "$entry" == */ ]]; then
            mkdir -p "$PANEL_PATH/$entry"
            cp -a "$SRC/${entry}." "$PANEL_PATH/$entry"
        else
            mkdir -p "$(dirname "$PANEL_PATH/$entry")"
            cp -f "$SRC/$entry" "$PANEL_PATH/$entry"
        fi
        chown -R "$OWNER" "$PANEL_PATH/${entry%/}" 2>/dev/null || warn "Could not set the owner of $entry (not fatal)."
    done
    write_theme_marker
    ok "Files copied"

    if command -v composer >/dev/null 2>&1; then
        COMPOSER_ALLOW_SUPERUSER=1 composer dump-autoload -o -d "$PANEL_PATH" --no-interaction >/dev/null 2>&1 \
            && ok "Autoloader refreshed" \
            || warn "Could not refresh the Composer autoloader (not fatal)."
    fi

    if [[ "$do_migrate" == true ]]; then
        step "Updating the database"
        if ! artisan migrate --force; then
            err "The database migration failed."
            INSTALLING=false
            rollback
            err "The previous files were put back. Fix the error above and run the installer again."
            exit 1
        fi
        ok "Database up to date"
        artisan p:web:setup >/dev/null 2>&1 || warn "The eggs of the websites could not be created: use the Web Hosting page of the admin area."
        artisan p:minivps:setup >/dev/null 2>&1 || warn "The egg of the mini VPS could not be created (run: php artisan p:minivps:setup)."
    fi
    install_ffmpeg
    INSTALLING=false

    local env_file="$PANEL_PATH/.env"
    if [[ "$CSS_ONLY" != true && -f "$env_file" ]] && grep -qE '^APP_ENVIRONMENT_ONLY=true' "$env_file"; then
        if [[ "$ENABLE_SETTINGS_UI" == true ]] || { [[ "$ASSUME_YES" != true ]] && ask "Let the admin Settings page control the panel (sets APP_ENVIRONMENT_ONLY=false)? Needed for the registration and Discord switches."; }; then
            sed -i 's/^APP_ENVIRONMENT_ONLY=true/APP_ENVIRONMENT_ONLY=false/' "$env_file"
            ok "APP_ENVIRONMENT_ONLY is now false"
        else
            warn "APP_ENVIRONMENT_ONLY is still true: settings saved in the admin area will be ignored."
            warn "Set it to false in $env_file to use the registration and Discord switches."
        fi
    fi

    refresh_php
    artisan queue:restart >/dev/null 2>&1 || true
    chown -R "$OWNER" "$PANEL_PATH/storage" "$PANEL_PATH/bootstrap/cache" 2>/dev/null || true
    ok "Caches cleared"

    local dashboard_failed=false
    if [[ "$do_build" == true ]]; then
        step "Compiling the dashboard"
        ensure_swap
        export NODE_OPTIONS="${NODE_OPTIONS:---max-old-space-size=3072}"
        if (cd "$PANEL_PATH" && yarn install --network-timeout 600000) \
            && (cd "$PANEL_PATH" && NODE_ENV=production yarn run build:production); then
            chown -R "$OWNER" "$PANEL_PATH/public/assets" 2>/dev/null || true
            ok "Dashboard compiled"
        else
            err "Compiling the dashboard failed."
            if [[ -s "$BACKUP_DIR/files.tar.gz" ]] && grep -qx "public/assets/" "$BACKUP_DIR/existing.txt"; then
                rm -rf "${PANEL_PATH:?}/public/assets"
                tar -xzf "$BACKUP_DIR/files.tar.gz" -C "$PANEL_PATH" public/assets
                warn "The previous compiled dashboard was put back, so the panel still works."
            fi
            warn "The PHP side and the admin area are installed. Fix the error above, then compile with:"
            warn "  cd $PANEL_PATH && yarn install && yarn build:production"
            dashboard_failed=true
        fi
    fi

    if [[ "$DOWN" == true ]]; then
        artisan up >/dev/null 2>&1 || true
        DOWN=false
        ok "Panel is back online"
    fi

    if [[ "$CSS_ONLY" != true ]]; then
        install_auto_updater
        refresh_phpmyadmin_signon
        if ! install_web_hosting; then
            warn "Web hosting could not be installed. The panel is updated: run this again with --web."
        fi
        # The mail agent of this machine, when it has one.
        install_mail_agent || warn "The mail agent could not be updated."
        # The console (noVNC) of the VPS.
        install_vnc_relay || warn "The VPS console could not be installed."
    fi

    echo ""
    ok "${BOLD}Update finished.${NC}"
    echo ""
    info "Do a hard refresh in your browser (Ctrl+Shift+R): the admin CSS keeps the same address, so it can stay cached."
    if [[ "$CSS_ONLY" != true ]]; then
        info "Registration and Discord: Admin > Settings. Add the Redirect URI shown there to your Discord application."
        info "Staff roles: Admin > Staff Roles."
    fi
    info "Backup of the replaced files: $BACKUP_DIR"
    info "To go back: bash <(curl -s ${INSTALL_URL}) --restore"
    if [[ "$dashboard_failed" == true ]]; then
        exit 2
    fi
}

# ---------------------------------------------------------------------------------------------
# PTERODACTYL 2.0: moving a 1.x panel to 2.0 (--to-v2), then keeping it up to date (--update)
# ---------------------------------------------------------------------------------------------
# Follows the official guide (docs.pterodactyl.io/v2/upgrading/upgrading-from-v1): the 2.0 release is unpacked in a
# new folder with the same .env (so the same APP_KEY: every secret stays readable), its migrations run, the folders
# are swapped and nginx gets the /assets/ block. The database is saved first and the 1.x folder is kept next to the
# panel (<panel>-1.x): when a step fails, everything is put back as it was. The theme and its features are then
# installed as 2.0 extensions (folder v2/ of this repository); they take over the tables of the 1.x as they are.

# In the order they are installed: the theme first.
V2_EXTENSIONS=(modern-indigo mi-shop mi-support mi-web mi-vps mi-assistant mi-lang mi-admin mi-notify mi-files mi-account mi-game mi-pma mi-landing mi-install)
# What the 1.x of the theme has that is not a 2.0 extension yet. Its data stays in the database, untouched.
V2_NOT_YET=(
    "Staff roles (admin_roles)"
    "Suspensions and backup plans of the servers"
    "Bell notifications, alerts and the status page"
    "My files (personal storage of the users)"
    "Passkeys and push notifications"
    "phpMyAdmin opened from the panel (phpMyAdmin itself stays installed)"
)

V2_PHP=""
V2_PHP_VERSION=""
V2_RELEASE="${V2_RELEASE:-}"
V2_FAILED=()
V2_VHOSTS=()
V2_OLD_PHP=""
V2_PREV_PHP_BIN=""

panel_major() {
    local version
    version="$(panel_version "$1" 2>/dev/null || true)"
    [[ "$version" =~ ^([0-9]+)\. ]] && echo "${BASH_REMATCH[1]}"
}

php_minor() {
    "$1" -r 'echo PHP_MAJOR_VERSION, ".", PHP_MINOR_VERSION;' 2>/dev/null
}

# A PHP binary with what Pterodactyl 2.0 needs (8.3 or newer, intl included: the 1.x did not need it).
v2_php_ready() {
    local bin="$1" modules ext
    modules="$("$bin" -m 2>/dev/null | tr 'A-Z' 'a-z')"
    for ext in bcmath curl gd intl mbstring pdo_mysql posix xml zip; do
        grep -qx "$ext" <<<"$modules" || return 1
    done
}

# Picks the PHP of the 2.0 panel: the one of the panel when it is 8.3 or newer, else PHP 8.3 (installed later by
# install_v2_php). Sets V2_PHP (empty when it has to be installed) and V2_PHP_VERSION.
choose_v2_php() {
    local candidate version
    for candidate in "$PHP_BIN" php8.4 php8.3; do
        command -v "$candidate" >/dev/null 2>&1 || continue
        version="$(php_minor "$candidate")"
        [[ "$version" =~ ^[0-9]+\.[0-9]+$ ]] || continue
        version_lt "$version" "8.3" && continue
        V2_PHP="$(command -v "$candidate")"
        V2_PHP_VERSION="$version"
        return 0
    done
    V2_PHP=""
    V2_PHP_VERSION="8.3"
}

# Installs PHP (or only the extensions it misses) from the same repositories as a new install.
install_v2_php() {
    local v="$V2_PHP_VERSION"
    if [[ -n "$V2_PHP" ]] && v2_php_ready "$V2_PHP"; then
        return 0
    fi
    command -v apt-get >/dev/null 2>&1 || {
        err "PHP ${v} with bcmath, curl, gd, intl, mbstring, mysql, xml and zip is needed, and apt was not found."
        return 1
    }
    step "Installing PHP ${v} for Pterodactyl 2.0"
    export DEBIAN_FRONTEND=noninteractive
    apt-get update -qq
    if ! apt-cache show "php${v}-fpm" >/dev/null 2>&1; then
        if [[ "$OS_ID" == "ubuntu" ]]; then
            apt_install software-properties-common
            LC_ALL=C.UTF-8 add-apt-repository -y ppa:ondrej/php >/dev/null
        else
            apt_install apt-transport-https lsb-release ca-certificates curl
            curl -fsSL -o "$TMP/sury-keyring.deb" https://packages.sury.org/debsuryorg-archive-keyring.deb
            dpkg -i "$TMP/sury-keyring.deb" >/dev/null
            echo "deb [signed-by=/usr/share/keyrings/deb.sury.org-php.gpg] https://packages.sury.org/php/ ${OS_CODENAME} main" >"${APT_SOURCES_DIR}/php.list"
        fi
        apt-get update -qq
    fi
    apt_install "php${v}" "php${v}-cli" "php${v}-common" "php${v}-fpm" "php${v}-gd" "php${v}-mysql" "php${v}-mbstring" \
        "php${v}-bcmath" "php${v}-xml" "php${v}-curl" "php${v}-zip" "php${v}-intl" || return 1
    V2_PHP="$(command -v "php${v}")"
    v2_php_ready "$V2_PHP" || { err "PHP ${v} is still missing an extension."; return 1; }
    systemctl enable --now "php${v}-fpm" >/dev/null 2>&1 || true
    ok "PHP ${v} ready"
}

# The newest published, stable 2.x release (GitHub's "latest" can be a 1.x fix published after 2.0).
v2_latest_release() {
    local json
    json="$(curl -fsSL --retry 2 -H 'Accept: application/vnd.github+json' \
        'https://api.github.com/repos/pterodactyl/panel/releases?per_page=100' 2>/dev/null)" || return 1
    "$PHP_BIN" -r '
        $best = null;
        foreach (json_decode(stream_get_contents(STDIN), true) ?: [] as $r) {
            if (!is_array($r) || ($r["draft"] ?? true) || ($r["prerelease"] ?? true)) continue;
            if (!preg_match("/^v(2\.\d+\.\d+)$/", (string) ($r["tag_name"] ?? ""), $m)) continue;
            if ($best === null || version_compare($m[1], $best, ">")) $best = $m[1];
        }
        if ($best === null) exit(1);
        echo $best;' <<<"$json"
}

# The extensions of v2/ that this download has, in the order of V2_EXTENSIONS.
v2_sources() {
    local id
    for id in "${V2_EXTENSIONS[@]}"; do
        if [[ -f "$SRC/v2/$id/extension.json" && -f "$SRC/v2/$id/dist/client.js" ]]; then
            echo "$id"
        fi
    done
    return 0
}

# Installs (or replaces) the extensions of the theme on the 2.0 panel in $PANEL_PATH. An extension already there is
# replaced and keeps being enabled or disabled as the administrator chose; a new one is enabled. Prints nothing on
# success; the ids that failed go to V2_FAILED.
install_v2_extensions() {
    local id args
    V2_FAILED=()
    while IFS= read -r id; do
        args=(--replace --no-interaction)
        [[ -d "$PANEL_PATH/extensions/$id" ]] || args+=(--enable)
        if artisan p:extension:install "$SRC/v2/$id" "${args[@]}"; then
            ok "Extension $id installed"
        else
            warn "The extension $id could not be installed (the panel works without it)."
            V2_FAILED+=("$id")
        fi
    done < <(v2_sources)
}

# The look chosen on the Appearance page of the 1.x (accent, background, pictures, logo) into the settings of the
# theme of 2.0, unless the theme already has settings of its own (install-assets/v2/import-appearance.php).
import_v2_appearance() {
    local result
    [[ -f "$SRC/install-assets/v2/import-appearance.php" ]] || return 0
    result="$("$PHP_BIN" "$SRC/install-assets/v2/import-appearance.php" "$PANEL_PATH" 2>/dev/null || true)"
    [[ "$result" == "imported" ]] && ok "The look of the 1.x (colour, background, logo) is taken into the theme"
    return 0
}

# Pterodactyl 2.0 only ships English. The French files of the theme make "Français" a language the panel offers (the
# admin's default language, the language of an account) and translate the texts the panel itself sends (errors,
# activity); mi-lang translates the pages.
# The client API allows 256 requests a minute for each account on 2.0. The features of the theme (support, presence,
# notifications, players...) ask the panel regularly in every open tab: past that limit every request was refused,
# the console included ("Too Many Attempts"). 720, as on 1.x; a higher value set by the admin is kept.
v2_api_limits() {
    local env="$PANEL_PATH/.env" current
    [[ -f "$env" ]] || return 0
    current="$(env_get APP_API_CLIENT_RATELIMIT "$env" || true)"
    if [[ "$current" =~ ^[0-9]+$ ]] && ((current >= 720)); then
        return 0
    fi
    env_set APP_API_CLIENT_RATELIMIT 720 "$env"
    # A cached configuration would keep the old limit.
    if [[ -f "$PANEL_PATH/bootstrap/cache/config.php" ]]; then
        artisan config:cache >/dev/null 2>&1 || artisan config:clear >/dev/null 2>&1 || true
    fi
    ok "Client API: 720 requests a minute for each account (the theme asks the panel in every open tab)"
}

install_v2_french() {
    [[ -d "$SRC/resources/lang/fr" ]] || return 0
    mkdir -p "$PANEL_PATH/resources/lang/fr"
    cp -R "$SRC/resources/lang/fr/." "$PANEL_PATH/resources/lang/fr/" || { warn "Could not copy the French language files (not fatal)."; return 0; }
    chown -R "$OWNER" "$PANEL_PATH/resources/lang/fr" 2>/dev/null || true
    ok "French is offered as a language of the panel"
}

v2_mysql() {
    MYSQL_PWD="$V2_DB_PASS" mysql --default-character-set=utf8mb4 -h "$V2_DB_HOST" -P "$V2_DB_PORT" -u "$V2_DB_USER" "$V2_DB_NAME" "$@"
}

# The nginx part of the 2.0 panel: the /assets/ block of the official guide, and the PHP-FPM of the new PHP.
V2_ASSETS_SNIPPET=""
configure_v2_nginx() {
    local vhost i
    V2_ASSETS_SNIPPET="${NGINX_DIR}/snippets/pterodactyl-assets.conf"
    mkdir -p "${NGINX_DIR}/snippets"
    cat >"$V2_ASSETS_SNIPPET" <<'EOF'
# Pterodactyl 2.0: the built dashboard is served as files, never handed to PHP.
location ^~ /assets/ {
    location ~ /\. {
        deny all;
    }
    try_files $uri =404;
}
EOF
    for i in "${!V2_VHOSTS[@]}"; do
        vhost="${V2_VHOSTS[$i]}"
        cp -p "$vhost" "$V2_BACKUP/nginx.$i.conf"
        echo "nginx.$i.conf $vhost" >>"$V2_BACKUP/nginx-files.txt"
        if ! grep -qF "include ${V2_ASSETS_SNIPPET};" "$vhost"; then
            sed -i "/^[[:space:]]*root[[:space:]]\+${PANEL_PATH//\//\\/}\/\?public;/a\\    include ${V2_ASSETS_SNIPPET//\//\\/};" "$vhost"
        fi
        sed -i -E "s#php[0-9]+\.[0-9]+-fpm\.sock#php${V2_PHP_VERSION}-fpm.sock#g" "$vhost"
    done
    if ! nginx -t >/dev/null 2>&1; then
        err "nginx does not accept the configuration of Pterodactyl 2.0 (nginx -t):"
        nginx -t 2>&1 | sed 's/^/    /' >&2 || true
        return 1
    fi
    systemctl reload nginx >/dev/null 2>&1 || systemctl restart nginx >/dev/null 2>&1 || true
    ok "nginx serves /assets/ and talks to PHP ${V2_PHP_VERSION}"
}

# The queue worker and the cron run "php": it has to be the PHP of the 2.0 panel.
switch_v2_cli_php() {
    local unit=/etc/systemd/system/pteroq.service
    if [[ -e /etc/alternatives/php ]]; then
        V2_OLD_PHP="$(readlink -f /etc/alternatives/php)"
    fi
    if command -v update-alternatives >/dev/null 2>&1 && [[ "$(readlink -f "$(command -v php 2>/dev/null)" 2>/dev/null)" != "$(readlink -f "$V2_PHP")" ]]; then
        update-alternatives --set php "$(readlink -f "$V2_PHP")" >/dev/null 2>&1 || warn "Could not make PHP ${V2_PHP_VERSION} the default \"php\"."
    fi
    if [[ -f "$unit" ]]; then
        cp -p "$unit" "$V2_BACKUP/pteroq.service"
        sed -i -E "s#/usr/bin/php[0-9]+\.[0-9]+#/usr/bin/php${V2_PHP_VERSION}#g" "$unit"
        systemctl daemon-reload >/dev/null 2>&1 || true
    fi
}

# Puts the 1.x back: folders, database, nginx, PHP. Only what was changed is undone.
V2_STAGE=""
v2_rollback() {
    local i
    trap - ERR
    err "Putting the 1.x panel back."
    if [[ "$V2_STAGE" == swapped || "$V2_STAGE" == live ]]; then
        rm -rf "${V2_NEW:?}.failed"
        mv "$PANEL_PATH" "${V2_NEW}.failed" && mv "$V2_OLD" "$PANEL_PATH"
        for i in "${!V2_VHOSTS[@]}"; do
            [[ -f "$V2_BACKUP/nginx.$i.conf" ]] && cp -p "$V2_BACKUP/nginx.$i.conf" "${V2_VHOSTS[$i]}"
        done
        systemctl reload nginx >/dev/null 2>&1 || true
        if [[ -f "$V2_BACKUP/pteroq.service" ]]; then
            cp -p "$V2_BACKUP/pteroq.service" /etc/systemd/system/pteroq.service
            systemctl daemon-reload >/dev/null 2>&1 || true
        fi
        [[ -n "${V2_OLD_PHP:-}" ]] && update-alternatives --set php "$V2_OLD_PHP" >/dev/null 2>&1 || true
        [[ -n "$V2_PREV_PHP_BIN" ]] && PHP_BIN="$V2_PREV_PHP_BIN"
    fi
    if [[ -n "$V2_STAGE" && "$V2_STAGE" != prepared ]]; then
        # The tables the 2.0 added are dropped, then the saved database is loaded over the rest.
        local extra
        extra="$(v2_mysql -Nse 'SHOW TABLES' 2>/dev/null | grep -vxF -f "$V2_BACKUP/tables.txt" | sed 's/.*/`&`/' | paste -sd, - || true)"
        if [[ -n "$extra" ]]; then
            v2_mysql -e "SET FOREIGN_KEY_CHECKS=0; DROP TABLE IF EXISTS ${extra}; SET FOREIGN_KEY_CHECKS=1;" || true
        fi
        if v2_mysql <"$V2_BACKUP/panel.sql"; then
            ok "Database put back"
        else
            err "The database could not be put back by itself. Load it with:"
            err "  mysql -u ${V2_DB_USER} -p ${V2_DB_NAME} < $V2_BACKUP/panel.sql"
        fi
    fi
    rm -rf "${V2_NEW:?}"
    artisan up >/dev/null 2>&1 || true
    systemctl start pteroq >/dev/null 2>&1 || true
    refresh_php
    V2_STAGE=""
}

run_upgrade_v2() {
    panel_exists || die "No Pterodactyl panel found in $PANEL_PATH. Add --path=/your/panel/folder if it is elsewhere."
    command -v "$PHP_BIN" >/dev/null 2>&1 || die "PHP was not found (looked for \"$PHP_BIN\")."

    local current major
    current="$(panel_version "$PANEL_PATH/config/app.php")"
    major="$(panel_major "$PANEL_PATH/config/app.php")"
    if [[ "$major" == 2 ]]; then
        info "This panel already runs Pterodactyl $current: updating it."
        run_update_v2
        return
    fi
    [[ "$major" == 1 ]] || die "Pterodactyl $current is not a 1.x panel this can move to 2.0."
    version_lt "$current" "1.12.0" && die "Pterodactyl $current is too old: update it first with --update, then run this again."

    if [[ -f "$OS_RELEASE_FILE" ]]; then
        OS_ID="$(. "$OS_RELEASE_FILE" && echo "${ID:-}")"
        OS_VERSION="$(. "$OS_RELEASE_FILE" && echo "${VERSION_ID:-}")"
        OS_CODENAME="$(. "$OS_RELEASE_FILE" && echo "${VERSION_CODENAME:-}")"
    fi
    case "${OS_ID}:${OS_VERSION}" in
        ubuntu:22.04 | ubuntu:24.04 | ubuntu:26.04 | debian:12 | debian:13) ;;
        *) die "Pterodactyl 2.0 runs on Ubuntu 22.04, 24.04 or 26.04 and Debian 12 or 13. This is ${OS_ID:-?} ${OS_VERSION:-?}." ;;
    esac

    command -v nginx >/dev/null 2>&1 || die "Only panels served by nginx are moved to 2.0 by this script. See docs.pterodactyl.io/v2/upgrading/upgrading-from-v1."
    V2_VHOSTS=()
    local vhost
    while IFS= read -r vhost; do
        [[ -n "$vhost" ]] && V2_VHOSTS+=("$vhost")
    done < <(find_panel_vhosts)
    [[ "${#V2_VHOSTS[@]}" -gt 0 ]] || die "The nginx file of the panel was not found (looked for \"root ${PANEL_PATH}/public;\" in ${NGINX_DIR})."
    command -v mysqldump >/dev/null 2>&1 || die "mysqldump is needed to save the database first."

    local env_file="$PANEL_PATH/.env"
    V2_DB_HOST="$(env_get DB_HOST "$env_file")"
    V2_DB_PORT="$(env_get DB_PORT "$env_file")"
    V2_DB_NAME="$(env_get DB_DATABASE "$env_file")"
    V2_DB_USER="$(env_get DB_USERNAME "$env_file")"
    V2_DB_PASS="$(env_get DB_PASSWORD "$env_file")"
    V2_DB_HOST="${V2_DB_HOST:-127.0.0.1}"
    V2_DB_PORT="${V2_DB_PORT:-3306}"
    [[ -n "$V2_DB_NAME" && -n "$V2_DB_USER" ]] || die "The database of the panel is not set in $env_file."
    [[ "$(env_get DB_CONNECTION "$env_file")" =~ ^(mysql|mariadb|)$ ]] || die "Only MySQL and MariaDB databases are moved by this script."
    v2_mysql -e 'SELECT 1' >/dev/null 2>&1 || die "Could not reach the database ${V2_DB_NAME} with the account of $env_file."

    OWNER="$(stat -c '%U:%G' "$PANEL_PATH/artisan" 2>/dev/null || echo "${WEB_USER}:${WEB_USER}")"
    V2_NEW="${PANEL_PATH%/}-2.0"
    V2_OLD="${PANEL_PATH%/}-1.x"
    [[ ! -e "$V2_OLD" ]] || die "$V2_OLD already exists (left by an earlier move to 2.0?). Move it away, then run this again."

    step "Getting the files"
    fetch_source
    local ids
    ids="$(v2_sources | paste -sd' ' -)"
    [[ "$ids" == modern-indigo* ]] || die "The folder v2/ of the theme is missing from the downloaded files."

    if [[ -z "$V2_RELEASE" ]]; then
        V2_RELEASE="$(v2_latest_release)" || die "Could not find the newest Pterodactyl 2.x on GitHub. Choose it with --v2-release=2.0.0"
    fi
    V2_RELEASE="${V2_RELEASE#v}"
    [[ "$V2_RELEASE" =~ ^2\.[0-9]+\.[0-9]+$ ]] || die "--v2-release must be a 2.x version, such as 2.0.0."
    local archive="$TMP/panel-${V2_RELEASE}.tar.gz"
    info "Downloading Pterodactyl ${V2_RELEASE}"
    curl -fsSL --retry 3 "https://github.com/pterodactyl/panel/releases/download/v${V2_RELEASE}/panel.tar.gz" -o "$archive" \
        || die "Could not download Pterodactyl ${V2_RELEASE}."
    mkdir -p "$TMP/check"
    tar -xzf "$archive" -C "$TMP/check" config/app.php 2>/dev/null || die "The downloaded archive is not a panel release."
    [[ "$(panel_major "$TMP/check/config/app.php")" == 2 ]] || die "The downloaded archive is not a Pterodactyl 2.x release."

    choose_v2_php

    step "What will happen"
    info "Pterodactyl $current -> ${V2_RELEASE}, with the official release, following the official upgrade guide"
    info "Save the database and .env (in $BACKUP_ROOT/v2-$TS); the 1.x folder is kept as $V2_OLD"
    if [[ -z "$V2_PHP" ]] || ! v2_php_ready "$V2_PHP"; then
        info "Install PHP ${V2_PHP_VERSION} (2.0 needs PHP 8.3 or newer, with intl)"
    fi
    info "Put the panel in maintenance for a few minutes; game servers keep running (Wings is not touched)"
    info "Install the theme and its features as 2.0 extensions: ${ids}"
    info "Add the /assets/ block of 2.0 to nginx (${V2_VHOSTS[*]})"
    info "If anything fails, the 1.x panel and its database are put back"
    warn "Not in 2.0 yet (their data is kept, they come back with later updates of the theme):"
    local item
    for item in "${V2_NOT_YET[@]}"; do
        warn "  - $item"
    done
    [[ " $ids " == *" mi-assistant "* ]] || warn "  - The AI assistant and the Claude connector"

    if [[ "$DRY_RUN" == true ]]; then
        ok "Dry run finished, nothing was changed."
        return 0
    fi
    ask "Move this panel to Pterodactyl ${V2_RELEASE}?" || {
        info "Nothing was changed."
        exit 0
    }

    install_v2_php || die "PHP ${V2_PHP_VERSION} could not be installed. Nothing else was changed."
    local composer
    composer="$(command -v composer 2>/dev/null || echo "$COMPOSER_BIN")"
    if [[ ! -x "$composer" ]]; then
        curl -fsSL https://getcomposer.org/installer | "$V2_PHP" -- --install-dir="$(dirname "$COMPOSER_BIN")" --filename="$(basename "$COMPOSER_BIN")" >/dev/null \
            || die "Composer could not be installed."
        composer="$COMPOSER_BIN"
    fi

    step "Saving"
    V2_BACKUP="$BACKUP_ROOT/v2-$TS"
    mkdir -p "$V2_BACKUP"
    chmod 700 "$V2_BACKUP"
    cp -p "$env_file" "$V2_BACKUP/.env"
    artisan down --render="errors::503" --retry=120 >/dev/null 2>&1 && DOWN=true
    systemctl stop pteroq >/dev/null 2>&1 || true
    if ! MYSQL_PWD="$V2_DB_PASS" mysqldump --single-transaction --routines --triggers --no-tablespaces --default-character-set=utf8mb4 \
        -h "$V2_DB_HOST" -P "$V2_DB_PORT" -u "$V2_DB_USER" "$V2_DB_NAME" >"$V2_BACKUP/panel.sql" \
        || ! v2_mysql -Nse 'SHOW TABLES' >"$V2_BACKUP/tables.txt"; then
        artisan up >/dev/null 2>&1 || true
        DOWN=false
        systemctl start pteroq >/dev/null 2>&1 || true
        die "The database could not be saved. Nothing was changed."
    fi
    ok "Database and .env saved in $V2_BACKUP"

    step "Installing Pterodactyl ${V2_RELEASE}"
    V2_STAGE=prepared
    # Inherited by the subshells (set -E): there it only ends the subshell, the main shell then puts everything back once.
    V2_MAIN_PID="$BASHPID"
    trap '[[ $BASHPID == "$V2_MAIN_PID" ]] || exit 1; v2_rollback; die "The move to 2.0 failed at line $LINENO. The 1.x panel was put back."' ERR
    rm -rf "${V2_NEW:?}"
    mkdir -p "$V2_NEW"
    tar -xzf "$archive" -C "$V2_NEW"
    cp -p "$env_file" "$V2_NEW/.env"
    # What the 1.x kept in storage/app (pictures, files of the users, console sessions…), without replacing the 2.0's.
    (cd "$PANEL_PATH/storage/app" && tar -cf - .) | (cd "$V2_NEW/storage/app" && tar -xf - --skip-old-files)
    rm -f "$V2_NEW/storage/app/theme-update.request" "$V2_NEW/storage/app/theme-upgrade-v2.request"
    chmod -R 755 "$V2_NEW/storage" "$V2_NEW/bootstrap/cache"
    (cd "$V2_NEW" && COMPOSER_ALLOW_SUPERUSER=1 "$V2_PHP" "$composer" install --no-dev --optimize-autoloader --no-interaction)
    ok "Pterodactyl ${V2_RELEASE} unpacked in $V2_NEW"

    step "Updating the database"
    V2_STAGE=database
    # The 1.x of the theme added users.avatar, which the 2.0 adds too: it is renamed, the pictures are moved later.
    if [[ "$(v2_mysql -Nse "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'avatar'")" == 1 ]] \
        && [[ "$(v2_mysql -Nse "SELECT COUNT(*) FROM migrations WHERE migration = '2026_10_16_000000_add_avatar_to_users_table'")" == 0 ]]; then
        v2_mysql -e 'ALTER TABLE users CHANGE avatar mi_v1_avatar VARCHAR(80) NULL'
        ok "Profile pictures of the 1.x set aside"
    fi
    (cd "$V2_NEW" && "$V2_PHP" artisan down --no-interaction >/dev/null 2>&1 || true)
    (cd "$V2_NEW" && "$V2_PHP" artisan migrate --force --no-interaction)
    ok "Database moved to 2.0"

    step "Switching to 2.0"
    mv "$PANEL_PATH" "$V2_OLD"
    mv "$V2_NEW" "$PANEL_PATH"
    V2_STAGE=swapped
    V2_PREV_PHP_BIN="$PHP_BIN"
    PHP_BIN="$V2_PHP"
    artisan optimize:clear >/dev/null
    switch_v2_cli_php
    configure_v2_nginx

    step "Installing the theme and its features"
    install_v2_extensions
    install_ffmpeg
    v2_phpmyadmin || warn "phpMyAdmin could not be checked."
    trap - ERR
    if [[ " ${V2_FAILED[*]} " != *" modern-indigo "* ]]; then
        artisan p:theme:activate modern-indigo --no-interaction >/dev/null && ok "Theme Modern Indigo active" \
            || warn "The theme could not be activated: Admin > Themes."
    fi
    local moved
    moved="$("$PHP_BIN" "$SRC/install-assets/v2/import-avatars.php" "$PANEL_PATH" 2>>"$V2_BACKUP/avatars.log" || true)"
    [[ "$moved" =~ ^[0-9]+$ && "$moved" -gt 0 ]] && ok "$moved profile picture(s) moved to 2.0"
    import_v2_appearance
    install_v2_french
    v2_api_limits

    chown -R "$OWNER" "$PANEL_PATH"
    artisan optimize:clear >/dev/null 2>&1 || true
    systemctl restart "php${V2_PHP_VERSION}-fpm" >/dev/null 2>&1 || true
    refresh_php
    systemctl start pteroq >/dev/null 2>&1 || true
    artisan up
    DOWN=false
    V2_STAGE=live

    write_theme_marker
    install_auto_updater
    # The websites of the panel, when this machine is also a node (it says so and stops when Wings is not here).
    install_web_hosting || warn "Web hosting could not be installed. Run this again with --web."
    install_vnc_relay || warn "The VPS console could not be set up again."

    echo ""
    ok "${BOLD}Pterodactyl ${V2_RELEASE} is installed, with the theme.${NC}"
    if [[ "${#V2_FAILED[@]}" -gt 0 ]]; then
        warn "Not installed: ${V2_FAILED[*]}. Run the update again, or see Admin > Extensions."
    fi
    info "Do a hard refresh in your browser (Ctrl+Shift+R)."
    info "Addresses that change: Stripe and SumUp webhooks (https://<panel>/shop/webhooks/...), and at Discord the"
    info "OAuth2 redirect (https://<panel>/discord/callback) and the Interactions Endpoint (https://<panel>/discord/interactions)."
    info "The 1.x folder is kept in $V2_OLD, the database in $V2_BACKUP/panel.sql, the nginx files in $V2_BACKUP (see nginx-files.txt)."
    info "To go back to 1.x, see \"Back to 1.x\" in v2/README.md of the theme."
}

# The update of a panel that already runs 2.0: Pterodactyl with its own command (p:upgrade, newest 2.x), then the
# extensions of the theme.
run_update_v2() {
    OWNER="$(stat -c '%U:%G' "$PANEL_PATH/artisan" 2>/dev/null || echo "${WEB_USER}:${WEB_USER}")"
    choose_v2_php
    [[ -n "$V2_PHP" ]] && PHP_BIN="$V2_PHP"
    local current latest ids
    current="$(panel_version "$PANEL_PATH/config/app.php")"
    info "Panel: $PANEL_PATH (Pterodactyl $current, files owned by $OWNER)"

    step "Getting the files"
    fetch_source
    ids="$(v2_sources | paste -sd' ' -)"
    [[ -n "$ids" ]] || die "The folder v2/ of the theme is missing from the downloaded files."
    latest="$(v2_latest_release || true)"

    step "What will happen"
    if [[ -n "$latest" ]] && version_lt "$current" "$latest"; then
        info "Update Pterodactyl $current -> $latest with its own command (php artisan p:upgrade)"
    else
        latest=""
    fi
    info "Install the latest extensions of the theme: ${ids}"
    if [[ "$DRY_RUN" == true ]]; then
        ok "Dry run finished, nothing was changed."
        return 0
    fi
    ask "Continue?" || {
        info "Nothing was changed."
        exit 0
    }

    if [[ -n "$latest" ]]; then
        step "Updating Pterodactyl to $latest"
        artisan p:upgrade --no-interaction --release="$latest" --user="${OWNER%%:*}" --group="${OWNER##*:}" \
            || die "Pterodactyl could not be updated (see above). The theme was not touched."
    fi

    step "Installing the theme and its features"
    artisan down --render="errors::503" --retry=60 >/dev/null 2>&1 && DOWN=true
    install_v2_extensions
    install_ffmpeg
    v2_phpmyadmin || warn "phpMyAdmin could not be checked."
    import_v2_appearance
    install_v2_french
    v2_api_limits
    chown -R "$OWNER" "$PANEL_PATH/extensions" "$PANEL_PATH/storage" "$PANEL_PATH/bootstrap/cache" 2>/dev/null || true
    # The built files of the extensions, published by the commands run as root: the panel rewrites them when an
    # extension is turned on in Admin > Extensions, which failed with "An unexpected error" while root owned them.
    [[ -d "$PANEL_PATH/public/assets/extensions" ]] && chown -R "$OWNER" "$PANEL_PATH/public/assets/extensions" 2>/dev/null || true
    refresh_php
    artisan queue:restart >/dev/null 2>&1 || true
    artisan up >/dev/null 2>&1 || true
    DOWN=false
    write_theme_marker
    install_auto_updater
    # The websites of the panel, when this machine is also a node (it says so and stops when Wings is not here).
    install_web_hosting || warn "Web hosting could not be installed. Run this again with --web."
    install_mail_agent || warn "The mail agent could not be updated."
    install_vnc_relay || warn "The VPS console could not be installed."

    echo ""
    ok "${BOLD}Update finished.${NC}"
    if [[ "${#V2_FAILED[@]}" -gt 0 ]]; then
        warn "Not installed: ${V2_FAILED[*]}. See Admin > Extensions."
        exit 2
    fi
}

# ---------------------------------------------------------------------------------------------
# UNINSTALL: back to the official panel, keeping everything that was created
# ---------------------------------------------------------------------------------------------
# Gets the official panel files (the release archive: sources, views and the compiled dashboard).
fetch_stock() {
    STOCK="$TMP/stock"
    mkdir -p "$STOCK"

    if [[ -n "$STOCK_SOURCE" ]]; then
        if [[ -d "$STOCK_SOURCE" ]]; then
            STOCK="$(cd "$STOCK_SOURCE" && pwd)"
            info "Using the local folder $STOCK for the official files"
        elif [[ -f "$STOCK_SOURCE" ]]; then
            tar -xzf "$STOCK_SOURCE" -C "$STOCK" || die "Could not read $STOCK_SOURCE."
            info "Using the local archive $STOCK_SOURCE for the official files"
        else
            die "$STOCK_SOURCE does not exist."
        fi
    else
        command -v curl >/dev/null 2>&1 || die "curl is required."
        local url="https://github.com/pterodactyl/panel/releases/download/v${STOCK_VERSION}/panel.tar.gz"
        info "Downloading the official panel ${STOCK_VERSION}"
        if ! curl -fsSL --retry 3 "$url" -o "$TMP/stock.tar.gz"; then
            err "Could not download $url"
            die "Check the version number, or give the files yourself with --stock-source=."
        fi
        tar -xzf "$TMP/stock.tar.gz" -C "$STOCK" || die "The downloaded archive is not valid."
    fi

    if [[ ! -f "$STOCK/artisan" || ! -f "$STOCK/config/app.php" || ! -f "$STOCK/public/assets/manifest.json" || ! -d "$STOCK/resources/scripts" ]]; then
        die "The official files are incomplete (artisan, config, compiled dashboard or resources are missing)."
    fi
}

run_uninstall() {
    step "Going back to the official panel"
    panel_exists || die "No Pterodactyl panel found in $PANEL_PATH. If it is somewhere else, add --path=/your/panel/folder"
    if ! command -v "$PHP_BIN" >/dev/null 2>&1; then
        die "PHP was not found (looked for \"$PHP_BIN\"). Set PHP_BIN=/path/to/php if it is installed elsewhere."
    fi
    OWNER="$(stat -c '%U:%G' "$PANEL_PATH/artisan" 2>/dev/null || echo root:root)"

    local current
    current="$(panel_version "$PANEL_PATH/config/app.php" 2>/dev/null || true)"
    [[ -n "$STOCK_VERSION" ]] || STOCK_VERSION="${current:-1.15.3}"
    [[ "$STOCK_VERSION" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || die "\"$STOCK_VERSION\" is not a version number like 1.15.1."

    step "Getting the files"
    fetch_source
    [[ -f "$SRC/install-manifest.txt" ]] || die "install-manifest.txt is missing from the downloaded files."
    mapfile -t ENTRIES < <(grep -vE '^[[:space:]]*(#|$)' "$SRC/install-manifest.txt" | sed 's/[[:space:]]*$//')
    [[ "${#ENTRIES[@]}" -gt 0 ]] || die "The list of files is empty."
    # The dashboard is compiled code that the theme replaced: it comes back from the official archive too.
    ENTRIES+=("public/assets/")

    local entry
    for entry in "${ENTRIES[@]}"; do
        case "$entry" in
            /* | *..*) die "Refusing the unsafe path \"$entry\" in the file list." ;;
        esac
    done

    fetch_stock

    local stock_found
    stock_found="$(panel_version "$STOCK/config/app.php" 2>/dev/null || true)"
    if [[ -n "$current" && -n "$stock_found" && "$stock_found" != "$current" ]]; then
        warn "The official files are version $stock_found but your panel is $current."
        if [[ "$FORCE" != true ]]; then
            die "Use --stock-version=$current to get the matching files, or --force if you accept the risk."
        fi
    fi

    local replaced=0 removed=0
    for entry in "${ENTRIES[@]}"; do
        if [[ -e "$STOCK/${entry%/}" ]]; then
            replaced=$((replaced + 1))
        elif [[ -e "$PANEL_PATH/${entry%/}" ]]; then
            removed=$((removed + 1))
        fi
    done
    ok "Official panel ${stock_found:-$STOCK_VERSION} ready: $replaced entries to put back, $removed theme-only entries to remove"

    step "What will happen"
    info "Back up the theme files first (in $BACKUP_ROOT/uninstall-$TS), so the theme can be put back"
    info "Put the panel in maintenance mode"
    info "Put back the official files and dashboard, and remove the files only the theme has"
    info "Clear the caches, restart the queue worker and bring the panel back"
    ok "Kept as they are: servers, users, nodes, allocations, backups, databases, schedules, API keys, .env"
    warn "The theme's registration, Discord login and staff roles stop working. People who only had a staff role"
    warn "(and are not administrators) lose their admin access. Their accounts and servers are untouched."
    info "The database is not changed: the extra columns and the admin_roles table stay, and do no harm."

    if [[ "$DRY_RUN" == true ]]; then
        ok "Dry run finished, nothing was changed."
        return 0
    fi

    ask "Go back to the official panel?" || {
        info "Nothing was changed."
        exit 0
    }

    step "Backing up"
    BACKUP_DIR="$BACKUP_ROOT/uninstall-$TS"
    mkdir -p "$BACKUP_DIR"
    : >"$BACKUP_DIR/existing.txt"
    : >"$BACKUP_DIR/added.txt"
    for entry in "${ENTRIES[@]}"; do
        if [[ -e "$PANEL_PATH/${entry%/}" ]]; then
            echo "$entry" >>"$BACKUP_DIR/existing.txt"
        elif [[ -e "$STOCK/${entry%/}" ]]; then
            echo "$entry" >>"$BACKUP_DIR/added.txt"
        fi
    done
    if [[ -s "$BACKUP_DIR/existing.txt" ]]; then
        tar -czf "$BACKUP_DIR/files.tar.gz" -C "$PANEL_PATH" -T "$BACKUP_DIR/existing.txt"
    fi
    echo "$BACKUP_DIR" >"$BACKUP_ROOT/latest"
    ok "Saved in $BACKUP_DIR"

    step "Putting the official files back"
    INSTALLING=true
    trap 'on_update_error $LINENO' ERR

    if artisan down --render="errors::503" --retry=120 >/dev/null 2>&1; then
        DOWN=true
        ok "Panel in maintenance mode"
    fi

    local target
    for entry in "${ENTRIES[@]}"; do
        target="$PANEL_PATH/${entry%/}"
        rm -rf "$target"
        if [[ -e "$STOCK/${entry%/}" ]]; then
            mkdir -p "$(dirname "$target")"
            if [[ "$entry" == */ ]]; then
                mkdir -p "$target"
                cp -a "$STOCK/${entry}." "$target/"
            else
                cp -f "$STOCK/$entry" "$target"
            fi
            chown -R "$OWNER" "$target" 2>/dev/null || warn "Could not set the owner of $entry (not fatal)."
        fi
    done
    INSTALLING=false
    ok "Official files in place"

    if command -v composer >/dev/null 2>&1; then
        COMPOSER_ALLOW_SUPERUSER=1 composer dump-autoload -o -d "$PANEL_PATH" --no-interaction >/dev/null 2>&1 \
            && ok "Autoloader refreshed" \
            || warn "Could not refresh the Composer autoloader (not fatal)."
    fi

    refresh_php
    artisan queue:restart >/dev/null 2>&1 || true
    chown -R "$OWNER" "$PANEL_PATH/storage" "$PANEL_PATH/bootstrap/cache" 2>/dev/null || true
    ok "Caches cleared"

    if [[ "$DOWN" == true ]]; then
        artisan up >/dev/null 2>&1 || true
        DOWN=false
        ok "Panel is back online"
    fi

    echo ""
    ok "${BOLD}The official panel is back.${NC}"
    echo ""
    info "Do a hard refresh in your browser (Ctrl+Shift+R) to drop the cached design."
    info "The theme files are saved in $BACKUP_DIR"
    info "To put the theme back exactly as it was: bash <(curl -s ${INSTALL_URL}) --restore"
    info "Or install the latest theme again:       bash <(curl -s ${INSTALL_URL}) --update"
}

# ---------------------------------------------------------------------------------------------
# PHPMYADMIN: open a database from the panel, already signed in
# ---------------------------------------------------------------------------------------------
# env_get KEY FILE: the value of a line of an .env file, without quotes.
env_get() {
    sed -n "s/^$1=//p" "$2" | head -n1 | sed "s/^[\"']//; s/[\"']$//"
}

# env_set KEY VALUE FILE: replaces the line of an .env file, or adds it.
env_set() {
    local key="$1" value="$2" file="$3" tmp
    if grep -q "^${key}=" "$file"; then
        tmp="$(mktemp)"
        awk -v k="$key" -v v="$value" 'index($0, k "=") == 1 { print k "=" v; next } { print }' "$file" >"$tmp"
        cat "$tmp" >"$file"
        rm -f "$tmp"
    else
        if [[ -s "$file" && -n "$(tail -c1 "$file")" ]]; then
            echo >>"$file"
        fi
        printf '%s=%s\n' "$key" "$value" >>"$file"
    fi
}

# The PHP-FPM socket nginx talks to. Prints nothing and fails when there is none.
find_fpm_socket() {
    if [[ -n "${PHP_FPM_SOCK:-}" ]]; then
        echo "$PHP_FPM_SOCK"
        return 0
    fi
    local socket
    for socket in "/run/php/php${PHP_VERSION}-fpm.sock" /run/php/php*-fpm.sock; do
        if [[ -S "$socket" ]]; then
            echo "$socket"
            return 0
        fi
    done
    return 1
}

# The console (noVNC) of the VPS of Proxmox: a small relay on 127.0.0.1:8095 that the browser reaches through nginx at
# /vnc-relay/. The panel writes a one-time session for each console in <panel>/storage/app/vnc; the relay reads it and
# opens the console of Proxmox with the API token, which never reaches the browser. Safe to run again.
install_vnc_relay() {
    local assets="${SRC:-}/install-assets/vnc" sessions="${PANEL_PATH}/storage/app/vnc"
    local snippet="${NGINX_DIR}/snippets/pterodactyl-vnc.conf" vhost added=() backups=() i
    local backup_dir="${TMP:-}"
    [[ -n "$backup_dir" && -d "$backup_dir" ]] || backup_dir="$(mktemp -d)"
    if [[ ! -f "$assets/pterodactyl-vnc-relay" ]]; then
        warn "install-assets/vnc is missing from the downloaded files: the VPS console was not installed."
        return 0
    fi
    if ! command -v python3 >/dev/null 2>&1 || ! command -v nginx >/dev/null 2>&1; then
        warn "python3 or nginx was not found: the VPS console was not installed."
        return 0
    fi

    step "VPS console (noVNC)"
    install -m 755 "$assets/pterodactyl-vnc-relay" /usr/local/sbin/pterodactyl-vnc-relay
    mkdir -p "$sessions"
    chown "${WEB_USER}:${WEB_USER}" "$sessions" 2>/dev/null || warn "Could not give $sessions to ${WEB_USER} (check the web user with WEB_USER=)."
    chmod 700 "$sessions"

    cat >/etc/systemd/system/pterodactyl-vnc-relay.service <<EOF
[Unit]
Description=Pterodactyl: console (noVNC) of the VPS of Proxmox
After=network-online.target nginx.service
Wants=network-online.target

[Service]
ExecStart=/usr/bin/python3 /usr/local/sbin/pterodactyl-vnc-relay --sessions ${sessions} --listen 127.0.0.1:8095
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
EOF
    systemctl daemon-reload
    systemctl enable pterodactyl-vnc-relay.service >/dev/null 2>&1 || true
    if systemctl restart pterodactyl-vnc-relay.service; then
        ok "Console relay running. Follow it with: journalctl -fu pterodactyl-vnc-relay"
    else
        warn "The console relay did not start. See: journalctl -u pterodactyl-vnc-relay"
    fi

    # nginx: /vnc-relay/ goes to the relay, as a websocket.
    mkdir -p "${NGINX_DIR}/snippets"
    cat >"$snippet" <<'EOF'
# The console (noVNC) of the VPS: websockets handed to the relay of the panel (pterodactyl-vnc-relay).
location /vnc-relay/ {
    proxy_pass http://127.0.0.1:8095;
    proxy_http_version 1.1;
    proxy_set_header Upgrade $http_upgrade;
    proxy_set_header Connection "upgrade";
    proxy_set_header Host $host;
    proxy_set_header X-Real-IP $remote_addr;
    proxy_buffering off;
    proxy_read_timeout 3600s;
    proxy_send_timeout 3600s;
}
EOF

    local vhosts=()
    while IFS= read -r vhost; do
        [[ -n "$vhost" ]] && vhosts+=("$vhost")
    done < <(find_panel_vhosts)

    if [[ "${#vhosts[@]}" -eq 0 ]]; then
        warn "Could not find the nginx file of the panel (looked for \"root ${PANEL_PATH}/public;\" in ${NGINX_DIR})."
        warn "Add this line inside its \"server { }\" block, then reload nginx:"
        warn "    include ${snippet};"
        return 0
    fi
    for vhost in "${vhosts[@]}"; do
        if grep -qF "include ${snippet};" "$vhost"; then
            continue
        fi
        cp -p "$vhost" "$backup_dir/vnc-vhost.${#backups[@]}.bak"
        backups+=("$backup_dir/vnc-vhost.${#backups[@]}.bak")
        added+=("$vhost")
        sed -i "/^[[:space:]]*root[[:space:]]\+${PANEL_PATH//\//\\/}\/\?public;/a\\    include ${snippet//\//\\/};" "$vhost"
    done
    if ! nginx -t >/dev/null 2>&1; then
        err "nginx does not accept the console of the VPS (nginx -t):"
        nginx -t 2>&1 | sed 's/^/    /' >&2 || true
        for i in "${!added[@]}"; do
            cp -p "${backups[$i]}" "${added[$i]}"
        done
        warn "The nginx configuration was put back as it was: the VPS console is not available."
        return 0
    fi
    systemctl reload nginx >/dev/null 2>&1 || systemctl restart nginx >/dev/null 2>&1 || true
    ok "nginx hands /vnc-relay/ to the console relay"
}

# The nginx files that serve the panel (the ones with "root <panel>/public;").
find_panel_vhosts() {
    local file
    for file in "${NGINX_DIR}"/sites-available/* "${NGINX_DIR}"/conf.d/*.conf; do
        if [[ -f "$file" ]] && grep -qE "^[[:space:]]*root[[:space:]]+${PANEL_PATH}/?public;" "$file" 2>/dev/null; then
            echo "$file"
        fi
    done
}

# Installs phpMyAdmin under the panel's address (/phpmyadmin) and links it to the panel: the
# Databases page of a server then gets a button that opens the database already signed in.
# Needs the panel installed with nginx. Safe to run again: it updates phpMyAdmin.
install_phpmyadmin() {
    step "Installing phpMyAdmin"
    panel_exists || die "No Pterodactyl panel found in $PANEL_PATH."
    [[ -f "$PANEL_PATH/.env" ]] || die "$PANEL_PATH/.env is missing: the panel is not configured yet."
    command -v nginx >/dev/null 2>&1 || die "nginx was not found. phpMyAdmin is only set up with nginx."
    [[ -n "${SRC:-}" && -d "$SRC/install-assets/phpmyadmin" ]] || die "install-assets/phpmyadmin is missing from the downloaded files."
    local asset_dir="$SRC/install-assets/phpmyadmin" file
    for file in signon.php config.inc.php nginx.conf; do
        [[ -f "$asset_dir/$file" ]] || die "$file is missing from install-assets/phpmyadmin."
    done
    [[ -n "$TMP" && -d "$TMP" ]] || TMP="$(mktemp -d)"

    local panel_url url_path socket secret blowfish
    panel_url="${PANEL_URL:-$(env_get APP_URL "$PANEL_PATH/.env")}"
    panel_url="${panel_url%/}"
    [[ "$panel_url" =~ ^https?://[A-Za-z0-9._:-]+$ ]] || die "Could not read a valid APP_URL from $PANEL_PATH/.env (got \"$panel_url\")."
    url_path="/$(basename "$PMA_PATH")"
    [[ "$url_path" =~ ^/[A-Za-z0-9._-]+$ ]] || die "The phpMyAdmin folder name \"$(basename "$PMA_PATH")\" is not usable in an address."

    if ! socket="$(find_fpm_socket)"; then
        if [[ "$INSTALLING_PANEL" == true ]]; then
            socket="/run/php/php${PHP_VERSION}-fpm.sock"
        else
            die "PHP-FPM was not found (no /run/php/php*-fpm.sock). Is PHP-FPM running?"
        fi
    fi
    if [[ "$socket" =~ php([0-9]+\.[0-9]+)-fpm ]]; then
        PHP_VERSION="${BASH_REMATCH[1]}"
    fi

    if command -v apt-get >/dev/null 2>&1; then
        apt_install "php${PHP_VERSION}-mbstring" "php${PHP_VERSION}-xml" "php${PHP_VERSION}-curl" "php${PHP_VERSION}-zip" \
            "php${PHP_VERSION}-gd" "php${PHP_VERSION}-mysql" >/dev/null 2>&1 \
            || warn "Could not install the PHP extensions phpMyAdmin needs (not fatal if they are already there)."
    fi

    # --- the files ---
    local staging="$TMP/pma"
    rm -rf "$staging"
    mkdir -p "$staging"
    if [[ -n "$PMA_SOURCE" ]]; then
        if [[ -d "$PMA_SOURCE" ]]; then
            cp -a "$PMA_SOURCE/." "$staging/"
        elif [[ -f "$PMA_SOURCE" ]]; then
            tar -xzf "$PMA_SOURCE" -C "$staging" --strip-components=1 || die "Could not read $PMA_SOURCE."
        else
            die "$PMA_SOURCE does not exist."
        fi
    else
        command -v curl >/dev/null 2>&1 || die "curl is required."
        info "Downloading the latest phpMyAdmin"
        curl -fsSL --retry 3 "$PMA_DOWNLOAD_URL" -o "$TMP/pma.tar.gz" || die "Could not download $PMA_DOWNLOAD_URL"
        tar -xzf "$TMP/pma.tar.gz" -C "$staging" --strip-components=1 || die "The downloaded phpMyAdmin archive is not valid."
    fi
    [[ -f "$staging/index.php" && -d "$staging/libraries" ]] || die "The phpMyAdmin files are not valid (index.php or libraries is missing)."

    if [[ -e "$PMA_PATH" && -n "$(ls -A "$PMA_PATH" 2>/dev/null)" ]]; then
        if [[ -f "$PMA_PATH/index.php" ]] && grep -q "phpMyAdmin" "$PMA_PATH/index.php"; then
            info "phpMyAdmin is already in $PMA_PATH: updating it"
            rm -rf "${PMA_PATH:?}"
        else
            die "$PMA_PATH already exists and is not phpMyAdmin. Use PMA_PATH=/other/folder, or empty it first."
        fi
    fi
    mkdir -p "$PMA_PATH"
    cp -a "$staging/." "$PMA_PATH/"
    mkdir -p "$PMA_PATH/tmp"

    # --- the link with the panel ---
    secret="$(env_get PHPMYADMIN_SECRET "$PANEL_PATH/.env")"
    if [[ "${#secret}" -lt 16 ]]; then
        secret="$(random_string 40)"
    fi
    blowfish="$(random_string 32)"

    sed "s|__PANEL_URL__|${panel_url}|g; s|__SECRET__|${secret}|g; s|__URL_PATH__|${url_path}|g" "$asset_dir/signon.php" >"$PMA_PATH/signon.php"
    sed "s|__PANEL_URL__|${panel_url}|g; s|__BLOWFISH__|${blowfish}|g; s|__URL_PATH__|${url_path}|g; s|__TMP_DIR__|${PMA_PATH}/tmp|g" \
        "$asset_dir/config.inc.php" >"$PMA_PATH/config.inc.php"
    chown -R "${WEB_USER}:${WEB_USER}" "$PMA_PATH" 2>/dev/null || warn "Could not give $PMA_PATH to ${WEB_USER} (check the web user with WEB_USER=)."
    chmod 640 "$PMA_PATH/signon.php" "$PMA_PATH/config.inc.php"
    chmod 750 "$PMA_PATH/tmp"
    ok "phpMyAdmin files in $PMA_PATH"

    # --- nginx ---
    local snippet="${NGINX_DIR}/snippets/pterodactyl-phpmyadmin.conf" vhost added=() backups=() i
    mkdir -p "${NGINX_DIR}/snippets"
    sed "s|__URL_PATH__|${url_path}|g; s|__PMA_ROOT__|$(dirname "$PMA_PATH")|g; s|__FPM_SOCKET__|${socket}|g" "$asset_dir/nginx.conf" >"$snippet"

    local vhosts=()
    while IFS= read -r vhost; do
        [[ -n "$vhost" ]] && vhosts+=("$vhost")
    done < <(find_panel_vhosts)

    if [[ "${#vhosts[@]}" -eq 0 ]]; then
        warn "Could not find the nginx file of the panel (looked for \"root ${PANEL_PATH}/public;\" in ${NGINX_DIR})."
        warn "Add this line inside its \"server { }\" block, then reload nginx:"
        warn "    include ${snippet};"
    else
        for vhost in "${vhosts[@]}"; do
            if grep -qF "include ${snippet};" "$vhost"; then
                continue
            fi
            cp -p "$vhost" "$TMP/vhost.${#backups[@]}.bak"
            backups+=("$TMP/vhost.${#backups[@]}.bak")
            added+=("$vhost")
            sed -i "/^[[:space:]]*root[[:space:]]\+${PANEL_PATH//\//\\/}\/\?public;/a\\    include ${snippet//\//\\/};" "$vhost"
        done
        if ! nginx -t >/dev/null 2>&1; then
            err "nginx does not accept the new configuration (nginx -t):"
            nginx -t 2>&1 | sed 's/^/    /' >&2 || true
            for i in "${!added[@]}"; do
                cp -p "${backups[$i]}" "${added[$i]}"
            done
            rm -f "$snippet"
            die "The nginx configuration was put back as it was."
        fi
        systemctl reload nginx >/dev/null 2>&1 || systemctl restart nginx >/dev/null 2>&1 || true
        ok "nginx serves ${url_path}/"
    fi

    # --- the panel ---
    env_set PHPMYADMIN_URL "${panel_url}${url_path}" "$PANEL_PATH/.env"
    env_set PHPMYADMIN_SECRET "$secret" "$PANEL_PATH/.env"
    artisan config:clear >/dev/null 2>&1 || warn "php artisan config:clear did not run (not fatal)."
    ok "The panel knows about phpMyAdmin"

    echo ""
    ok "${BOLD}phpMyAdmin is installed.${NC}"
    info "Open a server, then Databases: each database has a phpMyAdmin button that signs you in."
    info "Opening ${panel_url}${url_path}/ directly sends visitors back to the panel: nobody types a password."
    warn "The database host must accept connections from this machine (Admin > Database Hosts, and MariaDB's bind-address)."
}

# The sign-in script of phpMyAdmin, written again from the latest version, with the address and the secret the panel has
# now (a panel moved to https, or a secret changed in the .env, broke the button). Nothing when phpMyAdmin is not there.
refresh_phpmyadmin_signon() {
    [[ -f "$PMA_PATH/signon.php" && -f "$PANEL_PATH/.env" && -f "$SRC/install-assets/phpmyadmin/signon.php" ]] || return 0
    local panel_url secret url_path
    panel_url="$(env_get APP_URL "$PANEL_PATH/.env")"
    panel_url="${panel_url%/}"
    secret="$(env_get PHPMYADMIN_SECRET "$PANEL_PATH/.env")"
    url_path="/$(basename "$PMA_PATH")"
    if [[ ! "$panel_url" =~ ^https?://[A-Za-z0-9._:-]+$ || "${#secret}" -lt 16 || ! "$secret" =~ ^[A-Za-z0-9]+$ || ! "$url_path" =~ ^/[A-Za-z0-9._-]+$ ]]; then
        warn "phpMyAdmin: APP_URL or PHPMYADMIN_SECRET of the .env is not usable, its sign-in script is left as it is."
        return 0
    fi
    sed "s|__PANEL_URL__|${panel_url}|g; s|__SECRET__|${secret}|g; s|__URL_PATH__|${url_path}|g" \
        "$SRC/install-assets/phpmyadmin/signon.php" >"$TMP/signon.php" || return 0
    chown "${WEB_USER}:${WEB_USER}" "$TMP/signon.php" 2>/dev/null || true
    chmod 640 "$TMP/signon.php"
    mv -f "$TMP/signon.php" "$PMA_PATH/signon.php"
    ok "phpMyAdmin sign-in script updated (panel: ${panel_url})"
}

# phpMyAdmin of a 1.x panel moved to 2.0: its nginx block may still talk to the PHP-FPM of 1.x, gone or stopped since
# (a 502). It is moved to the PHP of 2.0 when the old one is not there any more, checked by nginx -t (put back if
# refused), and its sign-in script is written again. Nothing when phpMyAdmin is not installed.
v2_phpmyadmin() {
    local snippet="${NGINX_DIR}/snippets/pterodactyl-phpmyadmin.conf" socket version="${V2_PHP_VERSION:-}" run="${PHP_FPM_RUN:-/run/php}"
    [[ -f "$snippet" ]] || return 0
    socket="$(grep -oE 'unix:[^;[:space:]]+' "$snippet" | head -n 1)"
    socket="${socket#unix:}"
    if [[ -n "$version" && -S "${run}/php${version}-fpm.sock" && ( -z "$socket" || ! -S "$socket" ) ]]; then
        if command -v apt-get >/dev/null 2>&1; then
            apt_install "php${version}-mbstring" "php${version}-xml" "php${version}-curl" "php${version}-zip" \
                "php${version}-gd" "php${version}-mysql" >/dev/null 2>&1 || true
        fi
        cp -p "$snippet" "$TMP/pma-snippet.bak"
        sed -i -E "s#php[0-9]+\.[0-9]+-fpm\.sock#php${version}-fpm.sock#g" "$snippet"
        if nginx -t >/dev/null 2>&1; then
            systemctl reload nginx >/dev/null 2>&1 || true
            ok "phpMyAdmin talks to PHP ${version}"
        else
            cp -p "$TMP/pma-snippet.bak" "$snippet"
            warn "phpMyAdmin: nginx refused PHP ${version}, its configuration was left as it was."
        fi
    fi
    refresh_phpmyadmin_signon
}

run_phpmyadmin_install() {
    step "phpMyAdmin"
    panel_exists || die "No Pterodactyl panel found in $PANEL_PATH. If it is somewhere else, add --path=/your/panel/folder"
    command -v nginx >/dev/null 2>&1 || die "nginx was not found. phpMyAdmin is only set up with nginx."
    # 1.x: the theme's route. 2.0: the extension mi-pma.
    [[ -f "$PANEL_PATH/routes/phpmyadmin.php" || -f "$PANEL_PATH/extensions/mi-pma/extension.json" ]] \
        || die "This panel does not have the theme yet, so it cannot use phpMyAdmin. Run it with --update first."
    OWNER="$(stat -c '%U:%G' "$PANEL_PATH/artisan" 2>/dev/null || echo root:root)"
    # PHP is only used to clear the panel's configuration cache, so a missing "php" is not fatal.
    if ! command -v "$PHP_BIN" >/dev/null 2>&1 && command -v "php${PHP_VERSION}" >/dev/null 2>&1; then
        PHP_BIN="php${PHP_VERSION}"
    fi

    step "Getting the files"
    fetch_source

    step "What will happen"
    info "Download phpMyAdmin and put it in $PMA_PATH (served at /$(basename "$PMA_PATH") on the panel's address)"
    info "Add its sign-in script, and an include line in the panel's nginx file (checked with nginx -t, undone if refused)"
    info "Tell the panel where it is (PHPMYADMIN_URL and PHPMYADMIN_SECRET in $PANEL_PATH/.env)"
    ok "Nothing else changes: no database, no existing file of the panel"

    if [[ "$DRY_RUN" == true ]]; then
        ok "Dry run finished, nothing was changed."
        return 0
    fi

    ask "Continue?" || {
        info "Nothing was changed."
        exit 0
    }
    install_phpmyadmin
}

# ---------------------------------------------------------------------------------------------
# DATABASE HOST: MariaDB on this machine, added to the panel
# ---------------------------------------------------------------------------------------------
# The command comes from Admin > Database Hosts > "Create a host automatically" (a token valid one hour). It installs
# MariaDB if it is not there, lets it listen on the network, creates a user that can create the databases of the
# servers (a random password, never shown), then sends the address and the password to the panel, which saves the host
# once it can connect to it.
run_database_host_install() {
    step "Database host (MariaDB)"
    local panel="${WINGS_PANEL_URL%/}" client service dir password address sql response code body
    [[ "$panel" =~ ^https?://[A-Za-z0-9._:-]+$ ]] || die "--panel-url= is missing or wrong: copy the whole command from Admin > Database Hosts."
    [[ "$DB_TOKEN" =~ ^[A-Za-z0-9]{48}$ ]] || die "--db-token= is missing or wrong: copy the whole command from Admin > Database Hosts."
    [[ "$DB_USER" =~ ^[a-z][a-z0-9_]{2,31}$ ]] || die "--db-user= is missing or wrong: copy the whole command from Admin > Database Hosts."
    command -v curl >/dev/null 2>&1 || die "curl is needed."

    if [[ "$DRY_RUN" == true ]]; then
        info "Install MariaDB if needed, listen on port 3306, create the user ${DB_USER}, add the host to ${panel}"
        ok "Dry run finished, nothing was changed."
        return 0
    fi

    if command -v mariadb >/dev/null 2>&1 || command -v mysql >/dev/null 2>&1; then
        ok "MariaDB (or MySQL) is already installed"
    else
        command -v apt-get >/dev/null 2>&1 || die "MariaDB is not installed and this is not Debian or Ubuntu: install MariaDB, then run the command again."
        info "Installing MariaDB"
        { apt-get update -qq && apt_install mariadb-server; } >/dev/null 2>&1 || die "MariaDB could not be installed (apt-get install mariadb-server)."
        ok "MariaDB installed"
    fi

    dir=/etc/mysql/mariadb.conf.d
    [[ -d "$dir" ]] || dir=/etc/mysql/conf.d
    mkdir -p "$dir"
    printf '[mysqld]\nbind-address=0.0.0.0\n' >"$dir/99-pterodactyl-databases.cnf"
    service=mariadb
    systemctl list-unit-files mariadb.service >/dev/null 2>&1 || service=mysql
    systemctl enable "$service" >/dev/null 2>&1 || true
    systemctl restart "$service" || die "MariaDB did not restart (systemctl status ${service})."
    ok "MariaDB listens on the network (port 3306)"

    # Letters and digits only: it goes into SQL and JSON without quoting problems.
    # tr is stopped by head once it has 40 characters (SIGPIPE): with pipefail that failure ended the script there,
    # silently, before the user was created. It is not a failure here.
    password="$( (LC_ALL=C tr -dc 'A-Za-z0-9' </dev/urandom || true) | head -c 40)"
    [[ "${#password}" -eq 40 ]] || die "No random password could be made (/dev/urandom)."
    client=mariadb
    command -v mariadb >/dev/null 2>&1 || client=mysql
    sql="CREATE USER IF NOT EXISTS '${DB_USER}'@'%' IDENTIFIED BY '${password}'; ALTER USER '${DB_USER}'@'%' IDENTIFIED BY '${password}'; GRANT ALL PRIVILEGES ON *.* TO '${DB_USER}'@'%' WITH GRANT OPTION; FLUSH PRIVILEGES;"
    "$client" -u root <<<"$sql" || die "The user could not be created: MariaDB refused root (if root has a password, put it in /root/.my.cnf, then run the command again)."
    ok "User ${DB_USER} created"

    if command -v ufw >/dev/null 2>&1 && ufw status 2>/dev/null | grep -q "Status: active"; then
        ufw allow 3306/tcp >/dev/null && ok "Firewall: port 3306 opened"
    fi

    # The address of this machine (the one its traffic leaves from); the form of the panel can give another one.
    address="$(ip -4 route get 1.1.1.1 2>/dev/null | grep -oE 'src [0-9.]+' | awk '{print $2}' | head -n 1 || true)"
    [[ -n "$address" ]] || address="$(hostname -I 2>/dev/null | awk '{print $1}' || true)"
    [[ -n "$address" ]] || address="127.0.0.1"

    info "Adding the host to the panel (${panel})"
    # The password goes on the standard input, never on a command line other users could read.
    response="$(printf '{"token":"%s","address":"%s","password":"%s"}' "$DB_TOKEN" "$address" "$password" \
        | curl -sS -m 60 -X POST -H 'Content-Type: application/json' -H 'Accept: application/json' --data-binary @- \
            -w '\n%{http_code}' "${panel}/api/mi-install/database-host")" \
        || die "The panel could not be reached at ${panel}."
    code="${response##*$'\n'}"
    body="${response%$'\n'*}"
    if [[ "$code" == "200" ]]; then
        ok "${BOLD}The database host is ready:${NC} $(printf '%s' "$body" | grep -oE '"name":"[^"]*"' | cut -d'"' -f4 || true) (${address}:3306)"
        info "Servers can now get databases (their Databases page)."
    else
        err "The panel refused the host (HTTP ${code}):"
        printf '%s\n' "$body" | grep -oE '"(error|message)":"[^"]*"' | cut -d'"' -f4 | sed 's/^/    /' >&2 || true
        die "MariaDB is installed and the user exists; fix the problem above, make a new command in Admin > Database Hosts and run it again."
    fi
}

# ---------------------------------------------------------------------------------------------
# WEB HOSTING: the agent that connects the domains of the websites to their containers
# ---------------------------------------------------------------------------------------------
# On the machine of Wings. The agent (install-assets/web) asks the panel which domains go to which container, writes the
# Nginx sites and gets the certificates. The images of the sites are built here, in the background: it takes minutes.
install_web_hosting() {
    local assets="${SRC:-}/install-assets/web"
    local state=/var/lib/pterodactyl-web
    if [[ ! -f "$assets/pterodactyl-web-agent" ]]; then
        warn "install-assets/web is missing from the downloaded files: web hosting was not installed."
        return 0
    fi
    if [[ ! -f /etc/pterodactyl/config.yml ]]; then
        info "Wings is not configured on this machine: web hosting is installed on the machines of Wings, with --web."
        return 0
    fi
    local tool
    for tool in nginx docker systemctl python3; do
        if ! command -v "$tool" >/dev/null 2>&1; then
            warn "$tool was not found: web hosting was not installed on this machine. Install it (apt install $tool), then run this again with --web."
            return 0
        fi
    done
    if [[ ! -d "$NGINX_DIR/sites-enabled" ]]; then
        warn "$NGINX_DIR/sites-enabled was not found: web hosting needs the Nginx of Debian or Ubuntu."
        return 0
    fi

    step "Web hosting"
    if ! command -v certbot >/dev/null 2>&1; then
        info "Installing certbot"
        apt-get update -qq >/dev/null 2>&1 || true
        if ! apt_install certbot; then
            warn "certbot could not be installed: the sites will stay in plain HTTP."
        fi
    fi

    mkdir -p "$state/html" "$state/acme" /etc/letsencrypt/renewal-hooks/deploy
    install -m 755 "$assets/pterodactyl-web-agent" /usr/local/sbin/pterodactyl-web-agent
    install -m 644 "$assets/__site_down.html" "$state/html/__site_down.html"
    chmod 755 "$state" "$state/html" "$state/acme"

    # A renewed certificate is only used by Nginx after a reload.
    cat >/etc/letsencrypt/renewal-hooks/deploy/ptero-web-reload.sh <<'EOF'
#!/bin/sh
nginx -s reload
EOF
    chmod 755 /etc/letsencrypt/renewal-hooks/deploy/ptero-web-reload.sh

    cat >/etc/systemd/system/pterodactyl-web-agent.service <<'EOF'
[Unit]
Description=Pterodactyl websites: domains, certificates and ports
After=network-online.target nginx.service docker.service wings.service
Wants=network-online.target
ConditionPathExists=/etc/pterodactyl/config.yml

[Service]
ExecStart=/usr/bin/python3 /usr/local/sbin/pterodactyl-web-agent
Restart=always
RestartSec=10

[Install]
WantedBy=multi-user.target
EOF

    rm -rf "$state/image"
    cp -r "$assets/image" "$state/image"

    cat >/usr/local/sbin/pterodactyl-web-images <<'EOF'
#!/usr/bin/env bash
# Builds the images of the websites, one per PHP version. Written by install.sh: changes here are replaced.
context=/var/lib/pterodactyl-web/image
code=0
for version in 8.4 8.3 8.2 8.1; do
    echo "PHP $version"
    docker build --pull --build-arg "PHP_VERSION=$version" -t "modern-indigo/web:php$version" "$context" || code=1
done
exit "$code"
EOF
    chmod 755 /usr/local/sbin/pterodactyl-web-images

    cat >/etc/systemd/system/pterodactyl-web-images.service <<'EOF'
[Unit]
Description=Build the images of the Pterodactyl websites
After=docker.service network-online.target

[Service]
Type=oneshot
ExecStart=/usr/local/sbin/pterodactyl-web-images
StandardOutput=append:/var/lib/pterodactyl-web/images.log
StandardError=append:/var/lib/pterodactyl-web/images.log
EOF

    systemctl daemon-reload
    systemctl enable pterodactyl-web-agent.service >/dev/null 2>&1 || true
    if systemctl restart pterodactyl-web-agent.service; then
        ok "Web agent running"
    else
        warn "The web agent did not start. See: journalctl -u pterodactyl-web-agent"
    fi

    # Built again only when the files of the image changed, or when an image is missing.
    local hash missing=false version
    hash="$(cd "$state/image" && find . -type f -print0 | sort -z | xargs -0 sha256sum | sha256sum | cut -d' ' -f1)"
    for version in 8.4 8.3 8.2 8.1; do
        docker image inspect "modern-indigo/web:php$version" >/dev/null 2>&1 || missing=true
    done
    if [[ "$missing" == true || "$(cat "$state/image.sha" 2>/dev/null)" != "$hash" ]]; then
        echo "$hash" >"$state/image.sha"
        systemctl start --no-block pterodactyl-web-images.service
        info "The images of the sites are building in the background, for a few minutes. Follow it in $state/images.log"
    else
        ok "Images of the sites up to date"
    fi
}

# ---------------------------------------------------------------------------------------------
# Email: the mail server of the panel (docker-mailserver and Roundcube), driven by its agent
# ---------------------------------------------------------------------------------------------
# Installs or updates the agent. With no key given, only refreshes an agent that is already installed.
install_mail_agent() {
    local assets="${SRC:-}/install-assets/mail" config=/etc/pterodactyl-mail/agent.json
    if [[ ! -f "$assets/pterodactyl-mail-agent" ]]; then
        warn "install-assets/mail is missing from the downloaded files: the mail server was not installed."
        return 0
    fi
    if [[ -z "$MAIL_TOKEN" && ! -f "$config" ]]; then
        return 0
    fi

    step "Mail server"
    if [[ -n "$MAIL_TOKEN" ]]; then
        [[ "$MAIL_TOKEN" =~ ^pml_[a-f0-9]{48}$ ]] || die "The key does not look right: copy the whole command from the admin, page Email."
        [[ "$WINGS_PANEL_URL" =~ ^https?://[^[:space:]\"\'\\]+$ ]] || die "Give the address of the panel: --panel-url=https://panel.example.com"
        mkdir -p /etc/pterodactyl-mail
        chmod 700 /etc/pterodactyl-mail
        printf '{"panel": "%s", "token": "%s"}\n' "${WINGS_PANEL_URL%/}" "$MAIL_TOKEN" >"$config"
        chmod 600 "$config"
    fi

    mkdir -p /opt/pterodactyl-mail /var/lib/pterodactyl-mail/acme /etc/letsencrypt/renewal-hooks/deploy
    chmod 700 /opt/pterodactyl-mail
    chmod 755 /var/lib/pterodactyl-mail /var/lib/pterodactyl-mail/acme
    install -m 755 "$assets/pterodactyl-mail-agent" /usr/local/sbin/pterodactyl-mail-agent

    # A renewed certificate is used by Nginx after a reload; docker-mailserver sees it by itself.
    cat >/etc/letsencrypt/renewal-hooks/deploy/ptero-mail-reload.sh <<'EOF'
#!/bin/sh
nginx -s reload
EOF
    chmod 755 /etc/letsencrypt/renewal-hooks/deploy/ptero-mail-reload.sh

    cat >/etc/systemd/system/pterodactyl-mail-agent.service <<'EOF'
[Unit]
Description=Pterodactyl mail server: mailboxes, DKIM, certificates and webmail
After=network-online.target nginx.service docker.service
Wants=network-online.target
ConditionPathExists=/etc/pterodactyl-mail/agent.json

[Service]
ExecStart=/usr/bin/python3 /usr/local/sbin/pterodactyl-mail-agent
Restart=always
RestartSec=10

[Install]
WantedBy=multi-user.target
EOF

    # The ports of the mail server, when a firewall is on.
    if command -v ufw >/dev/null 2>&1 && ufw status 2>/dev/null | grep -q "Status: active"; then
        local port
        for port in 25 465 587 993; do
            ufw allow "$port/tcp" >/dev/null 2>&1 || true
        done
        ok "Ports 25, 465, 587 and 993 opened in ufw"
    fi

    systemctl daemon-reload
    systemctl enable pterodactyl-mail-agent.service >/dev/null 2>&1 || true
    if systemctl restart pterodactyl-mail-agent.service; then
        ok "Mail agent running. Follow it with: journalctl -fu pterodactyl-mail-agent"
    else
        warn "The mail agent did not start. See: journalctl -u pterodactyl-mail-agent"
    fi
}

run_mail_install() {
    [[ -n "$MAIL_TOKEN" ]] || die "Give the key made in the admin, page Email: --mail-token=pml_..."
    [[ -n "$WINGS_PANEL_URL" ]] || die "Give the address of the panel: --panel-url=https://panel.example.com"

    step "Getting the files"
    fetch_source

    step "Checking this machine"
    local tool missing=false
    for tool in docker nginx systemctl python3 openssl; do
        if command -v "$tool" >/dev/null 2>&1; then
            ok "$tool"
        else
            err "$tool was not found"
            missing=true
        fi
    done
    if ! docker compose version >/dev/null 2>&1 && ! command -v docker-compose >/dev/null 2>&1; then
        err "Docker Compose was not found (docker compose)"
        missing=true
    fi
    [[ -d /etc/nginx/sites-enabled ]] || { err "/etc/nginx/sites-enabled was not found: the mail server needs the Nginx of Debian or Ubuntu"; missing=true; }
    [[ "$missing" == true ]] && die "Install what is missing, then run this again."

    local busy=""
    for port in 25 465 587 993; do
        if ss -ltnH "sport = :$port" 2>/dev/null | grep -q .; then
            busy="$busy $port"
        fi
    done
    if [[ -n "$busy" ]]; then
        warn "These ports are already used on this machine:$busy. Stop what uses them (often exim4 or postfix: systemctl disable --now exim4 postfix), or the mail server cannot start."
    fi

    step "What will happen"
    info "Install the mail agent: it runs docker-mailserver (SMTP, IMAP, spam filter, DKIM) and Roundcube (webmail) in Docker"
    info "It writes its own Nginx site (ptero-mail.conf) for the webmail, and asks Let's Encrypt for the certificates"
    info "The mailboxes come from the panel: nothing to set here"
    ok "The panel, Wings and the websites are not touched"

    if [[ "$DRY_RUN" == true ]]; then
        ok "Dry run finished, nothing was changed."
        return 0
    fi

    ask "Continue?" || {
        info "Nothing was changed."
        exit 0
    }

    if ! command -v certbot >/dev/null 2>&1; then
        info "Installing certbot"
        apt-get update -qq >/dev/null 2>&1 || true
        apt_install certbot || die "certbot could not be installed."
    fi
    install_mail_agent
    echo ""
    info "The first start downloads the images of the mail server and of the webmail: allow a few minutes."
    info "Its state shows in the admin, page Email."
}

# Installs (or starts again) only the console relay of the VPS, without updating the panel.
run_console_install() {
    panel_exists || die "No panel was found in ${PANEL_PATH} (give its folder with --path=)."
    step "Getting the files"
    fetch_source
    install_vnc_relay
    if systemctl is-active --quiet pterodactyl-vnc-relay.service; then
        ok "${BOLD}The VPS console is ready.${NC} Reload the page of a VPS in the panel."
    else
        err "The console relay is not running. What it says:"
        journalctl -u pterodactyl-vnc-relay -n 20 --no-pager 2>/dev/null | sed 's/^/    /' >&2 || true
    fi
}

run_web_install() {
    step "Getting the files"
    fetch_source

    step "What will happen"
    info "Install the web agent: it writes its own Nginx sites (ptero-web-*.conf), tested before each reload"
    info "Install certbot if needed, and build the images of the sites in the background"
    ok "The sites of the panel and of phpMyAdmin are not touched"

    if [[ "$DRY_RUN" == true ]]; then
        ok "Dry run finished, nothing was changed."
        return 0
    fi

    ask "Continue?" || {
        info "Nothing was changed."
        exit 0
    }
    install_web_hosting
}

# ---------------------------------------------------------------------------------------------
# System checks for a new install
# ---------------------------------------------------------------------------------------------
OS_ID=""
OS_VERSION=""
OS_CODENAME=""

detect_os() {
    [[ -f "$OS_RELEASE_FILE" ]] || die "Cannot tell which system this is ($OS_RELEASE_FILE is missing)."
    # shellcheck source=/dev/null
    OS_ID="$(. "$OS_RELEASE_FILE" && echo "${ID:-}")"
    # shellcheck source=/dev/null
    OS_VERSION="$(. "$OS_RELEASE_FILE" && echo "${VERSION_ID:-}")"
    # shellcheck source=/dev/null
    OS_CODENAME="$(. "$OS_RELEASE_FILE" && echo "${VERSION_CODENAME:-}")"

    case "${OS_ID}:${OS_VERSION}" in
        ubuntu:22.04 | ubuntu:24.04 | debian:11 | debian:12) ;;
        *)
            err "${OS_ID} ${OS_VERSION} is not supported for a new install."
            die "Supported: Ubuntu 22.04 and 24.04, Debian 11 and 12. On another system, install the panel first by hand, then run this with --update."
            ;;
    esac
    info "System: ${OS_ID} ${OS_VERSION}"
}

is_ip_address() {
    [[ "$1" =~ ^[0-9]+\.[0-9]+\.[0-9]+\.[0-9]+$ ]]
}

apt_install() {
    DEBIAN_FRONTEND=noninteractive apt-get install -y -qq "$@"
}

# ffmpeg, for the converter of "My files" (pictures, videos and sounds into another format). Not fatal: without it
# the converter is simply not offered.
install_ffmpeg() {
    command -v ffmpeg >/dev/null 2>&1 && return 0
    command -v apt-get >/dev/null 2>&1 || { warn "ffmpeg is not installed: the converter of My files stays off."; return 0; }
    info "Installing ffmpeg (the converter of My files)"
    if { apt-get update -qq && apt_install ffmpeg; } >/dev/null 2>&1; then
        ok "ffmpeg installed"
    else
        warn "ffmpeg could not be installed: the converter of My files stays off (apt-get install ffmpeg)."
    fi
}

# ---------------------------------------------------------------------------------------------
# NEW PANEL install
# ---------------------------------------------------------------------------------------------
gather_panel_answers() {
    local detected_ip detected_tz
    detected_ip="$(hostname -I 2>/dev/null | awk '{print $1}')"
    detected_tz="$(timedatectl show -p Timezone --value 2>/dev/null || cat /etc/timezone 2>/dev/null || echo UTC)"

    step "Your details"
    prompt FQDN "Domain or IP address of the panel (for example panel.example.com)" "${detected_ip:-localhost}"
    prompt ADMIN_EMAIL "Your email address" ""
    prompt ADMIN_USER "Username of the first administrator" "admin"
    prompt ADMIN_FIRST "First name" "Admin"
    prompt ADMIN_LAST "Last name" "User"
    prompt TIMEZONE "Timezone" "${detected_tz:-UTC}"
    if [[ -z "$ADMIN_PASSWORD" ]]; then
        prompt ADMIN_PASSWORD "Administrator password (leave empty for a random one)" "" secret
    fi

    [[ "$FQDN" =~ ^[A-Za-z0-9]([A-Za-z0-9.-]*[A-Za-z0-9])?$ ]] || die "\"$FQDN\" is not a valid domain or IP address."
    [[ "$ADMIN_EMAIL" =~ ^[^[:space:]@]+@[^[:space:]@]+\.[^[:space:]@]+$ ]] || die "A valid email address is required (--email=you@example.com)."
    [[ "$ADMIN_USER" =~ ^[a-z0-9][a-z0-9_.-]*[a-z0-9]$ && "${#ADMIN_USER}" -ge 3 ]] || die "The username must be 3+ characters: lowercase letters, digits, dots, dashes and underscores."
    [[ "$TIMEZONE" =~ ^[A-Za-z0-9_/+-]+$ ]] || die "\"$TIMEZONE\" is not a valid timezone."
    if [[ -n "$ADMIN_PASSWORD" && "${#ADMIN_PASSWORD}" -lt 8 ]]; then
        die "The administrator password must be at least 8 characters."
    fi

    if is_ip_address "$FQDN" || [[ "$FQDN" == "localhost" ]]; then
        if [[ "$SSL_MODE" == "yes" ]]; then
            die "An SSL certificate needs a domain name, not an IP address."
        fi
        SSL_MODE="no"
    fi
}

install_packages() {
    step "Installing the web server, PHP, database and Redis"
    export DEBIAN_FRONTEND=noninteractive
    apt-get update -qq
    apt_install ca-certificates curl gnupg tar unzip git openssl cron
    apt_install ffmpeg || warn "ffmpeg could not be installed: the converter of My files stays off."

    if [[ "$OS_ID" == "ubuntu" ]]; then
        apt_install software-properties-common
        LC_ALL=C.UTF-8 add-apt-repository -y ppa:ondrej/php >/dev/null
    else
        apt_install apt-transport-https lsb-release
        curl -fsSL -o "$TMP/sury-keyring.deb" https://packages.sury.org/debsuryorg-archive-keyring.deb
        dpkg -i "$TMP/sury-keyring.deb" >/dev/null
        echo "deb [signed-by=/usr/share/keyrings/deb.sury.org-php.gpg] https://packages.sury.org/php/ ${OS_CODENAME} main" >"${APT_SOURCES_DIR}/php.list"
    fi
    apt-get update -qq

    apt_install "php${PHP_VERSION}" "php${PHP_VERSION}-cli" "php${PHP_VERSION}-common" "php${PHP_VERSION}-fpm" \
        "php${PHP_VERSION}-gd" "php${PHP_VERSION}-mysql" "php${PHP_VERSION}-mbstring" "php${PHP_VERSION}-bcmath" \
        "php${PHP_VERSION}-xml" "php${PHP_VERSION}-curl" "php${PHP_VERSION}-zip" \
        mariadb-server nginx redis-server
    PHP_BIN="php${PHP_VERSION}"

    systemctl enable --now mariadb redis-server "php${PHP_VERSION}-fpm" >/dev/null 2>&1 || true
    ok "Packages installed (PHP ${PHP_VERSION}, MariaDB, nginx, Redis)"

    if [[ ! -x "$COMPOSER_BIN" ]]; then
        curl -fsSL https://getcomposer.org/installer | "$PHP_BIN" -- --install-dir="$(dirname "$COMPOSER_BIN")" --filename="$(basename "$COMPOSER_BIN")" >/dev/null
    fi
    ok "Composer ready"
}

create_database() {
    step "Creating the database"
    DB_PASSWORD="$(random_string 32)"

    local existing_db existing_user
    existing_db="$(mysql -u root -Nse "SHOW DATABASES LIKE '${DB_NAME}'" 2>/dev/null || true)"
    existing_user="$(mysql -u root -Nse "SELECT User FROM mysql.user WHERE User='${DB_USER}' AND Host='127.0.0.1'" 2>/dev/null || true)"

    if [[ "$RESUMING" == true ]]; then
        # Left over by an install of ours that did not finish, so it holds nothing worth keeping.
        mysql -u root -e "DROP DATABASE IF EXISTS \`${DB_NAME}\`;"
    else
        [[ -z "$existing_db" ]] || die "A database named \"${DB_NAME}\" already exists on this server. Rename or drop it first, or install the panel by hand and use --update."
        [[ -z "$existing_user" ]] || die "A MySQL user named \"${DB_USER}\" already exists on this server. Remove it first, or install the panel by hand and use --update."
    fi

    mysql -u root -e "CREATE USER IF NOT EXISTS '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_PASSWORD}';"
    mysql -u root -e "ALTER USER '${DB_USER}'@'127.0.0.1' IDENTIFIED BY '${DB_PASSWORD}';"
    mysql -u root -e "CREATE DATABASE \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
    mysql -u root -e "GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'127.0.0.1' WITH GRANT OPTION; FLUSH PRIVILEGES;"
    ok "Database ${DB_NAME} and user ${DB_USER} created"
}

place_panel_files() {
    step "Installing the panel files"
    mkdir -p "$PANEL_PATH"
    # Everything from the repository, without folders that are only useful for development.
    (cd "$SRC" && tar cf - --exclude=./node_modules --exclude=./vendor --exclude=./.git --exclude=./.env --exclude=./install-assets --exclude=./docs --exclude='./public/assets/*.js' .) \
        | (cd "$PANEL_PATH" && tar xf -)
    mkdir -p "$PANEL_PATH/storage/app" "$PANEL_PATH/storage/framework/cache" "$PANEL_PATH/storage/framework/sessions" \
        "$PANEL_PATH/storage/framework/views" "$PANEL_PATH/storage/logs" "$PANEL_PATH/bootstrap/cache" "$PANEL_PATH/public/assets"
    chmod -R 755 "$PANEL_PATH/storage" "$PANEL_PATH/bootstrap/cache"
    [[ -f "$PANEL_PATH/.env.example" ]] || die "The downloaded files are not a Pterodactyl panel (.env.example is missing)."
    cp "$PANEL_PATH/.env.example" "$PANEL_PATH/.env"
    write_theme_marker
    ok "Files placed in $PANEL_PATH"
}

install_php_dependencies() {
    step "Installing the PHP dependencies (Composer)"
    (cd "$PANEL_PATH" && COMPOSER_ALLOW_SUPERUSER=1 "$PHP_BIN" "$COMPOSER_BIN" install --no-dev --optimize-autoloader --no-interaction)
    ok "Dependencies installed"
}

configure_panel() {
    step "Configuring the panel"
    artisan key:generate --force
    # --telemetry=0 turns anonymous telemetry off. The text "false" would not: the panel reads it as true.
    artisan p:environment:setup \
        --author="$ADMIN_EMAIL" --url="$PANEL_URL" --timezone="$TIMEZONE" \
        --cache=redis --session=redis --queue=redis \
        --redis-host=127.0.0.1 --redis-pass=null --redis-port=6379 \
        --settings-ui=true --telemetry=0
    artisan p:environment:database \
        --host=127.0.0.1 --port=3306 --database="$DB_NAME" --username="$DB_USER" --password="$DB_PASSWORD"
    ok "Environment configured"

    step "Creating the tables and the first administrator"
    artisan migrate --seed --force
    if [[ -z "$ADMIN_PASSWORD" ]]; then
        ADMIN_PASSWORD="$(random_string 20)"
        GENERATED_PASSWORD=true
    fi
    artisan p:user:make --email="$ADMIN_EMAIL" --username="$ADMIN_USER" --name-first="$ADMIN_FIRST" --name-last="$ADMIN_LAST" \
        --password="$ADMIN_PASSWORD" --admin=1
    ok "Administrator ${ADMIN_USER} created"
}

compile_dashboard() {
    step "Compiling the dashboard (a few minutes)"
    ensure_swap
    export NODE_OPTIONS="${NODE_OPTIONS:---max-old-space-size=3072}"
    (cd "$PANEL_PATH" && yarn install --network-timeout 600000 && NODE_ENV=production yarn run build:production)
    ok "Dashboard compiled"
}

setup_services() {
    step "Setting up the services"
    chown -R "${WEB_USER}:${WEB_USER}" "$PANEL_PATH"

    cat >"${CRON_DIR}/pterodactyl" <<EOF
* * * * * ${WEB_USER} /usr/bin/${PHP_BIN} ${PANEL_PATH}/artisan schedule:run >> /dev/null 2>&1
EOF
    chmod 644 "${CRON_DIR}/pterodactyl"

    cat >"${SYSTEMD_DIR}/pteroq.service" <<EOF
# Pterodactyl Queue Worker File
# ----------------------------------

[Unit]
Description=Pterodactyl Queue Worker
After=redis-server.service

[Service]
# On some systems the user and group might be different.
# Some systems use \`apache\` or \`nginx\` as the user and group.
User=${WEB_USER}
Group=${WEB_USER}
Restart=always
ExecStart=/usr/bin/${PHP_BIN} ${PANEL_PATH}/artisan queue:work --queue=high,standard,low --sleep=3 --tries=3
StartLimitInterval=180
StartLimitBurst=30
RestartSec=5s

[Install]
WantedBy=multi-user.target
EOF
    systemctl daemon-reload
    systemctl enable --now pteroq.service >/dev/null 2>&1 || warn "Could not start the queue worker (pteroq). Check: systemctl status pteroq"
    ok "Scheduler (cron) and queue worker (pteroq) installed"
}

write_nginx_config() {
    step "Setting up the web server"
    mkdir -p "${NGINX_DIR}/sites-available" "${NGINX_DIR}/sites-enabled"
    rm -f "${NGINX_DIR}/sites-enabled/default"

    cat >"${NGINX_DIR}/sites-available/pterodactyl.conf" <<'NGINX'
server {
    listen 80;
    server_name __FQDN__;

    root __PANEL_PATH__/public;
    index index.html index.htm index.php;
    charset utf-8;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    access_log off;
    error_log  /var/log/nginx/pterodactyl.app-error.log error;

    # allow larger file uploads and longer script runtimes
    client_max_body_size 100m;
    client_body_timeout 120s;

    sendfile off;

    location ~ \.php$ {
        fastcgi_split_path_info ^(.+\.php)(/.+)$;
        fastcgi_pass unix:/run/php/php__PHP_VERSION__-fpm.sock;
        fastcgi_index index.php;
        include fastcgi_params;
        fastcgi_param PHP_VALUE "upload_max_filesize = 100M \n post_max_size=100M";
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_param HTTP_PROXY "";
        fastcgi_intercept_errors off;
        fastcgi_buffer_size 16k;
        fastcgi_buffers 4 16k;
        fastcgi_connect_timeout 300;
        fastcgi_send_timeout 300;
        fastcgi_read_timeout 300;
    }

    location ~ /\.ht {
        deny all;
    }
}
NGINX
    sed -i "s|__FQDN__|${FQDN}|g; s|__PANEL_PATH__|${PANEL_PATH}|g; s|__PHP_VERSION__|${PHP_VERSION}|g" "${NGINX_DIR}/sites-available/pterodactyl.conf"
    ln -sf "${NGINX_DIR}/sites-available/pterodactyl.conf" "${NGINX_DIR}/sites-enabled/pterodactyl.conf"

    nginx -t || die "The web server configuration is not valid (see above)."
    systemctl restart nginx
    ok "nginx serves ${FQDN}"

    if command -v ufw >/dev/null 2>&1 && ufw status 2>/dev/null | grep -q "Status: active"; then
        ufw allow 80/tcp >/dev/null 2>&1 || true
        ufw allow 443/tcp >/dev/null 2>&1 || true
        ok "Firewall: ports 80 and 443 opened"
    fi
}

setup_ssl() {
    PANEL_URL="http://${FQDN}"
    if [[ "$SSL_MODE" == "no" ]]; then
        return 0
    fi
    step "Getting a free SSL certificate (Let's Encrypt)"
    apt_install certbot python3-certbot-nginx
    if certbot --nginx --redirect --non-interactive --agree-tos -m "$ADMIN_EMAIL" -d "$FQDN"; then
        PANEL_URL="https://${FQDN}"
        ok "SSL certificate installed"
    else
        warn "Could not get a certificate. Make sure ${FQDN} points to this server and port 80 is open."
        warn "The panel works over http for now. Once the DNS is right, run: certbot --nginx -d ${FQDN}"
    fi
}

save_credentials() {
    local pma_line=""
    if [[ -f "$PMA_PATH/signon.php" ]]; then
        pma_line="phpMyAdmin:  ${PANEL_URL}/$(basename "$PMA_PATH")/  (open it from the Databases page of a server)"
    fi
    (
        umask 077
        cat >"$CREDENTIALS_FILE" <<EOF
Pterodactyl panel - saved by the installer on $(date)

Panel:       ${PANEL_URL}
Admin login: ${ADMIN_USER}  (${ADMIN_EMAIL})
Password:    ${ADMIN_PASSWORD}

Database:    ${DB_NAME} / user ${DB_USER} / password ${DB_PASSWORD}
Panel files: ${PANEL_PATH}
${pma_line}

Delete this file once you have noted these details.
EOF
    )
    chmod 600 "$CREDENTIALS_FILE"
}

run_panel_install() {
    local marker="$PANEL_PATH/.install-incomplete"

    if panel_exists && [[ ! -f "$marker" ]]; then
        die "A panel is already installed in $PANEL_PATH. To update it with this theme, run without --panel (or with --update)."
    fi
    if [[ -e "$PANEL_PATH" && ! -f "$marker" && -n "$(ls -A "$PANEL_PATH" 2>/dev/null)" ]]; then
        die "$PANEL_PATH already exists and is not empty. Use another folder with --path=, or empty it first."
    fi

    detect_os
    gather_panel_answers

    step "Getting the files"
    fetch_source
    [[ -f "$SRC/artisan" && -f "$SRC/composer.json" ]] || die "The downloaded files are not a Pterodactyl panel."
    ok "Panel files found (version $(panel_version "$SRC/config/app.php" 2>/dev/null || echo unknown))"

    step "What will happen"
    info "Install nginx, PHP ${PHP_VERSION}, MariaDB and Redis with apt"
    info "Create the database ${DB_NAME}, and the panel in $PANEL_PATH"
    info "Compile the dashboard with Node.js 22 (installed if missing)"
    info "Create the first administrator: ${ADMIN_USER} (${ADMIN_EMAIL})"
    if [[ "$NO_PMA" != true ]]; then
        info "Install phpMyAdmin at /phpmyadmin, so databases open from the panel in one click"
    fi
    if [[ "$SSL_MODE" == "no" ]]; then
        info "Serve http://${FQDN} (no SSL certificate)"
    else
        info "Serve ${FQDN} and get a free SSL certificate for it"
    fi
    warn "Use a fresh server: this changes the web server, PHP and database configuration."

    if [[ "$DRY_RUN" == true ]]; then
        ok "Dry run finished, nothing was changed."
        return 0
    fi

    ask "Continue?" || {
        info "Nothing was changed."
        exit 0
    }
    require_root

    if [[ -f "$marker" ]]; then
        warn "A previous install did not finish. Starting again from scratch."
        RESUMING=true
        rm -rf "${PANEL_PATH:?}"
    fi

    trap 'err "The install stopped at line $LINENO. Fix the problem above and run the same command again: it can be repeated safely."' ERR

    install_packages
    if [[ "$SKIP_BUILD" != true ]]; then
        INSTALL_NODE=true
        ensure_node
    fi
    create_database
    place_panel_files
    : >"$marker"
    install_php_dependencies
    write_nginx_config
    setup_ssl
    configure_panel
    if [[ "$NO_PMA" != true ]]; then
        # The panel works without phpMyAdmin, so a problem here must not stop the install.
        INSTALLING_PANEL=true
        if ! (install_phpmyadmin); then
            warn "phpMyAdmin could not be installed (see above). The panel itself is fine."
            warn "Try again later with: bash <(curl -s ${INSTALL_URL}) --phpmyadmin"
        fi
        INSTALLING_PANEL=false
    fi
    if [[ "$SKIP_BUILD" != true ]]; then
        compile_dashboard
    fi
    setup_services
    install_vnc_relay || warn "The VPS console could not be installed (the panel itself is fine)."
    save_credentials
    rm -f "$marker"
    trap - ERR

    echo ""
    ok "${BOLD}The panel is installed.${NC}"
    echo ""
    info "Open:      ${PANEL_URL}"
    info "Username:  ${ADMIN_USER}"
    if [[ "${GENERATED_PASSWORD:-false}" == true ]]; then
        info "Password:  ${ADMIN_PASSWORD}   (generated, change it after logging in)"
    else
        info "Password:  the one you chose"
    fi
    info "These details are also saved in ${CREDENTIALS_FILE} (readable by root only)."
    info "Registration and Discord login: Admin > Settings. Staff roles: Admin > Staff Roles."
    info "Next: create a Location and a Node in the panel, then install Wings on the game server machine:"
    info "  bash <(curl -s ${INSTALL_URL}) --wings"
}

# ---------------------------------------------------------------------------------------------
# WINGS
# ---------------------------------------------------------------------------------------------
# The command of Admin > Nodes ("Add a node with a command"): the panel creates the node from what this machine has (its
# address, memory and disk) and answers with what "wings configure" needs. A node in https gets its certificate here
# (Let's Encrypt), at the path the panel writes in the configuration of Wings.
register_node_with_panel() {
    local panel="${WINGS_PANEL_URL%/}" address memory disk response code body field scheme fqdn email warning
    step "Adding the node to the panel"
    address="$(ip -4 route get 1.1.1.1 2>/dev/null | grep -oE 'src [0-9.]+' | awk '{print $2}' | head -n 1 || true)"
    [[ -n "$address" ]] || address="$(hostname -I 2>/dev/null | awk '{print $1}' || true)"
    [[ -n "$address" ]] || die "The address of this machine could not be found."
    memory="$(awk '/^MemTotal:/ {print int($2 / 1024)}' /proc/meminfo 2>/dev/null || true)"
    mkdir -p /var/lib/pterodactyl
    disk="$(df -Pm /var/lib/pterodactyl 2>/dev/null | awk 'NR == 2 {print $4}' || true)"
    [[ "$memory" =~ ^[0-9]+$ && "$memory" -gt 0 ]] || memory=1024
    [[ "$disk" =~ ^[0-9]+$ && "$disk" -gt 0 ]] || disk=10240
    info "This machine: ${address}, ${memory} MB of memory, ${disk} MB of free disk"

    response="$(printf '{"token":"%s","address":"%s","memory":%s,"disk":%s}' "$NODE_TOKEN" "$address" "$memory" "$disk" \
        | curl -sS -m 60 -X POST -H 'Content-Type: application/json' -H 'Accept: application/json' --data-binary @- \
            -w '\n%{http_code}' "${panel}/api/mi-install/node")" \
        || die "The panel could not be reached at ${panel}."
    code="${response##*$'\n'}"
    body="${response%$'\n'*}"
    if [[ "$code" != "200" ]]; then
        err "The panel refused the node (HTTP ${code}):"
        printf '%s\n' "$body" | grep -oE '"(error|message)":"[^"]*"' | cut -d'"' -f4 | sed 's/^/    /' >&2 || true
        die "Docker and Wings are installed; fix the problem above, then run the command again (or make a new one in Admin > Nodes)."
    fi
    # With pipefail, a grep that finds nothing would end the script silently: a missing field is only empty.
    field() { printf '%s' "$body" | grep -oE "\"$1\":(\"[^\"]*\"|[0-9]+)" | head -n 1 | cut -d: -f2- | tr -d '"' || true; }
    WINGS_NODE="$(field node_id)"
    WINGS_TOKEN="$(field token)"
    fqdn="$(field fqdn)"
    scheme="$(field scheme)"
    email="$(field email)"
    warning="$(printf '%s' "$body" | grep -oE '"warning":"[^"]*"' | cut -d'"' -f4 || true)"
    [[ "$WINGS_NODE" =~ ^[0-9]+$ && -n "$WINGS_TOKEN" ]] || die "The panel answered without the node: run the command again."
    ok "Node \"$(field name)\" created in the panel (${scheme}://${fqdn}:8080)"
    if [[ -n "$warning" ]]; then warn "$warning"; fi

    if [[ "$scheme" == "https" && ! -f "/etc/letsencrypt/live/${fqdn,,}/fullchain.pem" ]]; then
        step "Getting the certificate of ${fqdn} (Let's Encrypt)"
        if ! command -v certbot >/dev/null 2>&1; then
            { apt-get update -qq && apt_install certbot; } >/dev/null 2>&1 || warn "certbot could not be installed."
        fi
        local how=(--standalone)
        if systemctl is-active --quiet nginx 2>/dev/null; then
            apt_install python3-certbot-nginx >/dev/null 2>&1 || true
            how=(--nginx)
        fi
        if certbot certonly "${how[@]}" --non-interactive --agree-tos -m "$email" -d "$fqdn"; then
            ok "Certificate ready"
        else
            warn "No certificate for ${fqdn}: check that this domain points to ${address} and that port 80 is open, then run:"
            warn "    certbot certonly --standalone -d ${fqdn} && systemctl restart wings"
        fi
    fi
}

run_wings_install() {
    detect_os

    local arch
    case "$(uname -m)" in
        x86_64 | amd64) arch="amd64" ;;
        aarch64 | arm64) arch="arm64" ;;
        *) die "Wings is only available for x86_64 and arm64 machines." ;;
    esac

    if [[ -n "$NODE_TOKEN" ]]; then
        [[ "${WINGS_PANEL_URL%/}" =~ ^https?://[A-Za-z0-9._:-]+$ ]] || die "--panel-url= is missing or wrong: copy the whole command from Admin > Nodes."
        [[ "$NODE_TOKEN" =~ ^[A-Za-z0-9]{48}$ ]] || die "--node-token= is missing or wrong: copy the whole command from Admin > Nodes."
    fi

    step "What will happen (Wings)"
    info "Install Docker (from get.docker.com) and enable it"
    info "Download Wings for ${arch} to ${WINGS_BIN}"
    info "Create ${WINGS_DIR} and the wings service"
    if [[ -n "$NODE_TOKEN" ]]; then
        info "Create the node in ${WINGS_PANEL_URL} from this machine (address, memory, disk), then configure Wings and start it"
    elif [[ -n "$WINGS_PANEL_URL" && -n "$WINGS_TOKEN" && -n "$WINGS_NODE" ]]; then
        info "Configure Wings for node ${WINGS_NODE} of ${WINGS_PANEL_URL} and start it"
    else
        info "Then you paste the node configuration from your panel and start the service"
    fi

    if [[ "$DRY_RUN" == true ]]; then
        ok "Dry run finished, nothing was changed."
        return 0
    fi
    ask "Continue?" || {
        info "Nothing was changed."
        exit 0
    }
    require_root
    command -v curl >/dev/null 2>&1 || {
        apt-get update -qq
        apt_install curl ca-certificates
    }

    step "Installing Docker"
    if ! command -v docker >/dev/null 2>&1; then
        curl -fsSL https://get.docker.com/ | CHANNEL=stable bash
    fi
    systemctl enable --now docker >/dev/null 2>&1 || warn "Could not start Docker. Check: systemctl status docker"
    ok "Docker ready"

    step "Installing Wings"
    mkdir -p "$WINGS_DIR"
    curl -fsSL -o "$WINGS_BIN" "https://github.com/pterodactyl/wings/releases/latest/download/wings_linux_${arch}"
    chmod u+x "$WINGS_BIN"

    cat >"${SYSTEMD_DIR}/wings.service" <<EOF
[Unit]
Description=Pterodactyl Wings Daemon
After=docker.service
Requires=docker.service
PartOf=docker.service

[Service]
User=root
WorkingDirectory=${WINGS_DIR}
LimitNOFILE=4096
PIDFile=/var/run/wings/daemon.pid
ExecStart=${WINGS_BIN}
Restart=on-failure
StartLimitInterval=180
StartLimitBurst=30
RestartSec=5s

[Install]
WantedBy=multi-user.target
EOF
    systemctl daemon-reload
    ok "Wings installed"

    if command -v ufw >/dev/null 2>&1 && ufw status 2>/dev/null | grep -q "Status: active"; then
        ufw allow 8080/tcp >/dev/null 2>&1 || true
        ufw allow 2022/tcp >/dev/null 2>&1 || true
        ok "Firewall: ports 8080 and 2022 opened"
    fi

    if [[ -n "$NODE_TOKEN" ]]; then
        register_node_with_panel
    fi

    if [[ -n "$WINGS_PANEL_URL" && -n "$WINGS_TOKEN" && -n "$WINGS_NODE" ]]; then
        step "Configuring Wings"
        local override=()
        # Run again (the same command, or a node set up before): the configuration of the panel replaces the old one.
        [[ -f "$WINGS_DIR/config.yml" ]] && override=(--override)
        (cd "$WINGS_DIR" && "$WINGS_BIN" configure --panel-url "$WINGS_PANEL_URL" --token "$WINGS_TOKEN" --node "$WINGS_NODE" "${override[@]}") \
            || die "wings configure failed (see above). Check that this machine can reach ${WINGS_PANEL_URL}."
        systemctl enable --now wings >/dev/null 2>&1 || warn "Could not start Wings. Check: systemctl status wings"
        ok "Wings configured and started"
        # The websites of the panel run on the nodes: their agent (domains, HTTPS) and their images (PHP) are needed
        # here too, or a site stays stopped. Without Nginx on this machine, it says how to add it.
        if [[ -n "$NODE_TOKEN" ]]; then
            step "Web hosting (the websites of the panel)"
            [[ -n "${SRC:-}" ]] || fetch_source
            install_web_hosting || warn "Web hosting could not be installed. Run this again with --web."
        fi
    else
        echo ""
        info "Last step: in your panel, open Admin > Nodes > your node > Configuration."
        info "Paste the configuration into ${WINGS_DIR}/config.yml, then run:"
        info "  systemctl enable --now wings"
        info "Or, with an Application API token: ${WINGS_BIN} configure --panel-url URL --token TOKEN --node ID"
    fi
    info "Open ports 8080 (Wings) and 2022 (SFTP), plus the game ports you use, on this machine's firewall."
}

# ---------------------------------------------------------------------------------------------
# What to do
# ---------------------------------------------------------------------------------------------
choose_mode() {
    echo ""
    echo " What do you want to do?"
    echo "   1) Install the panel on this server (new install)"
    echo "   2) Install Wings, the game server daemon"
    echo "   3) Install the panel and Wings on this server"
    echo "   4) Update an existing panel with this theme"
    echo "   5) Restore the files saved by a previous update"
    echo "   6) Remove the theme and go back to the official panel (nothing is lost)"
    echo "   7) Install phpMyAdmin, to open databases from the panel"
    printf ' Choose [1-7]: '
    local choice=""
    read -r choice || true
    case "$choice" in
        1) DO_PANEL=true ;;
        2) DO_WINGS=true ;;
        3)
            DO_PANEL=true
            DO_WINGS=true
            ;;
        4) DO_UPDATE=true ;;
        5) RESTORE=true ;;
        6) UNINSTALL=true ;;
        7) DO_PMA=true ;;
        *) die "That is not one of the choices." ;;
    esac
}

main() {
    banner

    if [[ "$RESTORE" == true ]]; then
        require_root
        run_restore
        exit 0
    fi

    if [[ "$DO_PANEL" != true && "$DO_WINGS" != true && "$DO_UPDATE" != true && "$UNINSTALL" != true && "$DO_PMA" != true && "$DO_WEB" != true && "$DO_MAIL" != true && "$DO_CONSOLE" != true && "$DO_V2" != true && "$DO_DBHOST" != true ]]; then
        if panel_exists; then
            info "A panel is installed in $PANEL_PATH: updating it."
            DO_UPDATE=true
        elif [[ "$ASSUME_YES" == true ]]; then
            DO_PANEL=true
        else
            choose_mode
        fi
    fi

    if [[ "$RESTORE" == true ]]; then
        require_root
        run_restore
        exit 0
    fi

    if [[ "$DRY_RUN" != true ]]; then
        require_root
    fi

    if [[ "$UNINSTALL" == true ]]; then
        run_uninstall
        return 0
    fi

    if [[ "$DO_V2" == true ]]; then
        run_upgrade_v2
        return 0
    fi

    if [[ "$DO_DBHOST" == true ]]; then
        run_database_host_install
        return 0
    fi

    if [[ "$DO_PMA" == true && "$DO_PANEL" != true ]]; then
        run_phpmyadmin_install
        return 0
    fi

    if [[ "$DO_WEB" == true && "$DO_PANEL" != true && "$DO_UPDATE" != true ]]; then
        run_web_install
        return 0
    fi

    if [[ "$DO_MAIL" == true && "$DO_PANEL" != true && "$DO_UPDATE" != true ]]; then
        run_mail_install
        return 0
    fi

    if [[ "$DO_CONSOLE" == true && "$DO_PANEL" != true && "$DO_UPDATE" != true ]]; then
        run_console_install
        return 0
    fi

    if [[ "$DO_UPDATE" == true ]]; then
        run_update
        return 0
    fi

    if [[ "$DO_PANEL" == true ]]; then
        run_panel_install
    fi
    if [[ "$DO_WINGS" == true ]]; then
        run_wings_install
    fi
}

main
