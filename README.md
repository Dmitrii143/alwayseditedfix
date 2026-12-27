# Mirtayna Always Show Edited Fix

Расширение phpBB возвращает блок «Отредактировано» (переменные шаблона `EDITED_MESSAGE` и `EDIT_REASON`) на ЧПУ-страницах тем, которые рендерит phpBB SEO Framework Lite.

На нативном `viewtopic.php` ядро собирает строку об правке в блоке «Editing information»: смотрит на `post_edit_count`, `post_edit_reason`, `post_edit_time` и `post_edit_user`, подставляет имя редактора, число правок и дату. В `Controller/TopicController.php` SEO-фреймворка этого куска нет. Сообщение выводится, а подпись об редактировании пропадает, хотя все данные лежат в таблице постов. Расширение подписывается на то же событие и собирает строку само.

## Требования

- phpBB 3.3.x (в `composer.json` указано `>=3.3.0,<4.0.0@dev`)
- PHP 8.1 и выше — используются readonly-свойства в конструкторе и типизация
- phpBB SEO Framework Lite, ради страниц которого расширение и написано

Проверено на phpBB 3.3.19.

## Установка

1. Скопировать каталог в `ext/mirtayna/alwayseditedfix`. Namespace в коде — `mirtayna\alwayseditedfix`, путь должен совпадать с ним, иначе phpBB не подхватит `ext.php`.
2. Открыть **ACP → Настройки → Управление расширениями**.
3. Напротив «Mirtayna Always Show Edited Fix» нажать «Включить».
4. Очистить кэш: **ACP → Обслуживание → Очистить кэш**.

Миграций у расширения нет, конфиг-ключей и страницы в ACP тоже нет, права настраивать не нужно.

## Как работает

Вся логика в `event/listener.php`, класс `listener` реализует `EventSubscriberInterface`. Подписка одна:

```
core.viewtopic_modify_post_row  →  restore_edited_info
```

Что делает обработчик по шагам:

| Шаг | Поведение |
|---|---|
| Ранний выход | если в `post_row` уже непустые `EDITED_MESSAGE` или `EDIT_REASON` — выходит, не вмешивается |
| Условие показа | как в ядре: строка выводится, если `post_edit_reason` не пуст **либо** `post_edit_count > 0` и включена настройка `display_last_edited` («Показывать время последнего изменения» в ACP) |
| Кто правил | `post_edit_user` равен 0 или совпадает с `poster_id` — берётся `post_row['POST_AUTHOR_FULL']`; иначе SELECT по `USERS_TABLE` (`user_id`, `username`, `user_colour`) и `get_username_string('full', …)` |
| Удалённый редактор | запрос вернул пусто — подставляется `POST_AUTHOR_FULL`, страница не падает |
| Сборка строки | `user->lang('EDITED_TIMES_TOTAL', $edit_count, $display_username, user->format_date($edit_time, false, true))`, причина правки — как есть в `post_edit_reason` |

Сервис объявлен в `config/services.yml` с аргументами `@dbal.conn`, `@user`, `@config`. Найденные ссылки на редакторов кэшируются в приватном `editor_cache` на время запроса, так что при десяти постах, правленных одним модератором, лишних запросов в базу не будет.

## Структура файлов

```
ext/mirtayna/alwayseditedfix/
├── composer.json          метаданные: версия 1.0.0, PHP >= 8.1, phpBB 3.3.x
├── ext.php                пустой наследник \phpbb\extension\base
├── config/
│   └── services.yml       сервис mirtayna.alwayseditedfix.listener, тег event.listener
└── event/
    └── listener.php       подписка core.viewtopic_modify_post_row и сборка блока
```

## Ограничения

- На нативном `viewtopic.php` блок собирает ядро, обработчик видит заполненные переменные и выходит — дублирования нет.
- Ставить рядом с другим расширением, которое уже пишет `EDITED_MESSAGE`, бессмысленно: работает тот, кто сработал первым.
- Вёрстка постов, шаблоны и правила доступа не затрагиваются.

## Лицензия

GPL-2.0-only. Автор — Дмитрий Королёв.
