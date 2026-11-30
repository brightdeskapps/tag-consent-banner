<?php

declare(strict_types=1);

namespace brightdesk\tagconsentbanner;

use craft\web\AssetBundle;

final class ConsentAssets extends AssetBundle
{
    public $sourcePath = __DIR__ . '/assets';
    public $css = ['consent.css'];
    public $js = ['consent.js'];
}
