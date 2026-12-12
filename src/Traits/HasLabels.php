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

        return static::provideLabels();
    }
}
