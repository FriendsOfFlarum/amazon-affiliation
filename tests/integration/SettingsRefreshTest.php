<?php

/*
 * This file is part of fof/amazon-affiliation.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\AmazonAffiliation\Tests\integration;

use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\Testing\integration\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Settings that feed the formatter must take effect whether they are saved
 * (POST /api/settings) or reset from the extension page (DELETE /api/settings):
 * both for server-rendered product cards (formatter cache) and for the
 * composer preview (formatter JS compiled into the forum bundle).
 */
class SettingsRefreshTest extends TestCase
{
    private const CARD_XML = '<r><AMAZON id="B00004TZY8" tld="com">https://www.amazon.com/dp/B00004TZY8</AMAZON></r>';

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('fof-amazon-affiliation');
    }

    #[Test]
    public function resetting_disable_locale_redirect_drops_the_parameter_from_cards()
    {
        $this->setting('fof-amazon-affiliation.affiliate-tag.com', 'abcdef');
        $this->setting('fof-amazon-affiliation.disable-locale-redirect', true);

        $formatter = $this->app()->getContainer()->make('flarum.formatter');

        $this->assertStringContainsString(
            'href="https://www.amazon.com/dp/B00004TZY8?creatorsDisableRedirect=true&amp;tag=abcdef"',
            $formatter->render(self::CARD_XML)
        );

        $this->resetSettings(['fof-amazon-affiliation.disable-locale-redirect']);

        $html = $formatter->render(self::CARD_XML);

        $this->assertStringContainsString('href="https://www.amazon.com/dp/B00004TZY8?tag=abcdef"', $html, "Card kept the parameter after the reset:\n".$html);
        $this->assertStringNotContainsString('creatorsDisableRedirect', $html);
    }

    #[Test]
    public function resetting_disable_locale_redirect_rebuilds_the_forum_js()
    {
        $this->setting('fof-amazon-affiliation.disable-locale-redirect', true);
        $this->app();
        $this->clearDirtyFlag();

        $this->resetSettings(['fof-amazon-affiliation.disable-locale-redirect']);

        $this->assertEquals(1, $this->settings()->get('assets_dirty.forum'));
    }

    #[Test]
    public function saving_disable_locale_redirect_rebuilds_the_forum_js()
    {
        $this->app();
        $this->clearDirtyFlag();

        $response = $this->send(
            $this->request('POST', '/api/settings', [
                'authenticatedAs' => 1,
                'json'            => ['fof-amazon-affiliation.disable-locale-redirect' => '1'],
            ])
        );

        $this->assertEquals(204, $response->getStatusCode(), (string) $response->getBody());
        $this->assertEquals(1, $this->settings()->get('assets_dirty.forum'));
    }

    #[Test]
    public function resetting_an_unrelated_setting_leaves_the_forum_js_alone()
    {
        $this->setting('fof-amazon-affiliation.keep-existing-tag', true);
        $this->app();
        $this->clearDirtyFlag();

        $this->resetSettings(['fof-amazon-affiliation.keep-existing-tag']);

        $this->assertEmpty($this->settings()->get('assets_dirty.forum'));
    }

    /**
     * @param string[] $keys
     */
    private function resetSettings(array $keys): void
    {
        $response = $this->send(
            $this->request('DELETE', '/api/settings', [
                'authenticatedAs' => 1,
                'json'            => ['keys' => $keys, 'extensionId' => 'fof-amazon-affiliation'],
            ])
        );

        $this->assertEquals(204, $response->getStatusCode(), (string) $response->getBody());
    }

    private function clearDirtyFlag(): void
    {
        $this->settings()->delete('assets_dirty.forum');
    }

    private function settings(): SettingsRepositoryInterface
    {
        return $this->app()->getContainer()->make(SettingsRepositoryInterface::class);
    }
}
