<?php

namespace App\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\HtmlString;

/**
 * The Ownbook Reader Android app (repo Quantum-Billing-Company/ownbook-app):
 * its Google Play address, the QR code that lets the app (or a phone camera) find this
 * site, and the ownbook:// link that adds this site's feed in the app.
 */
class ReaderApp
{
    public const PACKAGE = 'com.quantumbilling.ownbook';

    public static function playUrl(): string
    {
        return (string) (config('app.reader_play_url') ?: 'https://play.google.com/store/apps/details?id='.self::PACKAGE);
    }

    /** Opens the app and asks to add this site (the app reads ownbook://add?feed=...). */
    public static function openLink(): string
    {
        return 'ownbook://add?feed='.rawurlencode(route('feed'));
    }

    /**
     * The QR code holds the /app page address: a phone camera opens that page (with the
     * Play badge), and the app finds the feed from the page's rel="alternate" link.
     */
    public static function qrSvg(int $size = 200): HtmlString
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd));
        $svg = $writer->writeString(route('reader-app'));

        return new HtmlString(preg_replace('/^<\?xml[^>]*>\s*/', '', $svg));
    }
}
