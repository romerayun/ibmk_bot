# Чат-бот расписания ИБМК для мессенджера MAX (Laravel 10)

Чат-бот на базе фреймворка **Laravel 10** для мессенджера MAX (платформа [dev.max.ru](https://dev.max.ru/)). Бот обеспечивает получение актуального расписания занятий Иркутского базового медицинского колледжа (ИБМК), сохранение профиля пользователя (студент/преподаватель) и автоматическую рассылку на следующий день.

---

## 1. Требования к системе

* **PHP:** версия **8.1** или выше (рекомендуется PHP 8.2+).
* **Расширения PHP:** `pdo`, `pdo_mysql`, `dom`, `libxml`, `curl`, `json`, `mbstring`, `openssl`.
* **СУБД:** MySQL 5.7+ или MariaDB 10.3+ с кодировкой `utf8mb4`.
* **Composer:** версия 2.x.
* **Хостинг / Сервер:**
  * Исходящие HTTPS-запросы к `platform-api2.max.ru` и HTTP-запросы к `rasp.irkbmk.ru`.
  * Валидный SSL-сертификат HTTPS (требование платформы MAX для Webhook).
  * Поддержка системного планировщика задач `cron`.

---

## 2. Установка зависимостей

```bash
cd /путь/к/bot_ibmk
composer install --no-dev --optimize-autoloader
```

---

## 3. Настройка конфигурации (.env)

Скопируйте пример файла окружения:

```bash
cp .env.example .env
```

Сгенерируйте ключ приложения:

```bash
php artisan key:generate
```

Настройте параметры в файле `.env`:

```ini
APP_NAME="IBMK Max Bot"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://ваш-домен.ru

# Подключение к MySQL
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=bot_ibmk
DB_USERNAME=ваш_пользователь_бд
DB_PASSWORD=ваш_пароль_бд

# Токен бота, полученный на dev.max.ru
MAX_BOT_TOKEN=ваш_токен_бота_max

# Секретный ключ вебхука (передаётся в заголовке X-Max-Bot-Api-Secret)
MAX_WEBHOOK_SECRET=my_secure_secret_123

# Публичный URL приёма вебхуков (начинается с https://)
MAX_WEBHOOK_URL=https://ваш-домен.ru/api/webhook

# Часовой пояс и время ежедневной рассылки
TIMEZONE=Asia/Irkutsk
MAILING_TIME=19:00
CHECK_INTERVAL_MINUTES=15
RATE_LIMIT_DELAY_MS=100
DRY_RUN=false
```

---

## 4. Создание базы данных и запуск миграций

Создайте базу данных в MySQL:

```sql
CREATE DATABASE `bot_ibmk` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Выполните миграции Laravel:

```bash
php artisan migrate --force
```

Миграция создает таблицы:
* `users` — пользователи MAX (`user_id` BIGINT UNSIGNED, статус блокировки).
* `user_profiles` — состояния диалога, выбранная роль, привязка к расписанию, статус подписки.
* `catalog_items` — каталог групп и преподавателей с сохранением точных строк источника.
* `schedule_cache` — кеш расписания по дням с хэшами контента.
* `webhook_events` — журнал обработанных событий (защита от повторной доставки).
* `mailing_deliveries` — история и статус ежедневных отправок.

---

## 5. Настройка веб-сервера (Публичная директория)

DocumentRoot веб-сервера должен указывать строго на директорию `public/`.

### Пример конфигурации Nginx:

```nginx
server {
    listen 443 ssl http2;
    server_name ваш-домен.ru;

    ssl_certificate /path/to/fullchain.pem;
    ssl_certificate_key /path/to/privkey.pem;

    root /путь/к/bot_ibmk/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_pass unix:/var/run/php/php8.2-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT $realpath_root;
    }

    location ~ /\.(env|git) {
        deny all;
    }
}
```

### Доступные эндпоинты:
* `GET /` — форма авторизации администратора (при наличии активной сессии — сразу переход в `/admin`).
* `GET /admin` — веб-панель управления (дашборд).
* `GET /health` — JSON-проверка состояния сервиса, БД и времени в Иркутске.
* `POST /api/webhook` или `POST /webhook` — приём событий от MAX (CSRF-проверка отключена).

---

## 5.1. Веб-панель администратора

Для мониторинга и управления ботом создана административная панель:

* **URL входа:** `https://ваш-домен.ru/` (или `https://ваш-домен.ru/admin`)
* **Логин по умолчанию:** `admin` (настраивается переменной `ADMIN_USERNAME` в `.env`)
* **Пароль по умолчанию:** `admin123` (настраивается переменной `ADMIN_PASSWORD` в `.env`)

### Возможности админ-панели:
1. **Дашборд:** 8 KPI-метрик (всего пользователей, активных подписок, заблокированных, групп, преподавателей, кеш, доставок сегодня, событий вебхука), статус интеграции с MAX API, быстрое тестирование отправки сообщений, принудительный запуск Cron-рассылки (обычный и dry-run), сброс кеша.
2. **Пользователи (`/admin/users`):** поиск, фильтрация по ролям, статусам подписки и блокировки; переключение подписки и блокировка пользователей.
3. **Справочники (`/admin/catalog`):** просмотр списка учебных групп и преподавателей с прямыми ссылками на расписание на сайте колледжа, кнопка синхронизации справочников.
4. **Кеш расписаний (`/admin/schedules`):** просмотр сохранённых в кеше расписаний, фильтр по датам и ролям, форма ручного парсинга и обновления расписания для любой группы/преподавателя на заданную дату.
5. **История рассылок (`/admin/mailings`):** журнал всех ежедневных автоматических доставок с детализацией статусов (`sent`, `failed`, `skipped`), хэшами версий и текстами ошибок.
6. **Журнал вебхуков (`/admin/webhook-logs`):** аудит всех поступающих от MAX входящих событий и их обработка с возможностью очистки.

---

## 6. Получение токена MAX и регистрация Webhook

1. Зарегистрируйтесь на [dev.max.ru](https://dev.max.ru/) и создайте бота.
2. Скопируйте токен в `MAX_BOT_TOKEN` в файле `.env`.
3. Зарегистрируйте вебхук с помощью встроенной команды Artisan:

```bash
php artisan bot:register-webhook
```

Команда отправляет запрос `POST /subscriptions` в API MAX (`https://platform-api2.max.ru`) с указанием адреса `MAX_WEBHOOK_URL`, секретного ключа `MAX_WEBHOOK_SECRET` и списка событий:
* `message_created`
* `message_callback`
* `bot_started`
* `bot_stopped`

Дополнительные опции:
* Просмотр активных подписок:
  ```bash
  php artisan bot:register-webhook --list
  ```
* Удаление подписки:
  ```bash
  php artisan bot:register-webhook --delete
  ```

---

## 7. Настройка планировщика Cron

Для запуска рассылки расписания и отслеживания изменений каждые 15 минут добавьте в crontab стандартную команду планировщика Laravel:

```bash
crontab -e
```

Строка расписания:

```cron
* * * * * cd /путь/к/bot_ibmk && php artisan schedule:run >> /dev/null 2>&1
```

*(Задача `bot:cron` зарегистрирована в `app/Console/Kernel.php` с интервалом `everyFifteenMinutes()->withoutOverlapping()`)*.

Если требуется вызывать команду напрямую каждые 15 минут в обход `schedule:run`:

```cron
*/15 * * * * cd /путь/к/bot_ibmk && php artisan bot:cron >> storage/logs/cron.log 2>&1
```

### Ручной запуск и отладка рассылки:
* Принудительный запуск в любое время (игнорируя 19:00):
  ```bash
  php artisan bot:cron --force
  ```
* Безопасный запуск без фактической отправки сообщений (Dry Run):
  ```bash
  php artisan bot:cron --force --dry-run
  ```

---

## 8. Проверка работы парсера без токена MAX

### 1. Проверка через Artisan-команду:
```bash
# Проверка расписания группы (cg11.htm):
php artisan bot:test-parser --role=student

# Проверка расписания преподавателя (cp1.htm):
php artisan bot:test-parser --role=teacher

# Проверка конкретного адреса и даты:
php artisan bot:test-parser --url=http://rasp.irkbmk.ru/cg24.htm --role=student --date=2026-10-05
```

### 2. Запуск полного набора Feature-тестов:
```bash
php artisan test
```

Набор тестов проверяет:
* Разбор сетки подгрупп (1, 2) и параллельных пар.
* Объединённые потоковые лекции преподавателей.
* Опубликованные дни без занятий и неопубликованные даты.
* Корректную реакцию на битый или недоступный HTML.
* Вычисление завтрашней даты по Иркутску независимо от серверного часового пояса.
* Сохранение выбора пользователя и исключение повторной регистрации.
* Включение и отключение подписки.
* Защиту от дублирования при повторной доставке Webhook.
* Блокировку параллельных процессов Cron через MySQL Named Locks (`GET_LOCK`).
* Отслеживание изменений хэша расписания после отправки.
* HTTP-эндпоинты `/health` и `/api/webhook`.

---

## 9. Мониторинг, логирование и резервное копирование

### Проверка работоспособности:
```bash
curl -i https://ваш-домен.ru/health
```

### Просмотр логов:
```bash
tail -f storage/logs/laravel.log
```

### Резервное копирование базы данных:
```bash
mysqldump -u ваш_пользователь_бд -p --default-character-set=utf8mb4 bot_ibmk > backup_bot_ibmk_$(date +%F).sql
```
