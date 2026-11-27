# Установка на сервер (webname.uz)

Первая установка и порядок обновлений после запуска. Требования к хостингу и ручные проверки: `docs/HOSTING_CHECK.md`.

Пути ниже условные: `~/bot` — папка проекта, `php` — PHP 8.3+ для командной строки.
На shared-хостинге PHP в SSH часто другой версии, чем у сайта; полный путь к нужному PHP узнайте в панели (например `/opt/php84/bin/php`) и пишите его вместо `php`, в том числе в cron.

## 1. Первая установка

### 1.1. Что подготовить заранее

- Домен с рабочим HTTPS (Telegram принимает webhook только по HTTPS).
- Пустая база MySQL 5.7+ или MariaDB 10.3+ в кодировке `utf8mb4`, пользователь с полными правами на неё.
- SSH и Composer.
- Ключи: токен бота от @BotFather, `ANTHROPIC_API_KEY`, при голосе `NEURONAI_API_KEY`.

### 1.2. Код на сервер

Через git (`git clone` нужной ветки в `~/bot`) или архивом. Код платформы должен быть закоммичен: в git попадает только закоммиченное.

На сервер **не** переносить: `.env`, `database/database.sqlite`, `vendor/`, `node_modules/`, `storage/logs/*`, `.claude/`.

Корень сайта в панели хостинга — папка `~/bot/public`, а не `~/bot`. Если панель не даёт сменить корень, сделайте папку сайта ссылкой на `~/bot/public`. Иначе `.env` будет доступен из интернета.

### 1.3. Файл `.env`

Файла `.env.example` в git нет (решение владельца 2026-11-27), поэтому после `git clone` на сервере его не будет. Загрузите `.env.example` со своей машины на сервер вручную (SFTP или панель хостинга) в папку проекта, затем:

```sh
cd ~/bot
cp .env.example .env
```

Заполните:

| Переменная | Значение |
|---|---|
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_URL` | `https://ваш-домен` (без `/` в конце; по нему строится адрес webhook) |
| `APP_KEY` | пусто, создаётся командой ниже |
| `APP_LOCALE` | `uz` |
| `DB_CONNECTION` | `mysql` (подходит и для MariaDB) |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | данные базы из панели |
| `CACHE_STORE`, `QUEUE_CONNECTION`, `SESSION_DRIVER` | `database` (Redis на хостинге нет) |
| `ANTHROPIC_API_KEY` | ключ Claude |
| `NEURONAI_API_KEY` | ключ NeuronAI (если нужен голос) |
| `ADMIN_AUTO_LOGIN` | **оставить пустым** |
| `ADMIN_NAME`, `ADMIN_EMAIL`, `ADMIN_PASSWORD` | первый администратор панели (шаг 1.9); пароль не короче 10 символов, после первого входа убрать |

Рекомендуется добавить `SESSION_SECURE_COOKIE=true` (cookie входа в админку только по HTTPS).
Остальные `BOTS_*` можно не трогать: значения по умолчанию лежат в `config/bots.php`.

### 1.4. Зависимости и ключ

```sh
composer install --no-dev --optimize-autoloader
php artisan key:generate
chmod -R u+rwX storage bootstrap/cache
```

`composer install` сам публикует стили и скрипты админки в `public/css/filament`, `public/js/filament`, `public/fonts/filament` (в git их нет). Если `/admin` открывается без стилей: `php artisan filament:assets`.

`APP_KEY` создаётся **один раз**. Токены ботов в базе зашифрованы этим ключом: после смены ключа их не прочитать. Сохраните копию `.env` вне сервера.

### 1.5. База

```sh
php artisan migrate --force
php artisan migrate:status
```

Все миграции в статусе `Ran`. Если миграция упала, пришлите текст ошибки целиком, ничего не удаляйте.

`php artisan db:seed --force` на сервере создаёт только первого администратора из `.env` (см. 1.9); запускать повторно безопасно. `DemoSeeder` в production сам отказывается работать.

### 1.6. Кэш настроек

```sh
php artisan optimize
```

После этого изменения в `.env` не видны, пока снова не выполнить `php artisan optimize`.

### 1.7. Cron

В панели хостинга одно задание раз в минуту:

```
* * * * * cd /home/USER/bot && /полный/путь/к/php artisan schedule:run >> /dev/null 2>&1
```

### 1.8. Проверка хостинга

```sh
php artisan platform:check
```

Не должно быть `FAIL`. Через 2 минуты повторите: строка `Cron / schedule:run` должна стать `OK`. Ручные пункты (`MANUAL`) — по `docs/HOSTING_CHECK.md`.

### 1.9. Первый вход в админку

Впишите в `.env` первого администратора и создайте его:

```sh
# в .env:
# ADMIN_NAME=Admin
# ADMIN_EMAIL=you@example.uz
# ADMIN_PASSWORD=не меньше 10 символов

php artisan config:clear
php artisan db:seed --force
php artisan optimize
```

Вход: `https://ваш-домен/admin`. После первого входа удалите значение `ADMIN_PASSWORD` из `.env` и снова выполните `php artisan optimize`: пароль в открытом виде на сервере лежать не должен. Повторный запуск `db:seed` пароль существующего человека не меняет.

Остальных людей добавляет команда (спросит имя и пароль): `php artisan platform:make-user person@example.uz --workspace=<slug> --role=admin|ceo|operator`.

### 1.10. Бот

```sh
php artisan bots:create
```

Команда спрашивает название workspace, имя бота, токен (ввод скрыт), модель, промпт и режим ответа в группах; токен проверяется в Telegram. В конце печатает номер бота.

```sh
php artisan bots:set-webhook 1
php artisan bots:configure 1 --tools=all --handoff-chat=-100XXXXXXXXXX
```

`1` — номер бота из вывода `bots:create`. `--handoff-chat` — id группы операторов (бот должен в ней состоять).

### 1.11. Проверить, что всё работает

- [ ] `https://ваш-домен/admin` открывается со стилями, вход работает, бот виден.
- [ ] `https://ваш-домен/.env` отдаёт 403 или 404.
- [ ] Боту в Telegram пишется сообщение, ответ приходит за несколько секунд.
- [ ] В `storage/logs/` нет новых ошибок.
- [ ] Поиск по базе знаний на MySQL: пункт «Поиск по базе знаний (FULLTEXT)» в `docs/HOSTING_CHECK.md`.

## 2. Обновления после запуска

### 2.1. Главное правило о базе

С первой установки на сервер уже выполненные миграции **никогда не меняются**. Любое изменение схемы — новый файл миграции:

```sh
php artisan make:migration add_xxx_to_messages_table
```

В нём `up()` и рабочий `down()`. Сначала прогнать на SQLite локально (тесты), потом на сервере посмотреть SQL до запуска (`migrate --pretend`).

### 2.2. Порядок обновления

```sh
cd ~/bot

# 1. Копия базы и .env (до любых изменений)
mkdir -p ~/backups
mysqldump --single-transaction --no-tablespaces --default-character-set=utf8mb4 \
  -u DB_USERNAME -p DB_DATABASE | gzip > ~/backups/db-$(date +%F-%H%M).sql.gz
cp .env ~/backups/env-$(date +%F-%H%M)

# 2. Закрыть сайт на время обновления
php artisan down

# 3. Новый код: git pull или загрузка архива поверх (без .env и vendor/)
git pull

# 4. Зависимости
composer install --no-dev --optimize-autoloader

# 5. Схема: сначала посмотреть SQL, потом выполнить
php artisan migrate --pretend --force
php artisan migrate --force

# 6. Кэши
php artisan optimize:clear
php artisan optimize

# 7. Открыть сайт и проверить
php artisan up
php artisan platform:check
```

Пока сайт закрыт, Telegram получает ответ 503 и сам повторяет доставку сообщений; повторы не дублируются (таблица `processed_updates`).

После обновления: написать боту, открыть `/admin`, посмотреть `storage/logs/`.

### 2.3. Если обновление сломало работу

1. `php artisan down`.
2. Вернуть прошлый код (`git checkout` прошлой версии или прошлый архив), `composer install --no-dev --optimize-autoloader`.
3. Если миграции уже прошли: восстановить базу из копии шага 1 (`gunzip < файл.sql.gz | mysql -u DB_USERNAME -p DB_DATABASE`). Сообщения, пришедшие после копии, при этом теряются.
4. `php artisan optimize:clear && php artisan optimize && php artisan up`.

## Стили админки

Собранные стили (`public/build`) лежат в git, на сервере ничего собирать не нужно и Node не нужен. Если после обновления админка выглядит без оформления, проверьте, что папка `public/build` и файл `public/build/manifest.json` на сервере есть.

На машине разработчика после правки шаблонов или css: `npm install` (один раз), `npm run build`, затем закоммитить `public/build`.

## Бот и webhook через `.env` и панель

Вместо `bots:create` и `bots:set-webhook` можно так:

1. В `.env` вписать `TELEGRAM_BOT_TOKEN=` (токен от @BotFather) и при желании `TELEGRAM_BOT_NAME=`.
2. `php artisan config:clear`, затем `php artisan db:seed --force`, затем `php artisan optimize`. Сидер проверит токен в Telegram и создаст бота; повторный запуск безопасен.
3. Войти в панель: `https://ваш-домен/panel`, раздел Sozlamalar → Telegram webhook, кнопка «Ulash» (подключить). `APP_URL` должен быть публичным https-адресом.
4. На той же странице видно, куда Telegram шлёт сообщения и была ли ошибка доставки.
