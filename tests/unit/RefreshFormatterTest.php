<?php

/*
 * This file is part of fof/amazon-affiliation.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\AmazonAffiliation\Tests\unit;

use Flarum\Formatter\Formatter;
use Flarum\Frontend\AssetManager;
use Flarum\Settings\Event\Reset;
use Flarum\Settings\Event\Saving;
use Flarum\Testing\unit\TestCase;
use Flarum\User\User;
use FoF\AmazonAffiliation\Listener\RefreshFormatter;
use PHPUnit\Framework\Attributes\DataProvider;

class RefreshFormatterTest extends TestCase
{
    /**
     * @param string[] $keys
     */
    #[DataProvider('settingKeys')]
    public function test_saving_flushes_the_formatter_for_formatter_settings(array $keys, bool $flushes, bool $marksDirty)
    {
        $formatter = $this->createMock(Formatter::class);
        $formatter->expects($flushes ? $this->once() : $this->never())->method('flush');

        // Saving relies on core's resetJsCacheFor() for the JS, so the listener
        // itself never marks the assets dirty.
        $assets = $this->createMock(AssetManager::class);
        $assets->expects($this->never())->method('markDirty');

        $settings = array_fill_keys($keys, '1');

        (new RefreshFormatter($formatter, $assets))->whenSaving(new Saving($settings));
    }

    /**
     * @param string[] $keys
     */
    #[DataProvider('settingKeys')]
    public function test_reset_flushes_the_formatter_and_rebuilds_the_js(array $keys, bool $flushes, bool $marksDirty)
    {
        $formatter = $this->createMock(Formatter::class);
        $formatter->expects($flushes ? $this->once() : $this->never())->method('flush');

        $assets = $this->createMock(AssetManager::class);
        $assets->expects($marksDirty ? $this->once() : $this->never())->method('markDirty');

        (new RefreshFormatter($formatter, $assets))->whenReset(new Reset(new User(), 'fof-amazon-affiliation', $keys));
    }

    public static function settingKeys(): array
    {
        return [
            'disable-locale-redirect' => [['fof-amazon-affiliation.disable-locale-redirect'], true, true],
            'rich-card'               => [['fof-amazon-affiliation.rich-card'], true, true],
            'affiliate tag'           => [['fof-amazon-affiliation.affiliate-tag.de'], true, false],
            'whole extension reset'   => [[
                'fof-amazon-affiliation.keep-existing-tag',
                'fof-amazon-affiliation.remove-tag-if-unhandled',
                'fof-amazon-affiliation.disable-locale-redirect',
                'fof-amazon-affiliation.rich-card',
                'fof-amazon-affiliation.affiliate-tag.com',
            ], true, true],
            'link-only setting'       => [['fof-amazon-affiliation.keep-existing-tag'], false, false],
            'unrelated setting'       => [['forum_title'], false, false],
        ];
    }
}
