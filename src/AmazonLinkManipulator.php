<?php

/*
 * This file is part of fof/amazon-affiliation.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\AmazonAffiliation;

use Illuminate\Support\Arr;
use Psr\Http\Message\UriInterface;

class AmazonLinkManipulator
{
    /** @var array<string, string> */
    public $affiliateTags = [];

    /** @var bool */
    public $keepExistingTag = false;

    /** @var bool */
    public $removeTagIfUnhandled = false;

    /**
     * Append `creatorsDisableRedirect=true`, which stops Amazon from redirecting
     * visitors to their local marketplace (e.g. amazon.com → amazon.de).
     *
     * @var bool
     */
    public $disableLocaleRedirect = false;

    /**
     * @param UriInterface $uri
     *
     * @return UriInterface|null
     */
    public function process(UriInterface $uri)
    {
        $matches = [];

        if (preg_match('~^(?:www\.)?(amazon\.((?:[a-z]{2,3}\.)?[a-z]{2,3}))$~', $uri->getHost(), $matches) !== 1) {
            return null;
        }

        $amazonDomain = $matches[1];
        $topDomain = $matches[2];

        $tag = Arr::get($this->affiliateTags, $topDomain);

        parse_str($uri->getQuery(), $query);

        if ($tag) {
            if (!$this->keepExistingTag || !Arr::has($query, 'tag')) {
                Arr::set($query, 'tag', $tag);
            }
        } else {
            if ($this->removeTagIfUnhandled && Arr::has($query, 'tag')) {
                Arr::forget($query, 'tag');
            }
        }

        if ($this->disableLocaleRedirect) {
            Arr::set($query, 'creatorsDisableRedirect', 'true');
        }

        return $uri
            // Always make the scheme https
            ->withScheme('https')
            // Always add www subdomain
            ->withHost('www.'.$amazonDomain)
            // Rebuild the query. Even if it didn't change
            ->withQuery(http_build_query($query));
    }
}
