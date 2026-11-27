# Проверка хостинга (webname.uz)

Чеклист ручной проверки перед этапом 1. Всё, что можно проверить из кода, проверяет команда:

```sh
php artisan platform:check
```

Статусы в отчёте: `OK`, `WARN` (допустимо, но прочитайте), `FAIL` (надо исправить), `MANUAL` (проверить руками по этому документу).
Код выхода 1, если есть хотя бы один `FAIL`. Ключ `--no-network` пропускает проверку исходящего HTTPS.

Результаты впишите в таблицу в конце.

## 1. PHP

```sh
php -v
php -m
```

- [ ] Версия 8.3 или выше — и в SSH, и для сайта (в панели хостинга версии могут отличаться).
- [ ] Расширения: `curl`, `openssl`, `mbstring`, `pdo_mysql`, `fileinfo`, `ctype`, `tokenizer`.

`platform:check` → группа **PHP**, строки `Version` и `Extensions` (для версии CLI).

## 2. MySQL / MariaDB

```sh
mysql -u ПОЛЬЗОВАТЕЛЬ -p -e "select version();"
```

- [ ] MySQL 5.7+ или MariaDB 10.3+ (нужен FULLTEXT на InnoDB).
- [ ] База создана в кодировке `utf8mb4`.
- [ ] `php artisan migrate --force` проходит без ошибок.

`platform:check` → группа **Database** и строка `Drivers / Tables`.

### Поиск по базе знаний (FULLTEXT)

Локально поиск проверен только на SQLite. На хостинге, когда уже создан бот:

```sh
printf 'Тошкент шаҳри бўйлаб етказиб бериш бепул.\n\nKafolat muddati 12 oy.\n' > /tmp/kb-test.md
php artisan knowledge:add 1 /tmp/kb-test.md --title="Проверка поиска"
php artisan knowledge:search 1 "yetkazib berish"
php artisan knowledge:search 1 "кафолат"
```

- [ ] Обе команды поиска показывают документ «Проверка поиска».
- [ ] В первой колонке (Score) число больше нуля и не всегда ровно `1.000` или `0.500` — это значит, что сработал FULLTEXT, а не запасной поиск по словам.

### Админка (с этапа 3a)

```sh
php artisan filament:assets
php artisan platform:make-user you@example.uz --admin
```

- [ ] Страница `https://ваш-домен/admin/login` открывается со стилями (не «голый» текст).
- [ ] Вход работает, список ботов виден.

### Проверка вопросов из cron (с этапа 3b)

Прогон проверочных вопросов идёт шагами из очереди `eval`, которую обслуживает cron. Добавьте боту один вопрос (админка → Test questions), затем:

```sh
php artisan bots:eval 1 --background
```

- [ ] Через 2–3 минуты в админке → Checks прогон в статусе Finished. Если он остаётся Waiting, cron не обрабатывает очередь.

Команда вызывает Claude API (стоит денег: два-четыре коротких запроса на вопрос).

## 3. Cron раз в минуту

В панели хостинга добавьте задание (путь к PHP и к проекту — свои):

```
* * * * * cd /home/USER/ПРОЕКТ && php artisan schedule:run >> /dev/null 2>&1
```

- [ ] Панель разрешает интервал в 1 минуту (у части тарифов минимум 5 или 15 минут).
- [ ] Через 2 минуты `php artisan platform:check` показывает `Cron / schedule:run` = `OK` и «last run N s ago», где N меньше 120.

Если минимум больше минуты: резервная обработка очереди и `bots:recover-stuck` будут срабатывать реже. Сообщите, это меняет настройки этапа 1.

## 4. Исходящий HTTPS

```sh
curl -sS -o /dev/null -w "%{http_code}\n" https://api.anthropic.com/v1/models
curl -sS -o /dev/null -w "%{http_code}\n" https://api.telegram.org/
```

- [ ] `api.anthropic.com` отвечает (401 без ключа — это нормально, важно, что есть ответ).
- [ ] `api.telegram.org` отвечает.

`platform:check` → группа **Network** (проверка идёт из CLI). Из веб-процесса проверяет файл из пункта 5.

Таймаут или «could not resolve host» означает, что хостинг режет исходящие запросы. Без них платформа не работает; нужен запрос в поддержку хостинга.

## 5. Ответить и продолжить работу (веб)

Webhook должен вернуть Telegram ответ 204 сразу, а с Claude работать уже после ответа.
Это делают `fastcgi_finish_request()` (PHP-FPM) или `litespeed_finish_request()` (LiteSpeed). Из CLI их не видно, поэтому проверка только через сайт.

Временно положите в `public/hosting-check.php`:

```php
<?php
header('Content-Type: text/plain; charset=utf-8');

$log = __DIR__.'/../storage/logs/hosting-check.log';
$https = static function (string $url): string {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_NOBODY => true]);
    curl_exec($ch);
    $result = curl_errno($ch) ? 'ERROR '.curl_error($ch) : 'HTTP '.curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return $result;
};

echo 'sapi: '.PHP_SAPI."\n";
echo 'php: '.PHP_VERSION."\n";
echo 'fastcgi_finish_request: '.(function_exists('fastcgi_finish_request') ? 'yes' : 'no')."\n";
echo 'litespeed_finish_request: '.(function_exists('litespeed_finish_request') ? 'yes' : 'no')."\n";
echo 'max_execution_time: '.ini_get('max_execution_time')."\n";
echo 'set_time_limit(120): '.(@set_time_limit(120) ? 'ok' : 'refused')."\n";
echo 'disable_functions: '.(ini_get('disable_functions') ?: '(пусто)')."\n";
echo 'anthropic: '.$https('https://api.anthropic.com/v1/models')."\n";
echo 'telegram: '.$https('https://api.telegram.org/')."\n";
echo "ответ отправлен, дальше работа в фоне 70 секунд\n";

file_put_contents($log, date('c')." start\n", FILE_APPEND);

if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
} elseif (function_exists('litespeed_finish_request')) {
    litespeed_finish_request();
}

ignore_user_abort(true);

foreach ([20, 45, 70] as $second) {
    sleep($second === 20 ? 20 : 25);
    file_put_contents($log, date('c')." alive {$second}s\n", FILE_APPEND);
}
```

Откройте `https://ВАШ-ДОМЕН/hosting-check.php` и через полторы минуты посмотрите лог:

```sh
cat storage/logs/hosting-check.log
```

- [ ] Страница открылась сразу, а не через 70 секунд (значит, ответ уходит до конца работы).
- [ ] Одна из двух функций `*_finish_request` = `yes`.
- [ ] В логе есть строки `alive 20s` и `alive 45s`. Это минимум: общий бюджет ответа — 45 с.
- [ ] Строка `alive 70s` — запас; если её нет, запишите, на какой секунде процесс убит.
- [ ] `anthropic` и `telegram` показывают `HTTP ...`, а не `ERROR`.

**Удалите `public/hosting-check.php` сразу после проверки**: файл показывает настройки сервера.

Если страница открывается только через 70 секунд или лог обрывается раньше 45 с: работа после ответа на этом хостинге невозможна.
Тогда webhook только сохраняет сообщение, а отвечает обработка очереди из cron (задержка до минуты). Сообщите до начала этапа 1.

## 6. set_time_limit()

Проверяется тем же файлом из пункта 5.

- [ ] `set_time_limit(120): ok`.
- [ ] `max_execution_time` для сайта не меньше 60 (или 0).
- [ ] В `disable_functions` нет `set_time_limit` и `proc_open`.

Для CLI то же самое показывает `platform:check` (строки `set_time_limit()` и `proc_open()`).
Если `proc_open` отключён, это не блокер: задачи планировщика уже написаны через `Schedule::call`.

## 7. Права и ключи

- [ ] `storage/` и `bootstrap/cache/` доступны на запись.
- [ ] Корень сайта указывает на папку `public/`, а не на корень проекта (иначе `.env` доступен из интернета).
- [ ] В `.env`: `APP_ENV=production`, `APP_DEBUG=false`, заполнены `APP_KEY` и `ANTHROPIC_API_KEY`.
- [ ] `https://ВАШ-ДОМЕН/.env` возвращает 403 или 404.
- [ ] У домена рабочий HTTPS-сертификат (Telegram принимает webhook только по HTTPS).

## Результаты

| № | Проверка | Результат | Дата |
|---|---|---|---|
| 1 | PHP: версия CLI / версия сайта | | |
| 2 | MySQL или MariaDB, версия | | |
| 3 | Cron: минимальный интервал | | |
| 4 | HTTPS к api.anthropic.com | | |
| 4 | HTTPS к api.telegram.org | | |
| 5 | `*_finish_request` (какая функция) | | |
| 5 | Сколько секунд живёт процесс после ответа | | |
| 6 | `set_time_limit()` и `max_execution_time` сайта | | |
| 6 | `proc_open` | | |
| 7 | Права, корень сайта, HTTPS | | |
| | Отчёт `php artisan platform:check` (OK / WARN / FAIL / MANUAL) | | |

### Голос (с 2026-11-27)

- [ ] В `.env` задан `NEURONAI_API_KEY`; боту в настройках включено «Listen». Отправьте боту голосовое сообщение на 5–10 секунд: бот отвечает по смыслу сказанного. Стоит около 1 сума за секунду записи.
- [ ] `ffmpeg -version` в SSH. Если команды нет, ответ голосом на этом хостинге невозможен без внешнего сервиса конвертации.
