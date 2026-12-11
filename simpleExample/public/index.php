<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use Kavalhub\FormGenerator\Ajax\AjaxMode;
use Kavalhub\FormGenerator\Ajax\AjaxReplaceItem;
use Kavalhub\FormGenerator\Ajax\AjaxRequest;
use Kavalhub\FormGenerator\Ajax\AjaxResponse;
use Kavalhub\FormGenerator\Ajax\ElementAjaxHandler;
use Kavalhub\FormGenerator\Ajax\ThemeAjaxRenderStrategy;
use Kavalhub\FormGenerator\Event\ElementChangedEvent;
use Kavalhub\FormGenerator\Event\ElementEventDispatcher;
use Kavalhub\FormGenerator\Element\Interface\ElementInterface;
use Kavalhub\FormGenerator\Html\CsrfHiddenInput;
use Kavalhub\FormGenerator\Html\Form;
use Kavalhub\FormGenerator\Html\Group;
use Kavalhub\FormGenerator\Html\InputRadio;
use Kavalhub\FormGenerator\Html\InputSubmit;
use Kavalhub\FormGenerator\Html\InputText;
use Kavalhub\FormGenerator\Html\Label;
use Kavalhub\FormGenerator\Html\Paginator;
use Kavalhub\FormGenerator\Request\Interface\RequestInterface;
use Kavalhub\FormGenerator\Html\Table\Table;
use Kavalhub\FormGenerator\Html\Table\Td;
use Kavalhub\FormGenerator\Html\Table\Th;
use Kavalhub\FormGenerator\Html\Table\Tr;
use Kavalhub\FormGenerator\Render\ElementRenderer;
use Kavalhub\FormGenerator\Render\RenderTheme;
use Kavalhub\FormGenerator\Request\ElementRequest;
use Kavalhub\FormGenerator\Storage\SessionElementStorage;
use Kavalhub\FormGenerator\Util\ElementDataCollector;
use Kavalhub\FormGenerator\Validator\ElementValidator;

$request = new ElementRequest();
$storage = new SessionElementStorage();
$validator = new ElementValidator($request, $storage);
$dispatcher = new ElementEventDispatcher();
$renderer = new ElementRenderer();
$isAjax = AjaxRequest::isXmlHttpRequest();

final class Constant
{
    public const SETTINGS = 's';
    public const THEME = 'theme';
    public const TRANSPORT = 'transport';
    public const CATALOG = 'c';
    public const QUERY = 'q';
    public const RESULTS = 'res';
    public const PAGINATOR = 'pn';
}

/** @return list<array{sku: string, name: string, price: string}> */
function catalogItems(): array
{
    return [
        ['sku' => 'A-100', 'name' => 'Стол письменный', 'price' => '12 900'],
        ['sku' => 'A-110', 'name' => 'Стул офисный', 'price' => '4 500'],
        ['sku' => 'A-120', 'name' => 'Тумба подставка', 'price' => '6 200'],
        ['sku' => 'B-200', 'name' => 'Шкаф для документов', 'price' => '18 700'],
        ['sku' => 'B-210', 'name' => 'Стеллаж открытый', 'price' => '9 300'],
        ['sku' => 'B-220', 'name' => 'Кресло руководителя', 'price' => '27 400'],
        ['sku' => 'C-300', 'name' => 'Лампа настольная', 'price' => '2 150'],
        ['sku' => 'C-310', 'name' => 'Органайзер', 'price' => '890'],
        ['sku' => 'C-320', 'name' => 'Доска маркерная', 'price' => '3 400'],
        ['sku' => 'D-400', 'name' => 'Диван для переговорной', 'price' => '41 000'],
        ['sku' => 'D-410', 'name' => 'Стол переговорный', 'price' => '33 500'],
        ['sku' => 'D-420', 'name' => 'Вешалка напольная', 'price' => '1 750'],
    ];
}

/**
 * @param list<array{sku: string, name: string, price: string}> $items
 * @return list<array{sku: string, name: string, price: string}>
 */
function filterCatalogItems(array $items, string $query): array
{
    $query = trim($query);
    if ($query === '') {
        return $items;
    }

    $needle = mb_strtolower($query);

    return array_values(array_filter(
        $items,
        static fn (array $row): bool => str_contains(mb_strtolower($row['sku'] . ' ' . $row['name']), $needle),
    ));
}

function applyThemeFromSettings(Form $settings, ElementRenderer $renderer): void
{
    $theme = ($settings->getValueArray()[Constant::THEME] ?? [])[0] ?? 'html';
    $renderer->setTheme(
        match ($theme) {
            'bootstrap' => RenderTheme::bootstrap(),
            default => RenderTheme::plain(),
        },
    );
}

function bindSettingsFromRequest(RequestInterface $request, ElementInterface $element): void
{
    if ($element instanceof CsrfHiddenInput) {
        return;
    }

    if ($element->getComposite()) {
        foreach ($element->getComposite()->getAll() as $child) {
            bindSettingsFromRequest($request, $child);
        }
    }

    if ($request->get($element->getFormName()) !== null) {
        $request->setValue($element);
    }
}

function applyAjaxMarkers(Form $settings, Form $catalog, InputSubmit $settingsSubmit): void
{
    $transport = ($settings->getValueArray()[Constant::TRANSPORT] ?? [])[0] ?? 'classic';
    $enabled = $transport === 'ajax';
    $settings->setAjax($enabled);
    $catalog->setAjax($enabled);
    $settingsSubmit->setDisabled($enabled);
}

function elementBelongsTo(ElementInterface $element, ElementInterface $ancestor): bool
{
    $current = $element;
    while ($current !== null) {
        if ($current === $ancestor) {
            return true;
        }
        $current = $current->getParent();
    }

    return false;
}

/**
 * Query для ссылок пагинатора: settings + catalog из текущего request/дерева
 * (тема/транспорт сохраняются в href, без сессии). Как ShowListAction::getQueryList / FacetProductForm.
 *
 * @return array<string, scalar|array<int|string, scalar|null>>
 */
function buildPaginatorQueryList(
    Form $settings,
    Form $catalog,
    Paginator $paginator,
    InputSubmit $settingsSubmit,
    InputSubmit $catalogSubmit,
): array {
    $list = [];
    foreach (
        ElementDataCollector::collectByFormName($settings)
        + ElementDataCollector::collectByFormName($catalog) as $key => $value
    ) {
        // radio/checkbox приходят массивом — в query одно значение
        if (is_array($value)) {
            $value = $value[0] ?? '';
        }
        $list[$key] = $value;
    }

    unset(
        $list[$paginator->getByName('page')->getFormName()],
        $list[$settingsSubmit->getFormName()],
        $list[$catalogSubmit->getFormName()],
        $list['action'],
    );

    return arrayRemoveEmpty($list);
}

/**
 * @param array<string, mixed> $haystack
 * @return array<string, mixed>
 */
function arrayRemoveEmpty(array $haystack): array
{
    foreach ($haystack as $key => $value) {
        if (is_array($value)) {
            $haystack[$key] = arrayRemoveEmpty($value);
        }
        if ($haystack[$key] === '' || $haystack[$key] === null || $haystack[$key] === []) {
            unset($haystack[$key]);
        }
    }

    return $haystack;
}

/**
 * @param list<array{sku: string, name: string, price: string}> $filtered
 */
function rebuildResults(
    Form $settings,
    Form $catalog,
    Table $table,
    Paginator $paginator,
    ElementValidator $validator,
    InputSubmit $settingsSubmit,
    InputSubmit $catalogSubmit,
    array $filtered,
): void {
    $paginator->bind($validator);
    $paginator->setQueryList(
        buildPaginatorQueryList($settings, $catalog, $paginator, $settingsSubmit, $catalogSubmit),
    );
    $paginator->setCount(count($filtered));

    foreach (iterator_to_array($table->getAll()) as $child) {
        $table->removeElement($child);
    }

    $table->addElement(
        (new Tr())
            ->addElement(new Th('Артикул'))
            ->addElement(new Th('Название'))
            ->addElement(new Th('Цена')),
    );

    $slice = array_slice($filtered, $paginator->getOffset(), $paginator->getLimit());
    foreach ($slice as $row) {
        $table->addElement(
            (new Tr())
                ->addElement(new Td($row['sku']))
                ->addElement(new Td($row['name']))
                ->addElement(new Td($row['price'])),
        );
    }

    if ($slice === []) {
        $table->addElement(
            (new Tr())->addElement(new Td('Ничего не найдено')),
        );
    }
}

$header = (new Group('header'))->addElement(
    (new Label('title'))->setLabel('<h1>simpleExample</h1>')->setAllowHtml(),
)->addElement(
    (new Label('subtitle'))->setLabel('<p>header / settings / table / footer</p>')->setAllowHtml(),
);

$settingsSubmit = (new InputSubmit('apply'))->setDefaultValue('Применить');

$settings = (new Form(Constant::SETTINGS))->setMethod('get')
    ->enableCsrf()
    ->addElement(
        (new Group('th'))->addClass(['d-flex', 'align-items-center', 'gap-3', 'flex-wrap'])
            ->addElement((new Label('tl'))->setLabel('Тема рендеринга:')->addClass(['mb-0']))
            ->addElement((new InputRadio(Constant::THEME, 'html'))->setLabel('Html')->setChecked())
            ->addElement((new InputRadio(Constant::THEME, 'bootstrap'))->setLabel('Bootstrap')),
    )
    ->addElement(
        (new Group('tr'))->addClass(['d-flex', 'align-items-center', 'gap-3', 'flex-wrap'])
            ->addElement((new Label('trl'))->setLabel('Режим отправки:')->addClass(['mb-0']))
            ->addElement(
                (new InputRadio(Constant::TRANSPORT, 'classic'))->setLabel('GET/POST')->setChecked(),
            )
            ->addElement((new InputRadio(Constant::TRANSPORT, 'ajax'))->setLabel('AJAX')),
    )
    ->addElement($settingsSubmit);

$query = (new InputText(Constant::QUERY))
    ->setPlaceholder('от 2 символов или пусто')
    ->addCallbackValidator(static function (InputText $element): bool {
        $value = (string)$element->getValue();
        if ($value !== '' && mb_strlen($value) < 2) {
            $element->addError(['Минимум 2 символа']);

            return false;
        }

        return true;
    });

$catalogSubmit = (new InputSubmit('go'))->setDefaultValue('Найти');
$table = new Table();
$paginator = new Paginator(Constant::PAGINATOR, 5, 1);
$results = (new Group(Constant::RESULTS))
    ->addElement($table)
    ->addElement($paginator);

$catalog = (new Form(Constant::CATALOG))->setMethod('get')
    ->setUrlState('replaceState')
    ->addElement(
        (new Group('qf'))->addClass(['d-flex', 'align-items-end', 'gap-2', 'flex-wrap', 'mb-3'])
            ->addElement((new Label('ql'))->setLabel('Поиск')->addClass(['mb-0']))
            ->addElement($query)
            ->addElement($catalogSubmit),
    )
    ->addElement($results);

$footer = (new Group('footer'))->addElement(
    (new Label('note'))->setLabel(
        '<p class="mb-0">transport=ajax: тема/транспорт по change; «Применить» disabled; catalog/пагинатор — AJAX. classic: «Применить» и обычные ссылки.</p>',
    )->setAllowHtml(),
);

$page = (new Group('p'))
    ->addElement($header)
    ->addElement($settings)
    ->addElement($catalog)
    ->addElement($footer)
    ->addClass(['simple-page'])
    ->setDispatcher($dispatcher);

$dispatcher->addListener(
    ElementChangedEvent::class,
    static function (ElementChangedEvent $event) use ($renderer): void {
        $root = $event->getElement();
        $settingsForm = $root->getByName(Constant::SETTINGS);
        if ($settingsForm instanceof Form) {
            applyThemeFromSettings($settingsForm, $renderer);
        }
    },
);

$ajaxHandler = new ElementAjaxHandler($validator, new ThemeAjaxRenderStrategy($renderer));

$validator->prepare($page);
bindSettingsFromRequest($request, $settings);
applyThemeFromSettings($settings, $renderer);
applyAjaxMarkers($settings, $catalog, $settingsSubmit);

if ($isAjax) {
    header('Content-Type: application/json; charset=utf-8');

    $targetId = AjaxRequest::readTargetId();
    $target = $targetId !== null ? ElementDataCollector::findById($page, $targetId) : null;
    $settingsAjax = ($target !== null && elementBelongsTo($target, $settings))
        || $validator->checkSubmit($settingsSubmit);

    if ($settingsAjax) {
        applyThemeFromSettings($settings, $renderer);
        applyAjaxMarkers($settings, $catalog, $settingsSubmit);
        $validator->handle($query);
        $filtered = filterCatalogItems(catalogItems(), (string)$query->getValue());
        rebuildResults(
            $settings,
            $catalog,
            $table,
            $paginator,
            $validator,
            $settingsSubmit,
            $catalogSubmit,
            $filtered,
        );
        $strategy = new ThemeAjaxRenderStrategy($renderer);
        $response = (new AjaxResponse())
            ->addReplace(AjaxReplaceItem::fromElement($settings, AjaxMode::Block, $strategy))
            ->addReplace(AjaxReplaceItem::fromElement($catalog, AjaxMode::Block, $strategy));
        echo $response->jsonEncode();

        return;
    }

    if ($target instanceof InputText && $targetId !== null) {
        echo $ajaxHandler->handleField($page, $targetId)->jsonEncode();

        return;
    }

    // Submit / paginator catalog: settings (CSRF) не трогаем; Table без getFormName — не handle($catalog)
    $validator->handle($query);
    $filtered = filterCatalogItems(catalogItems(), (string)$query->getValue());
    rebuildResults(
        $settings,
        $catalog,
        $table,
        $paginator,
        $validator,
        $settingsSubmit,
        $catalogSubmit,
        $filtered,
    );
    echo $ajaxHandler->handleBlock($results)->jsonEncode();

    return;
}

if ($validator->checkSubmit($settingsSubmit)) {
    if ($validator->handle($settings)) {
        $dispatcher->dispatch(new ElementChangedEvent($page));
        applyAjaxMarkers($settings, $catalog, $settingsSubmit);
    }
}

$validator->handle($query);
$filtered = filterCatalogItems(catalogItems(), (string)$query->getValue());
rebuildResults(
    $settings,
    $catalog,
    $table,
    $paginator,
    $validator,
    $settingsSubmit,
    $catalogSubmit,
    $filtered,
);

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>simple demo</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <style>
        body {font-family: system-ui, sans-serif;margin: 0;background: #f6f6f6;color: #222;}
        .simple-page {max-width: 960px;margin: 0 auto;padding: 1rem;}
        .simple-block {background: #fff;border: 1px dashed #bbb;margin-bottom: 1rem;padding: 1rem;}
        .simple-block__label {font-size: 0.75rem;text-transform: uppercase;letter-spacing: 0.05em;color: #888;margin: 0 0 0.5rem;}
        .simple-block--header {border-color: #4a90d9;}
        .simple-block--settings {border-color: #9b59b6;}
        .simple-block--table {border-color: #27ae60;min-height: 8rem;}
        .simple-block--footer {border-color: #95a5a6;font-size: 0.875rem;}
        .fg-field-error, .invalid-feedback {display: block;color: #b00020;font-size: 0.875rem;margin-top: 0.25rem;}
    </style>
    <script src="js/form-generator-ajax.js" defer></script>
</head>
<body>
<div <?= $page->getHtmlTrait() ?>>
    <div id="simple-ajax-message" role="status"></div>
    <header class="simple-block simple-block--header" id="layout-header">
        <p class="simple-block__label">header</p>
        <?= $renderer->html($header) ?>
    </header>

    <section class="simple-block simple-block--settings" id="layout-settings">
        <p class="simple-block__label">settings</p>
        <?= $renderer->html($settings) ?>
    </section>

    <main class="simple-block simple-block--table" id="layout-table">
        <p class="simple-block__label">table</p>
        <?= $renderer->html($catalog) ?>
    </main>

    <footer class="simple-block simple-block--footer" id="layout-footer">
        <p class="simple-block__label">footer</p>
        <?= $renderer->html($footer) ?>
    </footer>
</div>
</body>
</html>
