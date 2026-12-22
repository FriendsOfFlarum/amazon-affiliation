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
use Flarum\Settings\Event\Saved;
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
    public function test_saving_refreshes_the_formatter_and_the_js(array $keys, bool $refreshes)
    {
        $this->listener($refreshes)->whenSaved(new Saved(array_fill_keys($keys, '1')));
    }

    /**
     * @param string[] $keys
     */
    #[DataProvider('settingKeys')]
    public function test_reset_refreshes_the_formatter_and_the_js(array $keys, bool $refreshes)
    {
        $this->listener($refreshes)->whenReset(new Reset(new User(), 'fof-amazon-affiliation', $keys));
    }

    private function listener(bool $refreshes): RefreshFormatter
    {
        $formatter = $this->createMock(Formatter::class);
        $formatter->expects($refreshes ? $this->once() : $this->never())->method('flush');

        $assets = $this->createMock(AssetManager::class);
        $assets->expects($refreshes ? $this->once() : $this->never())->method('markDirty');

        return new RefreshFormatter($formatter, $assets);
    }

    public static function settingKeys(): array
    {
        return [
            'disable-locale-redirect' => [['fof-amazon-affiliation.disable-locale-redirect'], true],
            'rich-card'               => [['fof-amazon-affiliation.rich-card'], true],
            'affiliate tag'           => [['fof-amazon-affiliation.affiliate-tag.de'], true],
            'whole extension reset'   => [[
                'fof-amazon-affiliation.keep-existing-tag',
                'fof-amazon-affiliation.remove-tag-if-unhandled',
                'fof-amazon-affiliation.disable-locale-redirect',
                'fof-amazon-affiliation.rich-card',
                'fof-amazon-affiliation.affiliate-tag.com',
            ], true],
            'link-only setting'       => [['fof-amazon-affiliation.keep-existing-tag'], false],
            'unrelated setting'       => [['forum_title'], false],
        ];
    }
}
