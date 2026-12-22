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

use Carbon\Carbon;
use Flarum\Extend;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use PHPUnit\Framework\Attributes\Test;
use Flarum\User\User;
use Flarum\Discussion\Discussion;
use Flarum\Post\Post;

/**
 * End-to-end test for the AlterAmazonLinks render callback.
 *
 * Unlike the unit tests on AmazonLinkManipulator, this exercises the full
 * runtime wiring that only exists once the extension is booted: the
 * LinkManipulatorProvider building the manipulator from settings, and the
 * Extend\Formatter->render(AlterAmazonLinks::class) callback rewriting URLs
 * in real post content as it passes through TextFormatter.
 *
 * We render content by POSTing a reply through the API and reading the
 * rendered `contentHtml` from the JSON response — the same pipeline that
 * runs in production.
 */
class AlterAmazonLinksTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('fof-amazon-affiliation');

        // Bypass the post-creation rate limit so several tests can each create
        // a reply within the same window.
        $this->extend(
            (new Extend\ThrottleApi())->remove('postTimeout')
        );

        $this->prepareDatabase([
            User::class => [$this->normalUser()],
            Discussion::class => [
                ['id' => 1, 'title' => 'Test', 'slug' => 'test', 'user_id' => 2, 'created_at' => Carbon::now(), 'comment_count' => 1],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'user_id' => 2, 'type' => 'comment', 'content' => '<t><p>Opener.</p></t>', 'created_at' => Carbon::now()],
            ],
        ]);
    }

    // NOTE: Amazon *product* URLs (/dp/, /gp/product/) are turned into product
    // cards by AmazonProductCard, not rewritten here — see MediaEmbedTagTest.
    // These tests therefore exercise the link-rewriting path with links the card
    // does not claim: non-product URLs (search/category pages). The keep /
    // remove-tag settings only apply to this path, as documented in the README.

    #[Test]
    public function amazon_link_in_post_gets_affiliate_tag()
    {
        $this->setting('fof-amazon-affiliation.affiliate-tag.com', 'abcdef');

        // Non-product Amazon URL: stays a link and is tagged by the manipulator.
        $html = $this->postReplyAndGetContentHtml('Check out https://www.amazon.com/s?k=board+game for ideas.');

        $this->assertStringNotContainsString('AmazonProductCard', $html);
        $this->assertStringContainsString('tag=abcdef', $html);
        $this->assertStringContainsString('https://www.amazon.com/s?k=board+game&amp;tag=abcdef', $html);
    }

    #[Test]
    public function amazon_link_without_www_is_normalized_and_tagged()
    {
        $this->setting('fof-amazon-affiliation.affiliate-tag.com', 'abcdef');

        // http + no www in the source; the rendered URL should be normalized.
        $html = $this->postReplyAndGetContentHtml('Link: http://amazon.com/gp/bestsellers here.');

        $this->assertStringContainsString('https://www.amazon.com/gp/bestsellers?tag=abcdef', $html);
    }

    #[Test]
    public function existing_tag_is_replaced_by_default()
    {
        $this->setting('fof-amazon-affiliation.affiliate-tag.com', 'abcdef');

        $html = $this->postReplyAndGetContentHtml('See https://www.amazon.com/s?k=uno&tag=someoneelse now.');

        // Only the href is rewritten; the link text still shows the original URL,
        // so assert on the href attribute specifically.
        $this->assertStringContainsString('href="https://www.amazon.com/s?k=uno&amp;tag=abcdef"', $html);
        $this->assertStringNotContainsString('href="https://www.amazon.com/s?k=uno&amp;tag=someoneelse"', $html);
    }

    #[Test]
    public function existing_tag_is_kept_when_setting_enabled()
    {
        $this->setting('fof-amazon-affiliation.affiliate-tag.com', 'abcdef');
        $this->setting('fof-amazon-affiliation.keep-existing-tag', true);

        $html = $this->postReplyAndGetContentHtml('See https://www.amazon.com/s?k=uno&tag=someoneelse now.');

        // keepExistingTag leaves the original tag on the href untouched.
        $this->assertStringContainsString('href="https://www.amazon.com/s?k=uno&amp;tag=someoneelse"', $html);
        $this->assertStringNotContainsString('tag=abcdef', $html);
    }

    #[Test]
    public function unhandled_domain_tag_removed_when_setting_enabled()
    {
        // A non-product .com.au URL: not a card (no /dp/), and no tag configured
        // for .com.au, so it is "unhandled" and its stray tag is stripped.
        $this->setting('fof-amazon-affiliation.affiliate-tag.com', 'abcdef');
        $this->setting('fof-amazon-affiliation.remove-tag-if-unhandled', true);

        $html = $this->postReplyAndGetContentHtml('See https://www.amazon.com.au/s?k=uno&tag=someoneelse now.');

        $this->assertStringNotContainsString('AmazonProductCard', $html);
        // Only the href is rewritten; the link text still shows the original URL.
        $this->assertStringContainsString('href="https://www.amazon.com.au/s?k=uno"', $html);
        $this->assertStringNotContainsString('href="https://www.amazon.com.au/s?k=uno&amp;tag=someoneelse"', $html);
    }

    #[Test]
    public function non_amazon_link_is_left_untouched()
    {
        $this->setting('fof-amazon-affiliation.affiliate-tag.com', 'abcdef');

        $html = $this->postReplyAndGetContentHtml('Unrelated: https://example.com/test here.');

        $this->assertStringContainsString('https://example.com/test', $html);
        $this->assertStringNotContainsString('tag=abcdef', $html);
    }

    #[Test]
    public function disable_locale_redirect_parameter_is_added_when_setting_enabled()
    {
        $this->setting('fof-amazon-affiliation.affiliate-tag.com', 'abcdef');
        $this->setting('fof-amazon-affiliation.disable-locale-redirect', true);

        $html = $this->postReplyAndGetContentHtml('See https://www.amazon.com/s?k=uno now.');

        $this->assertStringContainsString('href="https://www.amazon.com/s?k=uno&amp;tag=abcdef&amp;creatorsDisableRedirect=true"', $html);
    }

    #[Test]
    public function disable_locale_redirect_parameter_is_absent_by_default()
    {
        $this->setting('fof-amazon-affiliation.affiliate-tag.com', 'abcdef');

        $html = $this->postReplyAndGetContentHtml('See https://www.amazon.com/s?k=uno now.');

        $this->assertStringNotContainsString('creatorsDisableRedirect', $html);
    }

    /**
     * Rendering runs on stored XML, which the parser never checks again. A link
     * Diactoros can't represent (another scheme, or malformed) must be left as
     * it is rather than failing every page showing the post (issue #29).
     */
    #[Test]
    public function stored_links_diactoros_cannot_parse_are_left_untouched()
    {
        $this->setting('fof-amazon-affiliation.affiliate-tag.com', 'abcdef');

        $this->prepareDatabase([
            Post::class => [
                ['id' => 2, 'discussion_id' => 1, 'user_id' => 2, 'type' => 'comment', 'created_at' => Carbon::now(), 'content' => '<r><p>'
                    .'<URL url="ftp://example.com/a.zip">ftp</URL> '
                    .'<URL url="irc://irc.example.com/flarum">irc</URL> '
                    .'<URL url="http://:80/">malformed</URL> '
                    .'<URL url="https://www.amazon.com/s?k=uno">amazon</URL>'
                    .'</p></r>'],
            ],
        ]);

        $response = $this->send($this->request('GET', '/api/posts/2', ['authenticatedAs' => 2]));

        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());

        $html = json_decode((string) $response->getBody(), true)['data']['attributes']['contentHtml'];

        $this->assertStringContainsString('href="ftp://example.com/a.zip"', $html);
        $this->assertStringContainsString('href="irc://irc.example.com/flarum"', $html);
        $this->assertStringContainsString('href="http://:80/"', $html);
        // The Amazon link in the same post is still rewritten.
        $this->assertStringContainsString('tag=abcdef', $html);
    }

    #[Test]
    public function new_post_with_an_out_of_range_port_still_renders()
    {
        $this->setting('fof-amazon-affiliation.affiliate-tag.com', 'abcdef');

        // The parser accepts any digits as a port; Diactoros does not.
        $html = $this->postReplyAndGetContentHtml('See http://example.com:99999/x and https://www.amazon.com/s?k=uno now.');

        $this->assertStringContainsString('href="http://example.com:99999/x"', $html);
        $this->assertStringContainsString('href="https://www.amazon.com/s?k=uno&amp;tag=abcdef"', $html);
    }

    #[Test]
    public function protocol_relative_amazon_link_is_tagged()
    {
        $this->setting('fof-amazon-affiliation.affiliate-tag.com', 'abcdef');

        $html = $this->app()->getContainer()->make('flarum.formatter')
            ->render('<r><p><URL url="//www.amazon.com/s?k=uno">amazon</URL></p></r>');

        $this->assertStringContainsString('href="https://www.amazon.com/s?k=uno&amp;tag=abcdef"', $html);
    }

    /**
     * POST a reply to discussion 1 and return its rendered `contentHtml`.
     */
    private function postReplyAndGetContentHtml(string $content): string
    {
        $response = $this->send(
            $this->request('POST', '/api/posts', [
                'authenticatedAs' => 2,
                'json'            => [
                    'data' => [
                        'attributes'    => ['content' => $content],
                        'relationships' => [
                            'discussion' => ['data' => ['type' => 'discussions', 'id' => '1']],
                        ],
                    ],
                ],
            ])
        );

        $this->assertEquals(201, $response->getStatusCode(), 'Creating the reply failed: '.$response->getBody());

        $body = json_decode((string) $response->getBody(), true);

        $html = $body['data']['attributes']['contentHtml'] ?? null;
        $this->assertIsString($html, 'Response is missing contentHtml.');

        return $html;
    }
}
