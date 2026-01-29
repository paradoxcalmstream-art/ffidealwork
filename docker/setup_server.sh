#!/bin/bash
# ============================================
# FFideal VPS Setup Script
# Ubuntu 22.04 LTS
# Запускать под root: sudo bash setup_server.sh
# ============================================

set -e  # Остановка при ошибке

# Цвета для вывода
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
NC='\033[0m' # No Color

# Функция для логирования
log() {
    echo -e "${GREEN}[$(date +'%Y-%m-%d %H:%M:%S')]${NC} $1"
}

warn() {
    echo -e "${YELLOW}[WARNING]${NC} $1"
}

error() {
    echo -e "${RED}[ERROR]${NC} $1"
    exit 1
}

# Проверка root
if [[ $EUID -ne 0 ]]; then
   error "Этот скрипт должен быть запущен под root"
fi

# ============================================
# ШАГ 1: Обновление системы
# ============================================
log "Обновление системы..."
apt-get update && apt-get upgrade -y
apt-get install -y \
    apt-transport-https \
    ca-certificates \
    curl \
    gnupg \
    lsb-release \
    software-properties-common \
    ufw \
    fail2ban \
    htop \
    nano \
    git

log "Система обновлена"

# ============================================
# ШАГ 2: Установка Docker
# ============================================
log "Установка Docker..."

# Удаление старых версий
apt-get remove -y docker docker-engine docker.io containerd runc 2>/dev/null || true

# Добавление официального GPG ключа Docker
install -m 0755 -d /etc/apt/keyrings
curl -fsSL https://download.docker.com/linux/ubuntu/gpg | gpg --dearmor -o /etc/apt/keyrings/docker.gpg
chmod a+r /etc/apt/keyrings/docker.gpg

# Добавление репозитория
echo \
  "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.gpg] https://download.docker.com/linux/ubuntu \
  $(lsb_release -cs) stable" | tee /etc/apt/sources.list.d/docker.list > /dev/null

# Установка Docker
apt-get update
apt-get install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin

# Включение автозапуска
systemctl enable docker
systemctl start docker

# Проверка установки
docker --version
docker compose version

log "Docker установлен"

# ============================================
# ШАГ 3: Настройка UFW Firewall
# ============================================
log "Настройка UFW Firewall..."

# Сброс правил
ufw --force reset

# Политика по умолчанию
ufw default deny incoming
ufw default allow outgoing

# Разрешенные порты
ufw allow 22/tcp comment 'SSH'
ufw allow 80/tcp comment 'HTTP'
ufw allow 443/tcp comment 'HTTPS'

# ВАЖНО: НЕ открываем 3306 (MySQL) - доступ только через Docker network
warn "Порт 3306 (MySQL) ЗАКРЫТ для внешнего доступа"

# Включение UFW
ufw --force enable
ufw status verbose

log "UFW настроен"

# ============================================
# ШАГ 4: Настройка Fail2ban
# ============================================
log "Настройка Fail2ban..."

cat > /etc/fail2ban/jail.local << 'EOF'
[DEFAULT]
bantime = 3600
findtime = 600
maxretry = 5
backend = systemd

[sshd]
enabled = true
port = ssh
filter = sshd
logpath = /var/log/auth.log
maxretry = 3
bantime = 86400
EOF

systemctl enable fail2ban
systemctl restart fail2ban

log "Fail2ban настроен"

# ============================================
# ШАГ 5: Создание структуры папок
# ============================================
log "Создание структуры папок..."

PROJECT_DIR="/opt/ffideal"
mkdir -p "$PROJECT_DIR"
mkdir -p "$PROJECT_DIR/docker/logs/nginx"
mkdir -p "$PROJECT_DIR/docker/mysql/init"
mkdir -p "$PROJECT_DIR/docker/nginx/conf.d"
mkdir -p "$PROJECT_DIR/docker/php"
mkdir -p "$PROJECT_DIR/backups"

log "Структура папок создана: $PROJECT_DIR"

# ============================================
# ШАГ 6: Создание .env файла (шаблон)
# ============================================
log "Создание шаблона .env..."

if [ ! -f "$PROJECT_DIR/docker/.env" ]; then
cat > "$PROJECT_DIR/docker/.env" << 'EOF'
# Database Configuration
# ВАЖНО: Замените эти значения на свои!
DB_NAME=ffideal
DB_USER=ffideal_user
DB_PASSWORD=CHANGE_ME_STRONG_PASSWORD_HERE
MYSQL_ROOT_PASSWORD=CHANGE_ME_ROOT_PASSWORD_HERE

# Telegram Bot Tokens (замените на свои)
TG_DRIVER_TOKEN=your_driver_token_here
TG_AUTH_TOKEN=your_auth_token_here

# Application
APP_ENV=production
APP_DEBUG=false
EOF

chmod 600 "$PROJECT_DIR/docker/.env"
warn "Создан шаблон .env - ОБЯЗАТЕЛЬНО отредактируйте его перед запуском!"
else
    log ".env файл уже существует, пропускаем"
fi

# ============================================
# ШАГ 7: Настройка прав доступа
# ============================================
log "Настройка прав доступа..."

chown -R root:root "$PROJECT_DIR"
chmod -R 755 "$PROJECT_DIR"
chmod 600 "$PROJECT_DIR/docker/.env"

log "Права доступа настроены"

# ============================================
# ШАГ 8: Создание скрипта для управления
# ============================================
log "Создание скриптов управления..."

cat > "$PROJECT_DIR/start.sh" << 'EOF'
#!/bin/bash
cd /opt/ffideal/docker
docker compose up -d
echo "Контейнеры запущены"
docker compose ps
EOF

cat > "$PROJECT_DIR/stop.sh" << 'EOF'
#!/bin/bash
cd /opt/ffideal/docker
docker compose down
echo "Контейнеры остановлены"
EOF

cat > "$PROJECT_DIR/restart.sh" << 'EOF'
#!/bin/bash
cd /opt/ffideal/docker
docker compose restart
echo "Контейнеры перезапущены"
docker compose ps
EOF

cat > "$PROJECT_DIR/logs.sh" << 'EOF'
#!/bin/bash
cd /opt/ffideal/docker
docker compose logs -f --tail=100
EOF

cat > "$PROJECT_DIR/backup-db.sh" << 'EOF'
#!/bin/bash
# Скрипт резервного копирования БД
BACKUP_DIR="/opt/ffideal/backups"
DATE=$(date +%Y%m%d_%H%M%S)
BACKUP_FILE="$BACKUP_DIR/ffideal_$DATE.sql.gz"

# Загружаем переменные окружения
source /opt/ffideal/docker/.env

# Создаем дамп
docker exec ffideal_mysql mysqldump -u root -p"$MYSQL_ROOT_PASSWORD" "$DB_NAME" | gzip > "$BACKUP_FILE"

# Удаляем старые бэкапы (старше 7 дней)
find "$BACKUP_DIR" -name "*.sql.gz" -mtime +7 -delete

echo "Бэкап создан: $BACKUP_FILE"
ls -lh "$BACKUP_FILE"
EOF

cat > "$PROJECT_DIR/restore-db.sh" << 'EOF'
#!/bin/bash
# Скрипт восстановления БД
# Использование: ./restore-db.sh /path/to/backup.sql.gz

if [ -z "$1" ]; then
    echo "Использование: $0 /path/to/backup.sql.gz"
    echo "Доступные бэкапы:"
    ls -la /opt/ffideal/backups/*.sql.gz 2>/dev/null || echo "Бэкапы не найдены"
    exit 1
fi

BACKUP_FILE="$1"
if [ ! -f "$BACKUP_FILE" ]; then
    echo "Файл не найден: $BACKUP_FILE"
    exit 1
fi

# Загружаем переменные окружения
source /opt/ffideal/docker/.env

echo "Восстановление из: $BACKUP_FILE"
echo "ВНИМАНИЕ: Это перезапишет текущую базу данных!"
read -p "Продолжить? (yes/no): " confirm

if [ "$confirm" != "yes" ]; then
    echo "Отменено"
    exit 0
fi

# Восстановление
gunzip -c "$BACKUP_FILE" | docker exec -i ffideal_mysql mysql -u root -p"$MYSQL_ROOT_PASSWORD" "$DB_NAME"

echo "База данных восстановлена"
EOF

chmod +x "$PROJECT_DIR"/*.sh

log "Скрипты управления созданы"

# ============================================
# ШАГ 9: Настройка автоматического бэкапа
# ============================================
log "Настройка автоматического бэкапа..."

# Добавляем в crontab (каждый день в 3:00)
(crontab -l 2>/dev/null | grep -v "backup-db.sh"; echo "0 3 * * * /opt/ffideal/backup-db.sh >> /var/log/ffideal-backup.log 2>&1") | crontab -

log "Автоматический бэкап настроен (ежедневно в 03:00)"

# ============================================
# ЗАВЕРШЕНИЕ
# ============================================
echo ""
echo "============================================"
echo -e "${GREEN}Установка завершена!${NC}"
echo "============================================"
echo ""
echo "Следующие шаги:"
echo ""
echo "1. Скопируйте файлы проекта в /opt/ffideal/"
echo "   scp -r ./ffideal/* root@your-server:/opt/ffideal/"
echo ""
echo "2. Отредактируйте .env файл:"
echo "   nano /opt/ffideal/docker/.env"
echo ""
echo "3. Импортируйте дамп БД (см. инструкцию ниже)"
echo ""
echo "4. Запустите контейнеры:"
echo "   cd /opt/ffideal && ./start.sh"
echo ""
echo "============================================"
echo "Полезные команды:"
echo "============================================"
echo "  ./start.sh    - Запуск контейнеров"
echo "  ./stop.sh     - Остановка контейнеров"
echo "  ./restart.sh  - Перезапуск"
echo "  ./logs.sh     - Просмотр логов"
echo "  ./backup-db.sh - Резервное копирование БД"
echo "  ./restore-db.sh <file> - Восстановление БД"
echo ""
echo "Docker Compose команды (из /opt/ffideal/docker):"
echo "  docker compose ps      - Статус контейнеров"
echo "  docker compose logs -f - Логи в реальном времени"
echo "  docker compose exec php bash - Войти в PHP контейнер"
echo "  docker compose exec mysql mysql -u root -p - MySQL консоль"
echo ""
echo -e "${YELLOW}ВАЖНО: Не забудьте сменить пароли в .env файле!${NC}"
echo ""
