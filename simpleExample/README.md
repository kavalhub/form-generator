# simpleExample

Упрощённая demo для `kavalhub/form-generator` (CSRF + темы + AJAX field/block).

В form-demo: **http://local.form.ru:8098/simple/** (прокси `form/public/simple/index.php`).

## Структура

```
simpleExample/
├── bootstrap.php
└── public/
    ├── index.php
    └── js/form-generator-ajax.js
```

## Сценарии demo

| Действие | Поведение |
|----------|-----------|
| Тема / транспорт / «Применить» | Полная перезагрузка (settings **без** `setAjax`) |
| Поле поиска (transport=ajax) | `handleField` → REPLACE `CLASS`/`ERROR` |
| «Найти» / пагинатор (transport=ajax) | `handle` catalog + `handleBlock(results)` → REPLACE HTML |
| classic | Обычный GET, без `data-fg-ajax` |

JS (`form-generator-ajax.js`) — только транспорт: маркеры `data-fg-ajax` / `.js-paginator-ajax`, fetch, применение `REPLACE`/`CLASS`/`ERROR`. Сценарии — в PHP demo.

Перед render: `$validator->prepare($page)` (CSRF + storage). На AJAX settings/`handle` CSRF не вызывается.
