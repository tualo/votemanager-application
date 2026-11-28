<?php

namespace Tualo\Office\VoteManagerApplication\Routes;

use Tualo\Office\Basic\Route as BasicRoute;
use Tualo\Office\Basic\Scopes\BasicScope;
use Tualo\Office\Basic\RouteSecurityHelper;

class Js extends \Tualo\Office\Basic\RouteWrapper
{
    public static function scope(): string
    {
        return BasicScope::identifier();
    }
    public static function register()
    {
        BasicRoute::add('/tualocms/page/vm-application/(?P<file>[\/.\w\d\-\_]+)' . '.js', function ($matches) {
            RouteSecurityHelper::serveSecureStaticFile(
                $matches['file'] . '.js',
                dirname(__DIR__, 1) . '/js/lib/',
                ['js'],
                ['js' => 'application/javascript']
            );
            BasicRoute::$finished = true;
        }, ['get'], false, [], self::scope());
    }
}
