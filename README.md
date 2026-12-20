# survos/a2ui

Experimental PHP 8.5 library for a small form profile of [A2UI 1.0](https://a2ui.org/). No Symfony dependency. Install with `composer require survos/a2ui`.

## Coffee break

[Symfony TUI Extras](https://github.com/survos/tui-extras-bundle/blob/main/A2UI.md) renders a coffee order form from [this A2UI document](https://github.com/survos/tui-extras-bundle/blob/main/demo/a2ui/coffee.json). Selecting **Preview order** prints a JSON action locally. No order is placed.

![Terminal demo selecting a latte with cream and cinnamon, entering Sam, and previewing the resulting A2UI action](docs/coffee.gif)

[Original asciinema recording](https://github.com/survos/tui-extras-bundle/blob/main/demo/a2ui/coffee.cast)

<!-- To regenerate the GIF with agg 1.9.0, download the linked recording as coffee.cast in this repository’s root.
agg --theme github-dark --font-size 18 --line-height 1.25 --speed 0.8 --rows 21 --select '1.23..' --last-frame-duration 1 coffee.cast docs/coffee.gif
-->

## Parse a form

~~~php
use Survos\A2ui\Form;

$form = Form::parse($json);
$model = $form->initial;
// A renderer presents $form->lines and $form->fields, then updates $model.
if ($submitted && null === $form->firstInvalid($model)) {
    $event = $form->action($model);
}
~~~

The caller supplies explicit submission and cancellation. Parsing throws JsonException for malformed JSON or InvalidArgumentException for unsupported forms. The library resolves declared context bindings into an action envelope. It never invokes an action. Authorize the event separately in the host application.

## Accepted profile

One A2UI 1.0 createSurface with explicit Basic catalogId, inline components and flat dataModel. The root Column lists zero or more literal Text lines, then fields, then one Button with a separate Text child and action.event. Fields require labels and distinct /key bindings. A mutuallyExclusive ChoicePicker stores [] or [value]. A multipleSelection ChoicePicker stores a list of distinct option values, including the empty list. TextField stores a single line. Submission requires nonblank text and one listed choice per mutuallyExclusive picker. Event context values are literal strings or /key bindings. All fields must have initial values. No incremental messages, nested layouts, styling, expressions, functions, remote resources or additional properties. Strings are displayed literally. The parser rejects control and format characters, documents over 64 KiB, lists over 32 and text over 512 bytes. IDs use ASCII letters, digits and underscores, starting with a letter or underscore. Surface IDs and option values may also contain hyphens.

## Run the tests

From a checkout of [survos/a2ui](https://github.com/survos/a2ui), run

~~~sh
composer install
vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests
~~~

For a complete form, see [coffee.json in TUI Extras](https://github.com/survos/tui-extras-bundle/blob/main/demo/a2ui/coffee.json).
