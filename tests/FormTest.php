<?php

declare(strict_types=1);

namespace Survos\A2ui\Tests;

use PHPUnit\Framework\TestCase;
use Survos\A2ui\Form;

final class FormTest extends TestCase
{
    private const string JSON = <<<'JSON'
    {"version":"1.0","createSurface":{
        "surfaceId":"demo","catalogId":"https://a2ui.org/specification/v1_0/catalogs/basic/catalog.json",
        "components":[
            {"id":"root","component":"Column","children":["pick","edit","send"]},
            {"id":"pick","component":"ChoicePicker","variant":"mutuallyExclusive","label":"Color",
             "options":[{"label":"Red","value":"red"},{"label":"Blue","value":"blue"}],"value":{"@path":"/color"}},
            {"id":"edit","component":"TextField","label":"Note","value":{"@path":"/note"}},
            {"id":"send","component":"Button","child":"caption","action":{"event":{"name":"save",
             "context":{"choice":{"@path":"/color"},"text":{"@path":"/note"}}}}},
            {"id":"caption","component":"Text","text":"Send"}
        ],"dataModel":{"color":["red"],"note":""}
    }}
    JSON;

    public function testActionResolvesOnlyDeclaredContext(): void
    {
        $form = Form::parse(self::JSON);
        self::assertSame('note', $form->firstInvalid($form->initial));
        $model = ['color' => ['blue'], 'note' => 'Hello', 'private' => 'omit'];
        $action = $form->action($model)['action'];
        self::assertSame(['choice' => ['blue'], 'text' => 'Hello'], (array) $action['context']);
        self::assertSame('send', $action['sourceComponentId']);
        $this->expectException(\InvalidArgumentException::class);
        $form->action(['color' => ['blue'], 'note' => "\033[2J"]);
    }

    public function testMultipleChoiceAllowsEmptyAndRejectsInvalidLists(): void
    {
        $form = Form::parse(str_replace('mutuallyExclusive', 'multipleSelection', self::JSON));
        foreach ([[], ['blue'], ['blue', 'red']] as $colors) {
            self::assertNull($form->firstInvalid(['color' => $colors, 'note' => 'ok']));
        }
        foreach (['blue', ['blue', 'blue'], ['yellow'], [[]], [1 => 'red']] as $invalid) {
            self::assertSame('color', $form->firstInvalid(['color' => $invalid, 'note' => 'ok']));
        }
    }

    public function testRejectsInvalidSurface(): void
    {
        foreach ([
            'Send' => 'Send\u001b[2J',
            'Color' => 'Color\u202e',
            'TextField' => 'Image',
            '"edit","send"' => '"pick","send"',
            '"id":"edit"' => '"id":"pick"',
            '"@path":"/note"' => '"@call":"exec"',
            '["red"]' => '["unknown"]',
            '/color' => '/missing',
            'mutuallyExclusive' => 'unknownVariant',
        ] as $from => $to) {
            try {
                Form::parse(str_replace($from, $to, self::JSON));
                self::fail('Accepted '.$to);
            } catch (\InvalidArgumentException $exception) {
                self::assertSame('Invalid or unsupported A2UI form.', $exception->getMessage());
            }
        }
    }
}
