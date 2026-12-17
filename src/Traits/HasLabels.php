<?php

namespace WonderWp\Component\CPT\Traits;

trait HasLabels
{
    protected static array $labels = [];

    /** @inheritDoc */
    public static function getLabels(): array
    {
        return static::$labels;
    }

    /** @inheritDoc */
    public static function getLabel(string $key): string
    {
        return static::$labels[$key] ?? '';
    }

    /** @inheritDoc */
    public static function provideLabels(): array
    {
        // Override this method in the using class to define the labels for the post type.
        return static::getLabels();
    }

    /**
     * @deprecated Use provideLabels() instead; this alias will be removed in a future major version.
     */
    public static function withLabels(): array
    {
        trigger_error(
            sprintf('Method %s::withLabels() is deprecated. Use provideLabels() instead.', static::class),
            E_USER_DEPRECATED
        );

        // Delegate, don't duplicate: provideLabels() is the one method a using class overrides to
        // define its labels. A caller still invoking the old withLabels() name must see that same
        // override, not a second, separately-maintained implementation that could drift from it.
        // (It also drops this method's previous body, which reset static::$labels to [] before
        // returning it — a bug on its own, not something to keep for compatibility.)
        return static::provideLabels();
    }
}
