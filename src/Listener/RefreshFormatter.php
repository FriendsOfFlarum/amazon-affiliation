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
use Flarum\Settings\Event\Saved;

/**
 * Core's Extend\Settings::resetJsCacheFor() would cover the forum JS (the
 * composer preview) on a save, but it ignores Reset.
 */
class RefreshFormatter
{
    public const TAG_PREFIX = 'fof-amazon-affiliation.affiliate-tag.';

    public const SETTINGS = [
        'fof-amazon-affiliation.rich-card',
        'fof-amazon-affiliation.disable-locale-redirect',
    ];

    public function __construct(
        protected Formatter $formatter,
        protected AssetManager $assets
    ) {
    }

    // Not Saving: a post rendered before the values are written would cache the old ones again.
    public function whenSaved(Saved $event): void
    {
        $this->refreshFor(array_keys($event->settings));
    }

    public function whenReset(Reset $event): void
    {
        $this->refreshFor($event->keys);
    }

    /**
     * @param array<int|string> $keys
     */
    protected function refreshFor(array $keys): void
    {
        foreach ($keys as $key) {
            if (in_array($key, self::SETTINGS, true) || str_starts_with((string) $key, self::TAG_PREFIX)) {
                $this->formatter->flush();
                $this->assets->markDirty();

                return;
            }
        }
    }
}
