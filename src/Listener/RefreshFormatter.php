<?php

/*
 * This file is part of fof/amazon-affiliation.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\AmazonAffiliation\Listener;

use Flarum\Formatter\Formatter;
use Flarum\Frontend\AssetManager;
use Flarum\Settings\Event\Reset;
use Flarum\Settings\Event\Saving;

/**
 * Keeps the compiled formatter, and the formatter JS bundled into the forum
 * frontend, in step with the settings that feed them.
 *
 * Settings are changed through two events: Saving (the settings form) and
 * Reset ("Reset settings" on the extension page, DELETE /api/settings). Both
 * have to be handled, or a reset leaves product cards and the composer preview
 * on the old values.
 */
class RefreshFormatter
{
    public const TAG_PREFIX = 'fof-amazon-affiliation.affiliate-tag.';

    /**
     * Settings that change what the formatter's JS contains. They are also
     * registered with Extend\Settings::resetJsCacheFor(), which covers saving;
     * core does not rebuild the JS on a reset, so whenReset() does it.
     */
    public const JS_SETTINGS = [
        'fof-amazon-affiliation.rich-card',
        'fof-amazon-affiliation.disable-locale-redirect',
    ];

    public function __construct(
        protected Formatter $formatter,
        protected AssetManager $assets
    ) {
    }

    public function whenSaving(Saving $event): void
    {
        if ($this->affectsFormatter(array_keys($event->settings))) {
            $this->formatter->flush();
        }
    }

    public function whenReset(Reset $event): void
    {
        if ($this->affectsFormatter($event->keys)) {
            $this->formatter->flush();
        }

        if (array_intersect($event->keys, self::JS_SETTINGS) !== []) {
            $this->assets->markDirty();
        }
    }

    /**
     * The affiliate tags and `disable-locale-redirect` feed the formatter's
     * rendering parameters, and `rich-card` controls whether the card site is
     * registered at all: all of them change the compiled formatter.
     *
     * @param array<int|string, mixed> $keys
     */
    protected function affectsFormatter(array $keys): bool
    {
        foreach ($keys as $key) {
            if (in_array($key, self::JS_SETTINGS, true)
                || (is_string($key) && str_starts_with($key, self::TAG_PREFIX))) {
                return true;
            }
        }

        return false;
    }
}
