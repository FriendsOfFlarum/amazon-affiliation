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

use Flarum\Settings\Event\Serializing;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\Testing\integration\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * The formatter is cached twice: compiled on the server for posts, and as JS in
 * the forum bundle for the composer preview. Both must follow the settings.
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

        $this->saveSettings(['fof-amazon-affiliation.disable-locale-redirect' => '1']);

        $this->assertEquals(1, $this->settings()->get('assets_dirty.forum'));
    }

    #[Test]
    public function saving_settings_updates_an_already_compiled_card()
    {
        $this->setting('fof-amazon-affiliation.affiliate-tag.com', 'abcdef');

        $formatter = $this->app()->getContainer()->make('flarum.formatter');

        $this->assertStringContainsString('href="https://www.amazon.com/dp/B00004TZY8?tag=abcdef"', $formatter->render(self::CARD_XML));

        $this->saveSettings(['fof-amazon-affiliation.disable-locale-redirect' => '1']);

        $this->assertStringContainsString(
            'href="https://www.amazon.com/dp/B00004TZY8?creatorsDisableRedirect=true&amp;tag=abcdef"',
            $formatter->render(self::CARD_XML)
        );
    }

    #[Test]
    public function a_post_rendered_while_settings_are_being_saved_does_not_keep_the_old_value()
    {
        $this->setting('fof-amazon-affiliation.affiliate-tag.com', 'abcdef');

        $container = $this->app()->getContainer();
        $formatter = $container->make('flarum.formatter');

        // Serializing is dispatched after Saving but before the value is written.
        $container->make('events')->listen(Serializing::class, fn () => $formatter->render(self::CARD_XML));

        $this->saveSettings(['fof-amazon-affiliation.affiliate-tag.com' => 'newtag']);

        $this->assertStringContainsString('?tag=newtag"', $formatter->render(self::CARD_XML));
    }

    #[Test]
    public function saving_an_affiliate_tag_rebuilds_the_forum_js()
    {
        $this->app();
        $this->clearDirtyFlag();

        $this->saveSettings(['fof-amazon-affiliation.affiliate-tag.com' => 'abcdef']);

        $this->assertEquals(1, $this->settings()->get('assets_dirty.forum'));
    }

    #[Test]
    public function resetting_an_affiliate_tag_rebuilds_the_forum_js()
    {
        $this->setting('fof-amazon-affiliation.affiliate-tag.com', 'abcdef');
        $this->app();
        $this->clearDirtyFlag();

        $this->resetSettings(['fof-amazon-affiliation.affiliate-tag.com']);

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
     * @param array<string, string> $settings
     */
    private function saveSettings(array $settings): void
    {
        $response = $this->send(
            $this->request('POST', '/api/settings', [
                'authenticatedAs' => 1,
                'json'            => $settings,
            ])
        );

        $this->assertEquals(204, $response->getStatusCode(), (string) $response->getBody());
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
