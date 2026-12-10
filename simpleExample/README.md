# simpleExample

Упрощённая demo для `kavalhub/form-generator` (CSRF + темы + AJAX).

В form-demo: **http://local.form.ru:8098/simple/** (прокси `form/public/simple/index.php`).

## Структура

```
simpleExample/
├── bootstrap.php
└── public/
    ├── index.php
    └── js/form-generator-ajax.js
```

Перед render вызывается `$validator->prepare($page)` (seed CSRF).  
`ElementAjaxHandler::handleForm()` только рендерит JSON — `handle()` один раз за request.

Для CSRF обязателен `SessionElementStorage` в `ElementValidator`.
