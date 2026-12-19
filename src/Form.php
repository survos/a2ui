<?php

declare(strict_types=1);

namespace Survos\A2ui;

/** A closed, single-message A2UI 1.0 profile. No function or URI evaluation. */
final readonly class Form
{
    public const string CATALOG = 'https://a2ui.org/specification/v1_0/catalogs/basic/catalog.json';

    private function __construct(
        public string $surfaceId,
        public array $lines,
        public array $fields,
        public array $initial,
        public string $buttonId,
        public string $caption,
        private string $name,
        private array $context,
    ) {
    }

    public static function parse(string $json): self
    {
        self::check(strlen($json) <= 65536);
        $message = json_decode($json, false, 16, JSON_THROW_ON_ERROR);
        self::shape($message, 'version', 'createSurface');
        $surface = $message->createSurface;
        self::shape($surface, 'surfaceId', 'catalogId', 'components', 'dataModel');
        self::check('1.0' === $message->version && self::CATALOG === $surface->catalogId);
        self::check($surface->dataModel instanceof \stdClass);
        $model = (array) $surface->dataModel;
        $nodes = $fields = $lines = $context = $initial = [];
        foreach (self::items($surface->components) as $node) {
            $id = self::identifier($node->id ?? null);
            self::check(!str_contains($id, '-'));
            self::check(!isset($nodes[$id]));
            $nodes[$id] = $node;
        }

        $take = static function (mixed $id) use (&$nodes): \stdClass {
            $id = self::identifier($id);
            self::check(isset($nodes[$id]));
            $node = $nodes[$id];
            unset($nodes[$id]);

            return $node;
        };
        $root = $take('root');
        self::shape($root, 'id', 'component', 'children');
        self::check('Column' === $root->component);
        $children = self::items($root->children);
        $button = $take(array_pop($children));
        self::shape($button, 'id', 'component', 'child', 'action');
        self::check('Button' === $button->component);
        $caption = self::textNode($take($button->child));
        foreach ($children as $id) {
            $node = $take($id);
            if ('Text' === ($node->component ?? null)) {
                self::check(!$fields);
                $lines[] = self::textNode($node);
                continue;
            }
            $options = [];
            if ('ChoicePicker' === ($node->component ?? null)) {
                self::shape($node, 'id', 'component', 'label', 'variant', 'options', 'value');
                self::check(in_array($node->variant, ['mutuallyExclusive', 'multipleSelection'], true));
                foreach (self::items($node->options) as $option) {
                    self::shape($option, 'value', 'label');
                    $key = self::identifier($option->value);
                    self::check(!isset($options[$key]));
                    $options[$key] = self::label($option->label);
                }
            } else {
                self::shape($node, 'id', 'component', 'label', 'value');
                self::check('TextField' === $node->component);
            }
            $path = self::path($node->value);
            self::check(isset($model[$path]) && !isset($fields[$path]));
            $fields[$path] = ['label' => self::label($node->label), 'options' => $options, 'multiple' => 'multipleSelection' === ($node->variant ?? null)];
            $initial[$path] = $model[$path];
            self::check(self::valid($fields[$path], $initial[$path], false));
        }
        self::check(!$nodes && $fields && count($model) === count($fields));
        self::shape($button->action, 'event');
        $event = $button->action->event;
        self::shape($event, 'name', 'context');
        self::check($event->context instanceof \stdClass);
        foreach ($event->context as $key => $value) {
            self::identifier($key);
            if (is_string($value)) {
                $context[$key] = self::label($value);
            } else {
                $path = self::path($value);
                self::check(isset($fields[$path]));
                $context[$key] = ['path' => $path];
            }
        }

        return new self(self::identifier($surface->surfaceId), $lines, $fields, $initial,
            $button->id, $caption, self::identifier($event->name), $context);
    }

    public function firstInvalid(array $model): ?string
    {
        foreach ($this->fields as $path => $field) {
            if (!self::valid($field, $model[$path] ?? null, true)) {
                return $path;
            }
        }

        return null;
    }

    public function action(array $model): array
    {
        self::check(null === $this->firstInvalid($model));
        $context = [];
        foreach ($this->context as $key => $value) {
            $context[$key] = is_string($value) ? $value : $model[$value['path']];
        }

        return ['version' => '1.0', 'action' => [
            'name' => $this->name,
            'surfaceId' => $this->surfaceId,
            'sourceComponentId' => $this->buttonId,
            'timestamp' => gmdate(DATE_ATOM),
            'context' => (object) $context,
        ]];
    }

    private static function valid(array $field, mixed $value, bool $required): bool
    {
        if ($field['options']) {
            if (!is_array($value) || !array_is_list($value) || count($value) > count($field['options'])) {
                return false;
            }
            if (!$field['multiple'] && (count($value) > 1 || ($required && !$value))) {
                return false;
            }
            $seen = [];
            foreach ($value as $key) {
                if (!is_string($key) || !isset($field['options'][$key]) || isset($seen[$key])) {
                    return false;
                }
                $seen[$key] = true;
            }

            return true;
        }

        return self::safe($value) && (!$required || 1 === preg_match('/\S/u', $value));
    }

    public static function safe(mixed $value): bool
    {
        return is_string($value) && strlen($value) <= 512 && 0 === preg_match('/[\p{C}\p{Zl}\p{Zp}]/u', $value);
    }

    private static function textNode(\stdClass $node): string
    {
        self::shape($node, 'id', 'component', 'text');
        self::check('Text' === $node->component);

        return self::label($node->text);
    }

    private static function label(mixed $value): string
    {
        self::check(self::safe($value) && '' !== trim($value));

        return $value;
    }

    private static function path(mixed $binding): string
    {
        self::shape($binding, '@path');
        $path = $binding->{'@path'};
        self::check(is_string($path) && str_starts_with($path, '/'));

        return self::identifier(substr($path, 1));
    }

    private static function identifier(mixed $id): string
    {
        self::check(is_string($id) && 1 === preg_match('/^[A-Za-z_][A-Za-z0-9_-]{0,95}$/D', $id));

        return $id;
    }

    private static function items(mixed $items): array
    {
        self::check(is_array($items) && $items && count($items) <= 32);

        return $items;
    }

    private static function shape(mixed $object, string ...$keys): void
    {
        self::check($object instanceof \stdClass && count((array) $object) === count($keys)
            && !array_diff($keys, array_keys((array) $object)));
    }

    private static function check(bool $ok): void
    {
        if (!$ok) {
            throw new \InvalidArgumentException('Invalid or unsupported A2UI form.');
        }
    }
}
