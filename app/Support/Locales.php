<?php

namespace App\Support;

use App\Models\Setting;

/**
 * The languages the site's interface comes in. English is the source text; the others
 * are in lang/<code>.json (machine translated at first, see README). Arabic and Urdu
 * are written right to left.
 */
class Locales
{
    /** code => [name in English, name in the language itself, right to left?] */
    public const ALL = [
        'en' => ['English', 'English', false],
        'ar' => ['Arabic', 'العربية', true],
        'zh' => ['Simplified Chinese', '简体中文', false],
        'hi' => ['Hindi', 'हिन्दी', false],
        'es' => ['Spanish', 'Español', false],
        'fr' => ['French', 'Français', false],
        'bn' => ['Bengali', 'বাংলা', false],
        'pt' => ['Portuguese', 'Português', false],
        'ru' => ['Russian', 'Русский', false],
        'ur' => ['Urdu', 'اردو', true],
        'id' => ['Indonesian', 'Bahasa Indonesia', false],
        'fil' => ['Filipino', 'Filipino', false],
    ];

    public const COOKIE = 'ob_lang';

    /** Text used by public/js/*.js; the layout passes these, translated, as window.OB_T. */
    public const JS_STRINGS = [
        ':provider player',
        'Connection lost. Trying again…',
        'Copied from the pasted post',
        'Copied the text and :count picture(s) from Facebook. The site saves its own copy of the pictures when you post. Videos stay on Facebook and show with Facebook\'s player if the post is public.',
        'Link address (https://…)',
        'Loading more posts…',
        'More posts could not be loaded. Use the links below.',
        'No preview: :reason',
        'Posting…',
        'Reading :url…',
        'Record',
        'Recording needs the site to open over https.',
        'Remove',
        'Remove the link',
        'Some pictures were not added. A post takes up to 10 JPEG, PNG, GIF or WebP pictures.',
        'Stop',
        'The microphone could not be used. Allow it in the browser and try again.',
        'The picture was not added: :reason',
        'The post is sent when the video is ready.',
        'The video was not uploaded: :reason',
        'These files add up to :total, but this server takes up to :limit per post. Remove some, or raise post_max_size and upload_max_filesize in your hosting control panel.',
        'This browser cannot record audio. Try a recent Chrome, Edge, Firefox or Safari.',
        'This browser cannot play this video, so some visitors may not be able to either. MP4 with H.264 plays everywhere. Upload it anyway?',
        'Upload failed',
        'Uploading :name: :percent%',
        'Video or audio address (YouTube, Vimeo, SoundCloud, Spotify, TikTok, Facebook video…)',
        'Video ready: :name',
        'Write a title or some text first.',
        'You have reached the oldest post.',
    ];

    /** @return array<string, string> English text => text in the current language */
    public static function jsStrings(): array
    {
        $out = [];
        foreach (self::JS_STRINGS as $text) {
            $translated = __($text);
            if ($translated !== $text) {
                $out[$text] = $translated;
            }
        }

        return $out;
    }

    public static function valid(?string $code): bool
    {
        return is_string($code) && isset(self::ALL[$code]);
    }

    /** The owner's default language for the site. */
    public static function siteDefault(): string
    {
        $code = (string) Setting::get('site_locale');

        return self::valid($code) ? $code : 'en';
    }

    /** The language for an email: the visitor's own choice on the website, else the site's. */
    public static function forMail(): string
    {
        $code = request()?->cookie(self::COOKIE);

        return self::valid($code) ? $code : self::siteDefault();
    }

    /** rtl or ltr for a language, following the owner's choice of direction. */
    public static function direction(string $code): string
    {
        $choice = (string) Setting::get('text_direction');
        if (in_array($choice, ['rtl', 'ltr'], true)) {
            return $choice;
        }

        return (self::ALL[$code][2] ?? false) ? 'rtl' : 'ltr';
    }

    /** HTML lang attribute value. */
    public static function htmlLang(string $code): string
    {
        return ['zh' => 'zh-Hans', 'fil' => 'fil'][$code] ?? $code;
    }
}
