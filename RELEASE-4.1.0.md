# form-generator 4.1.0

Корректный bind checkbox/radio из request и AJAX-пагинатор в ядре; demo — тема/транспорт через `setAjax` формы.

## Кратко

- **Core:** `clearValue()` на value-элементах; `AbstractElementRequest::setValue` всегда сначала очищает, затем ставит значения из request (нет ключа → unchecked)
- **Core AJAX JS:** перехват `.js-paginator-ajax a[href]` + merge query из `href` в body; без класса — нативная навигация
- **simpleExample:** `transport=ajax` → `$settings`/`$catalog->setAjax(true)`, смена темы без «Применить», submit settings `setDisabled`; classic — полный reload и обычные ссылки пагинатора
- **BC:** публичный API без breaking changes относительно 4.0.x; контракт bind ужесточён (отсутствующий checkbox больше не остаётся `setChecked`)

---

## Request / checkbox

### Проблема

У checkbox с общим `name` `setValue` только включает совпадения. Если ключа нет в request, ранее выбранный `setChecked()` не сбрасывался — «пустой» submit оставлял галочки.

### Решение

```php
// AbstractElementRequest::setValue
$element->clearValue();
$value = $this->get($element->getFormName());
if ($value === null) {
    return;
}
foreach ($value as $item) {
    $element->setValue((string)$item);
}
```

| Класс | `clearValue()` |
|-------|----------------|
| `Value` (trait) | `$this->value = null` |
| `InputCheckbox` / `InputRadio` | `setChecked(false)` |
| `InputSubmit` / `CsrfHiddenInput` | no-op (лейбл / токен) |

`InputRadio::setValue` сравнивает с `getDefaultValue()` (как checkbox), а не с `getValue()`.

Тесты: `tests/Request/RequestTest.php`.

Восстановление UI-дефолтов из URL (когда ключа ещё нет) — ответственность вызывающего: вызывать `setValue` только если `$request->get($formName) !== null` (см. simpleExample `bindSettingsFromRequest`).

---

## AJAX paginator (`src/Ajax/ajax.js`)

При `$paginator->setAjax(true)` (в т.ч. через `$form->setAjax(true)` + пропагация) контейнер получает класс `js-paginator-ajax`.

| Режим | Поведение |
|-------|-----------|
| AJAX | click по `a[href]` → `preventDefault`, merge query в FormData, fetch |
| classic (`setAjax(false)`) | обычные ссылки, полной перезагрузки страницы |

Также: submit в body кладёт `name=value`; REPLACE с `HTML` по `ID`.

---

## simpleExample

| Сценарий | Поведение |
|----------|-----------|
| `transport=ajax` | `$settings->setAjax(true)` + `$catalog->setAjax(true)`; theme/transport → REPLACE settings+catalog; «Применить» disabled |
| `transport=classic` | без `data-fg-ajax` на settings; «Применить» = полный GET; пагинатор — нативные `<a>` |
| Поиск / «Найти» / paginator (ajax) | field / `handleBlock(results)` как раньше |

---

## Миграция с 4.0.x

1. Обновить пакет до `^4.1`.
2. Если после `handle()` / `Request::setValue` checkbox «пропадает» при пустом POST — это ожидаемо; не снимайте галочки вручную до bind.
3. Для hydrate дефолтов без ключа в request — не вызывайте `setValue`, либо вызывайте условно.
4. Пагинатор AJAX: достаточно `$form->setAjax(true)` (или `$paginator->setAjax(true)`) и подключить `src/Ajax/ajax.js` (или эквивалент).

Пакеты тем (`bootstrap` / `blade` / `twig` / `tailwind`) с constraint `^4.0` совместимы без bump.

---

## Версии

| Пакет | Версия |
|-------|--------|
| `kavalhub/form-generator` | **4.1.0** |
| theme-пакеты | без изменений (`^4.0`) |

---

## Публикация

1. Закоммитить `RELEASE-4.1.0.md` и `composer.json` (`"version": "4.1.0"`).
2. Локальный тег `4.1.0` сейчас = коммит `4.0.1` — удалить и поставить на релизный коммит:
   ```bash
   git tag -d 4.1.0
   git tag -a 4.1.0 -m "Release 4.1.0"
   git push origin cursor   # или main
   git push origin 4.1.0
   ```
3. Packagist: Update (webhook или вручную) для `kavalhub/form-generator`.
4. Потребители: `composer update kavalhub/form-generator`.
